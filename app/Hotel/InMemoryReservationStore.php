<?php

declare(strict_types=1);

namespace App\Hotel;

final class InMemoryReservationStore implements ReservationStore
{
    private array $rows = [];

    public function count(): int
    {
        return count($this->rows);
    }

    public function hasOverlap(Room $room, DateRange $stay): bool
    {
        foreach ($this->rows as $row) {
            if ($row->blocks($room, $stay)) {
                return true;
            }
        }

        return false;
    }

    public function save(Reservation $reservation): void
    {
        $this->rows[] = $reservation;
    }

    public function find(string $id): ?Reservation
    {
        foreach ($this->rows as $row) {
            if ($row->id === $id) {
                return $row;
            }
        }

        return null;
    }

    public function countConfirmed(Room $room, DateRange $stay): int
    {
        $confirmed = 0;

        foreach ($this->rows as $row) {
            if ($row->blocks($room, $stay)) {
                $confirmed++;
            }
        }

        return $confirmed;
    }
}
