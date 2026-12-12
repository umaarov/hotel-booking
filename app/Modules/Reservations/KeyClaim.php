<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

final readonly class KeyClaim
{
    private function __construct(
        public bool $claimed,
        public ?string $requestHash = null,
        public ?string $reservationId = null,
    ) {}

    public static function fresh(): self
    {
        return new self(true);
    }

    public static function takenBy(string $requestHash, ?string $reservationId): self
    {
        return new self(false, $requestHash, $reservationId);
    }
}
