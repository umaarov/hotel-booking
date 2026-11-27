<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use Stringable;

final readonly class BookingResult implements Stringable
{
    public function __construct(
        public string $outcome,
        public ?string $reservationId = null,
        public bool $notificationFailed = false,
    ) {}

    public function __toString(): string
    {
        return $this->reservationId === null
            ? $this->outcome
            : $this->outcome.' '.$this->reservationId;
    }
}
