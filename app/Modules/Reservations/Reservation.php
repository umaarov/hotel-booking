<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use App\Modules\Rooms\Room;

final class Reservation
{
    public function __construct(
        public readonly string $id,
        public readonly Guest $guest,
        public readonly Room $room,
        public readonly DateRange $stay,
        private ReservationStatus $status = ReservationStatus::Pending,
        public readonly ?string $specialRequest = null,
        public readonly array $version = [],
    ) {}

    public function status(): ReservationStatus
    {
        return $this->status;
    }

    public function blocks(Room $room, DateRange $stay): bool
    {
        return $this->status !== ReservationStatus::Cancelled
            && $this->room->equals($room)
            && $this->stay->overlaps($stay);
    }

    public function confirm(): bool
    {
        return $this->move(ReservationStatus::Pending, ReservationStatus::Confirmed);
    }

    public function release(): bool
    {
        return $this->move(ReservationStatus::Pending, ReservationStatus::Cancelled);
    }

    public function cancel(): bool
    {
        return $this->move(ReservationStatus::Confirmed, ReservationStatus::Cancelled);
    }

    public function withSpecialRequest(?string $specialRequest, array $version): self
    {
        return new self($this->id, $this->guest, $this->room, $this->stay, $this->status, $specialRequest, $version);
    }

    private function move(ReservationStatus $from, ReservationStatus $to): bool
    {
        if ($this->status !== $from) {
            return false;
        }

        $this->status = $to;

        return true;
    }
}
