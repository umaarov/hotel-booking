<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\AvailabilityCache;
use App\Http\Reads;
use App\Http\ReadYourWrites;
use App\Http\Stats;
use App\Http\UnitOfWork;
use App\Modules\Reservations\BookingSaga;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\EditOutcome;
use App\Modules\Reservations\Guest;
use App\Modules\Reservations\Reservation;
use App\Modules\Reservations\ReservationStatus;
use App\Modules\Reservations\SagaAnswer;
use App\Modules\Reservations\SagaOutcome;
use App\Modules\Reservations\SpecialRequestEdit;
use App\Modules\Rooms\Room;
use App\Modules\Rooms\RoomCatalog;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class HotelController
{
    private const FIELDS = ['guestName', 'guestEmail', 'room', 'checkIn', 'checkOut'];

    private const BODY_DETAIL = 'The body must be JSON with guestName, guestEmail, room, checkIn and checkOut.';

    private const DATE_DETAIL = 'checkIn and checkOut must be dates such as 2026-11-12.';

    private const ORDER_DETAIL = 'checkOut must be after checkIn.';

    private const READ_FROM = 'Hotel-Read-From';

    private const EDIT_DETAIL = 'The body must be JSON with specialRequest (text of 1 to 200 characters, or null) and basedOn (the version you read, such as {"A": 1}).';

    private const LONGEST_REQUEST = 200;

    private const LARGEST_COUNTER = 2147483647;

    public function __construct(
        private readonly RoomCatalog $catalog,
        private readonly BookingSaga $saga,
        private readonly UnitOfWork $unitOfWork,
        private readonly Stats $stats,
        private readonly AvailabilityCache $cache,
        private readonly Reads $reads,
        private readonly ReadYourWrites $ownWrites,
    ) {}

    public function contract(): Response
    {
        return response(file_get_contents(base_path('docs/openapi.yaml')), 200, ['Content-Type' => 'application/yaml']);
    }

    public function stats(): JsonResponse
    {
        return response()->json([
            ...$this->stats->counts(),
            'notificationsAccepted' => 0,
            'notificationsRejected' => 0,
            'notificationsCompleted' => 0,
            'notificationsQueued' => 0,
        ]);
    }

    public function findFreeRooms(Request $request): JsonResponse
    {
        $checkIn = $request->query('checkIn');
        $checkOut = $request->query('checkOut');
        $start = $this->parseDate($checkIn);
        $end = $this->parseDate($checkOut);

        if ($start === null || $end === null) {
            return $this->problem(400, 'InvalidDates', self::DATE_DETAIL);
        }

        $stay = new DateRange($start, $end);

        if (! $stay->isValid()) {
            return $this->problem(400, 'InvalidDates', self::ORDER_DETAIL);
        }

        $limit = $request->query('limit', '20');

        if (! is_string($limit) || ! preg_match('/^[0-9]{1,3}$/', $limit) || (int) $limit < 1 || (int) $limit > 100) {
            return $this->problem(400, 'InvalidRequest', 'limit must be a whole number from 1 to 100.');
        }

        $after = $request->query('after', '');
        $after = is_string($after) ? $after : '';

        $this->stats->countSearch();

        $key = $this->cache->key($checkIn, $checkOut);
        $free = $this->cache->get($key);
        $headers = [];

        if ($free === null) {
            $this->stats->countCacheMiss();
            $answer = $this->reads->run(
                $this->ownWrites->choose($request),
                fn (BookingService $service): array => $this->freeRooms($service, $stay),
            );
            $free = $answer->result;
            $headers = [self::READ_FROM => $answer->from->value];
            $this->cache->put($key, $free);
        } else {
            $this->stats->countCacheHit();
        }

        $rest = array_values(array_filter($free, fn (array $room): bool => strcmp($room['number'], $after) > 0));
        $page = array_slice($rest, 0, (int) $limit);
        $next = count($rest) > count($page) ? $page[count($page) - 1]['number'] : null;

        return response()->json([
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'rooms' => $page,
            'next' => $next,
        ], 200, $headers);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $answer = $this->reads->run(
            $this->ownWrites->choose($request),
            fn (BookingService $service): ?Reservation => $service->findReservation($id),
        );
        $reservation = $answer->result;

        $response = $reservation === null || $reservation->status() === ReservationStatus::Pending
            ? $this->problem(404, 'NotFound', 'There is no reservation '.$id.'.')
            : response()->json([
                'id' => $reservation->id,
                'room' => $reservation->room->number,
                'checkIn' => $reservation->stay->checkIn->format('Y-m-d'),
                'checkOut' => $reservation->stay->checkOut->format('Y-m-d'),
                'status' => $reservation->status()->value,
                'specialRequest' => $reservation->specialRequest,
                'version' => (object) $reservation->version,
            ]);
        $response->headers->set(self::READ_FROM, $answer->from->value);

        return $response;
    }

    public function reserve(Request $request): JsonResponse
    {
        $body = $request->isJson() ? json_decode($request->getContent(), true) : null;

        if (! is_array($body)) {
            return $this->problem(400, 'InvalidRequest', self::BODY_DETAIL);
        }

        foreach (self::FIELDS as $field) {
            if (! isset($body[$field]) || ! is_string($body[$field]) || $body[$field] === '') {
                return $this->problem(400, 'InvalidRequest', self::BODY_DETAIL);
            }
        }

        $start = $this->parseDate($body['checkIn']);
        $end = $this->parseDate($body['checkOut']);

        if ($start === null || $end === null) {
            return $this->problem(400, 'InvalidDates', self::DATE_DETAIL);
        }

        $room = $this->findRoom($body['room']);

        if ($room === null) {
            return $this->problem(400, 'UnknownRoom', 'There is no room '.$body['room'].'.');
        }

        $guest = new Guest($body['guestName'], $body['guestEmail']);
        $stay = new DateRange($start, $end);

        $key = (string) $request->header('Idempotency-Key');
        $requestHash = md5(implode('|', array_map(fn (string $field): string => $body[$field], self::FIELDS)));

        $response = $this->toHttp($this->saga->book($guest, $room, $stay, $key === '' ? null : $key, $requestHash));

        if ($response->getStatusCode() === 201) {
            $this->ownWrites->remember($response);
        }

        return $response;
    }

    public function changeSpecialRequest(Request $request, string $id): JsonResponse
    {
        $edit = $request->isJson() ? json_decode($request->getContent()) : null;

        if (! $this->isSpecialRequestEdit($edit)) {
            return $this->problem(400, 'InvalidRequest', self::EDIT_DETAIL);
        }

        $response = $this->unitOfWork->run(fn (BookingService $service): JsonResponse => $this->editToHttp(
            $service->editSpecialRequest($id, $edit->specialRequest, (array) $edit->basedOn),
            $id,
        ));

        if ($response->getStatusCode() === 200) {
            $this->ownWrites->remember($response);
        }

        return $response;
    }

    public function cancel(string $id): JsonResponse|Response
    {
        $response = $this->unitOfWork->run(
            fn (BookingService $service): JsonResponse|Response => $service->cancel($id)
                ? response()->noContent()
                : $this->problem(404, 'NotFound', 'There is no confirmed reservation '.$id.'.'),
        );

        if ($response->getStatusCode() === 204) {
            $this->cache->invalidate();
            $this->ownWrites->remember($response);
        }

        return $response;
    }

    private function freeRooms(BookingService $service, DateRange $stay): array
    {
        $rooms = array_map(
            fn (Room $room): array => ['number' => $room->number, 'type' => $room->type],
            $service->findFreeRooms($stay),
        );
        usort($rooms, fn (array $a, array $b): int => strcmp($a['number'], $b['number']));

        return $rooms;
    }

    private function toHttp(SagaAnswer $answer): JsonResponse
    {
        if ($answer->outcome === SagaOutcome::Booked) {
            return response()->json([
                'id' => $answer->reservationId,
                'status' => 'Confirmed',
                'notificationFailed' => false,
            ], 201);
        }

        if ($answer->outcome === SagaOutcome::DepositDeclined) {
            return $this->problem(402, 'DepositDeclined', 'The card company declined the deposit for this stay. Nothing was taken.');
        }

        if ($answer->outcome === SagaOutcome::RoomWithdrawn) {
            return $this->problem(409, 'RoomWithdrawn', 'The room went out of service before the booking could be confirmed. Any deposit taken is being refunded.');
        }

        if ($answer->outcome === SagaOutcome::DepositUnconfirmed) {
            return $this->problem(503, 'DepositUnconfirmed', 'The card company did not answer, so nothing was booked. Any deposit it took will be refunded.');
        }

        if ($answer->inProgress) {
            return $this->problem(409, 'BookingInProgress', 'This booking is still being made. Send the same request again in a moment.')
                ->header('Retry-After', '1');
        }

        if ($answer->keyReused) {
            return $this->problem(422, 'IdempotencyKeyReused', 'This key was used for a different request.');
        }

        return $answer->refused === 'Unavailable'
            ? $this->problem(409, 'Unavailable', 'The room is booked, or out of service, for at least one night of this stay.')
            : $this->problem(400, 'InvalidDates', self::ORDER_DETAIL);
    }

    private function editToHttp(SpecialRequestEdit $edit, string $id): JsonResponse
    {
        return match ($edit->outcome) {
            EditOutcome::Applied => response()->json([
                'id' => $id,
                'specialRequest' => $edit->specialRequest,
                'version' => (object) $edit->version,
            ]),
            EditOutcome::Stale => $this->problem(409, 'VersionStale', 'Your copy is older than the reservation\'s: read it again, then make your change.'),
            EditOutcome::Clash => $this->problem(409, 'EditClash', 'This change and the reservation\'s were made without seeing each other. Both are kept; the front desk will decide.'),
            EditOutcome::Ahead => $this->problem(400, 'InvalidRequest', 'basedOn counts changes on machine A that machine A never made.'),
            EditOutcome::NotFound => $this->problem(404, 'NotFound', 'There is no confirmed reservation '.$id.'.'),
        };
    }

    private function isSpecialRequestEdit(mixed $edit): bool
    {
        if (! is_object($edit) || ! property_exists($edit, 'specialRequest') || ! isset($edit->basedOn) || ! is_object($edit->basedOn)) {
            return false;
        }

        $text = $edit->specialRequest;

        if ($text !== null && (! is_string($text) || $text === '' || mb_strlen($text) > self::LONGEST_REQUEST)) {
            return false;
        }

        foreach ((array) $edit->basedOn as $count) {
            if (! is_int($count) || $count < 0 || $count > self::LARGEST_COUNTER) {
                return false;
            }
        }

        return true;
    }

    private function problem(int $status, string $title, string $detail): JsonResponse
    {
        return response()->json(
            ['title' => $title, 'status' => $status, 'detail' => $detail],
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }

    private function parseDate(mixed $text): ?DateTimeImmutable
    {
        if (! is_string($text) || ! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $text)) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $text);

        return $date !== false && $date->format('Y-m-d') === $text ? $date : null;
    }

    private function findRoom(string $number): ?Room
    {
        foreach ($this->catalog->all() as $room) {
            if ($room->number === $number) {
                return $room;
            }
        }

        return null;
    }
}
