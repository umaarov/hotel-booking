<?php

declare(strict_types=1);

namespace App\Hotel;

final class EmailNotificationSender implements NotificationSender
{
    private int $sent = 0;

    public function sent(): int
    {
        return $this->sent;
    }

    public function sendConfirmation(Reservation $reservation): void
    {
        $this->sent++;
    }
}
