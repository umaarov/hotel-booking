<?php

declare(strict_types=1);

namespace App\Hotel;

// Simulated
final class EmailSender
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
