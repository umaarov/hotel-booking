<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

final class NotificationWorker
{
    public function __construct(
        private readonly NotificationQueue $queue,
        private readonly NotificationSender $sender,
    ) {}

    public function sendNext(): ?Confirmation
    {
        $confirmation = $this->queue->take();

        if ($confirmation !== null) {
            $this->sender->sendConfirmation($confirmation);
            $this->queue->complete();
        }

        return $confirmation;
    }
}
