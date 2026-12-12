<?php

declare(strict_types=1);

namespace App\Http;

use App\Modules\Reservations\DateRange;
use App\Modules\Reservations\Reservation;
use App\Modules\Reservations\ReservationStore;
use App\Modules\Rooms\Room;

final class CountingReservationStore implements ReservationStore
{
    public function __construct(
        private readonly ReservationStore $store,
        private readonly Stats $stats,
    ) {}

    public function count(): int
    {
        $this->stats->countDatabaseQuery();

        return $this->store->count();
    }

    public function nextReservationId(): string
    {
        $this->stats->countDatabaseQuery();

        return $this->store->nextReservationId();
    }

    public function hasOverlap(Room $room, DateRange $stay): bool
    {
        $this->stats->countDatabaseQuery();

        return $this->store->hasOverlap($room, $stay);
    }

    public function save(Reservation $reservation): void
    {
        $this->stats->countDatabaseQuery();

        $this->store->save($reservation);
    }

    public function find(string $id): ?Reservation
    {
        $this->stats->countDatabaseQuery();

        return $this->store->find($id);
    }

    public function countConfirmed(Room $room, DateRange $stay): int
    {
        $this->stats->countDatabaseQuery();

        return $this->store->countConfirmed($room, $stay);
    }

    public function lockForEdit(string $id): ?Reservation
    {
        $this->stats->countDatabaseQuery();

        return $this->store->lockForEdit($id);
    }

    public function writeSpecialRequest(string $id, ?string $specialRequest, array $version): void
    {
        $this->stats->countDatabaseQuery();

        $this->store->writeSpecialRequest($id, $specialRequest, $version);
    }

    public function keepClash(Reservation $kept, ?string $otherRequest, array $otherVersion): void
    {
        $this->stats->countDatabaseQuery();

        $this->store->keepClash($kept, $otherRequest, $otherVersion);
    }
}
