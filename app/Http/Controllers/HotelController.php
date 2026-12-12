<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\AvailabilityCache;
use App\Http\Stats;
use App\Http\UnitOfWork;
use App\Modules\Notifications\NotificationQueue;
use App\Modules\Reservations\BookingResult;
use App\Modules\Reservations\BookingService;
use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\Guest;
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

    public function __construct(
        private readonly RoomCatalog $catalog,
        private readonly UnitOfWork $unitOfWork,
        private readonly Stats $stats,
        private readonly AvailabilityCache $cache,
        private readonly NotificationQueue $notifications,
    ) {}

    public function contract(): Response
    {
        return response(file_get_contents(base_path('docs/openapi.yaml')), 200, ['Content-Type' => 'application/yaml']);
    }

    public function stats(): JsonResponse
    {
        $notifications = $this->notifications->counts();

        return response()->json([
            ...$this->stats->counts(),
            'notificationsAccepted' => $notifications->accepted,
            'notificationsRejected' => $notifications->rejected,
            'notificationsCompleted' => $notifications->completed,
            'notificationsQueued' => $notifications->queued,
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

        if ($free === null) {
            $this->stats->countCacheMiss();
            $free = $this->freeRooms($stay);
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
        ]);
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

        $response = $this->unitOfWork->run(
            fn (BookingService $service): JsonResponse => $this->toHttp($service->reserve($guest, $room, $stay)),
        );

        if ($response->getStatusCode() === 201) {
            $this->cache->invalidate();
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
        }

        return $response;
    }

    private function freeRooms(DateRange $stay): array
    {
        return $this->unitOfWork->run(function (BookingService $service) use ($stay): array {
            $rooms = array_map(
                fn (Room $room): array => ['number' => $room->number, 'type' => $room->type],
                $service->findFreeRooms($stay),
            );
            usort($rooms, fn (array $a, array $b): int => strcmp($a['number'], $b['number']));

            return $rooms;
        });
    }

    private function toHttp(BookingResult $result): JsonResponse
    {
        return match ($result->outcome) {
            'Accepted' => response()->json([
                'id' => $result->reservationId,
                'status' => 'Confirmed',
                'notificationFailed' => $result->notificationFailed,
            ], 201),
            'Unavailable' => $this->problem(409, 'Unavailable', 'The room is booked for at least one night of this stay.'),
            default => $this->problem(400, 'InvalidDates', self::ORDER_DETAIL),
        };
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
