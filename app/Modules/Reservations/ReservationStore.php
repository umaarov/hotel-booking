<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use App\Modules\Rooms\Room;

interface ReservationStore
{
    public function count(): int;

    public function nextReservationId(): string;

    public function hasOverlap(Room $room, DateRange $stay): bool;

    public function save(Reservation $reservation): void;

    public function find(string $id): ?Reservation;

    public function countConfirmed(Room $room, DateRange $stay): int;

    public function lockForEdit(string $id): ?Reservation;

    public function writeSpecialRequest(string $id, ?string $specialRequest, array $version): void;

    public function keepClash(Reservation $kept, ?string $otherRequest, array $otherVersion): void;
}
