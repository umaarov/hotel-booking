<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Internal;

use App\Modules\Reservations\IdempotencyStore;
use App\Modules\Reservations\KeyClaim;

final class InMemoryIdempotencyStore implements IdempotencyStore
{
    private array $keys = [];

    public function claim(string $key, string $requestHash): KeyClaim
    {
        if (isset($this->keys[$key])) {
            return KeyClaim::takenBy($this->keys[$key]['hash'], $this->keys[$key]['reservationId']);
        }

        $this->keys[$key] = ['hash' => $requestHash, 'reservationId' => null];

        return KeyClaim::fresh();
    }

    public function complete(string $key, string $reservationId): void
    {
        $this->keys[$key]['reservationId'] = $reservationId;
    }

    public function release(string $key): void
    {
        unset($this->keys[$key]);
    }

    public function releaseFor(string $reservationId): void
    {
        $this->keys = array_filter($this->keys, fn (array $row): bool => $row['reservationId'] !== $reservationId);
    }
}
