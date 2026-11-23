<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Hotel\NotificationSender;
use App\Hotel\Reservation;
use RuntimeException;

final class FakeNotificationSender implements NotificationSender
{
    public array $sent = [];

    public function __construct(private readonly bool $fail = false) {}

    public function sendConfirmation(Reservation $reservation): void
    {
        if ($this->fail) {
            throw new RuntimeException('The mail server is down.');
        }

        $this->sent[] = $reservation->id;
    }
}
