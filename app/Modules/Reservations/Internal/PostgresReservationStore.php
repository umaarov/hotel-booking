<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Internal;

use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\Guest;
use App\Modules\Reservations\OverlapRejected;
use App\Modules\Reservations\Reservation;
use App\Modules\Reservations\ReservationStatus;
use App\Modules\Reservations\ReservationStore;
use App\Modules\Rooms\Room;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use RuntimeException;

final class PostgresReservationStore implements ReservationStore
{
    private array $loaded = [];

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly array $rooms,
    ) {}

    public function count(): int
    {
        return $this->reservations()->count();
    }

    public function nextReservationId(): string
    {
        return 'R'.$this->db->selectOne("SELECT nextval('reservation_ids') AS id")->id;
    }

    public function hasOverlap(Room $room, DateRange $stay): bool
    {
        return $this->overlapping($room, $stay)
            ->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])
            ->exists();
    }

    public function save(Reservation $reservation): void
    {
        try {
            $this->db->transaction(function () use ($reservation): void {
                $this->db->select('SELECT pg_advisory_xact_lock(hashtext(?))', [$reservation->room->number]);

                $this->reservations()->insert([
                    'id' => $reservation->id,
                    'guest_name' => $reservation->guest->name,
                    'guest_email' => $reservation->guest->email,
                    'room' => $reservation->room->number,
                    'check_in' => $reservation->stay->checkIn->format('Y-m-d'),
                    'check_out' => $reservation->stay->checkOut->format('Y-m-d'),
                    'status' => $reservation->status()->value,
                ]);
            });
        } catch (QueryException $failure) {
            if (! $this->isOverlapRefusal($failure)) {
                throw $failure;
            }

            throw new OverlapRejected("{$reservation->room->number} already has a confirmed reservation for these nights.");
        }
    }

    public function find(string $id): ?Reservation
    {
        if (isset($this->loaded[$id])) {
            return $this->loaded[$id]['reservation'];
        }

        $row = $this->reservations()->where('id', $id)->first();

        if ($row === null) {
            return null;
        }

        $reservation = $this->toReservation($row);

        $this->loaded[$id] = ['reservation' => $reservation, 'storedStatus' => $reservation->status()];

        return $reservation;
    }

    public function countConfirmed(Room $room, DateRange $stay): int
    {
        return $this->overlapping($room, $stay)->where('status', ReservationStatus::Confirmed->value)->count();
    }

    public function lockForEdit(string $id): ?Reservation
    {
        $row = $this->reservations()->where('id', $id)->lockForUpdate()->first();

        return $row === null ? null : $this->toReservation($row);
    }

    public function writeSpecialRequest(string $id, ?string $specialRequest, array $version): void
    {
        $this->reservations()->where('id', $id)->update([
            'special_request' => $specialRequest,
            'version' => json_encode((object) $version),
        ]);
    }

    public function keepClash(Reservation $kept, ?string $otherRequest, array $otherVersion): void
    {
        $this->db->table('clashes')->insertOrIgnore([
            'reservation_id' => $kept->id,
            'kept_request' => $kept->specialRequest,
            'kept_version' => json_encode((object) $kept->version),
            'other_request' => $otherRequest,
            'other_version' => json_encode((object) $otherVersion),
        ]);
    }

    public function saveChanges(): void
    {
        foreach ($this->loaded as ['reservation' => $reservation, 'storedStatus' => $storedStatus]) {
            if ($reservation->status() !== $storedStatus) {
                $this->reservations()
                    ->where('id', $reservation->id)
                    ->update(['status' => $reservation->status()->value]);
            }
        }
    }

    private function isOverlapRefusal(QueryException $failure): bool
    {
        return ($failure->errorInfo[0] ?? null) === '23P01'
            && str_contains($failure->errorInfo[2] ?? '', 'reservations_no_overlap');
    }

    private function reservations(): Builder
    {
        return $this->db->table('reservations');
    }

    private function overlapping(Room $room, DateRange $stay): Builder
    {
        return $this->reservations()
            ->where('room', $room->number)
            ->where('check_in', '<', $stay->checkOut->format('Y-m-d'))
            ->where('check_out', '>', $stay->checkIn->format('Y-m-d'));
    }

    private function toReservation(object $row): Reservation
    {
        return new Reservation(
            $row->id,
            new Guest($row->guest_name, $row->guest_email),
            $this->roomNumbered($row->room),
            DateRange::between($row->check_in, $row->check_out),
            ReservationStatus::from($row->status),
            $row->special_request,
            json_decode($row->version, true),
        );
    }

    private function roomNumbered(string $number): Room
    {
        foreach ($this->rooms as $room) {
            if ($room->number === $number) {
                return $room;
            }
        }

        throw new RuntimeException("The hotel has no room {$number}.");
    }
}
