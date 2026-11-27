<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use DateTimeImmutable;

final readonly class Confirmation
{
    public function __construct(
        public string $reservationId,
        public string $guestEmail,
        public string $roomNumber,
        public DateTimeImmutable $checkIn,
        public DateTimeImmutable $checkOut,
    ) {}
}
