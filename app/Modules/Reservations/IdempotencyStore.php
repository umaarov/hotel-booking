<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

interface IdempotencyStore
{
    public function claim(string $key, string $requestHash): KeyClaim;

    public function complete(string $key, string $reservationId): void;

    public function release(string $key): void;

    public function releaseFor(string $reservationId): void;
}
