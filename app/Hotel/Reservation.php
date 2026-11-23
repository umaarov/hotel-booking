<?php

declare(strict_types=1);

namespace App\Hotel;

final class Reservation
{
    private ReservationStatus $status = ReservationStatus::Confirmed;

    public function __construct(
        public readonly string $id,
        public readonly Guest $guest,
        public readonly Room $room,
        public readonly DateRange $stay,
    ) {}

    public function status(): ReservationStatus
    {
        return $this->status;
    }

    public function blocks(Room $room, DateRange $stay): bool
    {
        return $this->status === ReservationStatus::Confirmed
            && $this->room->equals($room)
            && $this->stay->overlaps($stay);
    }

    public function cancel(): bool
    {
        if ($this->status === ReservationStatus::Cancelled) {
            return false;
        }

        $this->status = ReservationStatus::Cancelled;

        return true;
    }
}
