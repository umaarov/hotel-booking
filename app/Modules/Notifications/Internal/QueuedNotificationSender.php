<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationQueue;
use App\Modules\Notifications\NotificationSender;
use Closure;

final class QueuedNotificationSender implements NotificationSender
{
    public function __construct(
        private readonly NotificationQueue $queue,
        private readonly Closure $afterCommit,
    ) {}

    public function sendConfirmation(Confirmation $confirmation): void
    {
        ($this->afterCommit)(fn () => $this->queue->offer($confirmation));
    }
}
