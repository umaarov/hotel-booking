<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

interface NotificationSender
{
    public function sendConfirmation(Confirmation $confirmation): void;
}
