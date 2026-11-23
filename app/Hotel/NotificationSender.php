<?php

declare(strict_types=1);

namespace App\Hotel;

interface NotificationSender
{
    public function sendConfirmation(Reservation $reservation): void;
}
