<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

interface NotificationQueue
{
    public function offer(Confirmation $confirmation): void;

    public function take(): ?Confirmation;

    public function complete(): void;

    public function counts(): NotificationCounts;
}
