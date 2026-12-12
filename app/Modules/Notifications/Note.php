<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use DateTimeImmutable;

final readonly class Note
{
    public function __construct(
        public int $id,
        public string $event,
        public string $reservationId,
        public string $payload,
    ) {}

    public function confirmation(): Confirmation
    {
        $fields = json_decode($this->payload, true, flags: JSON_THROW_ON_ERROR);

        return new Confirmation(
            $this->reservationId,
            $fields['guestEmail'],
            $fields['room'],
            new DateTimeImmutable($fields['checkIn']),
            new DateTimeImmutable($fields['checkOut']),
        );
    }
}
