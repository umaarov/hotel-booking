<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use DateTimeImmutable;

final readonly class DateRange
{
    public function __construct(
        public DateTimeImmutable $checkIn,
        public DateTimeImmutable $checkOut,
    ) {}

    public static function between(string $checkIn, string $checkOut): self
    {
        return new self(new DateTimeImmutable($checkIn), new DateTimeImmutable($checkOut));
    }

    public function isValid(): bool
    {
        return $this->checkOut > $this->checkIn;
    }

    public function nights(): int
    {
        return (int) $this->checkIn->diff($this->checkOut)->days;
    }

    public function overlaps(DateRange $other): bool
    {
        return $this->checkIn < $other->checkOut && $other->checkIn < $this->checkOut;
    }
}
