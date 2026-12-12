<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationSender;

final class EmailNotificationSender implements NotificationSender
{
    private int $sent = 0;

    public function __construct(private readonly float $sendSeconds = 0) {}

    public function sent(): int
    {
        return $this->sent;
    }

    public function sendConfirmation(Confirmation $confirmation): void
    {
        $this->takeAsLongAsAMailServer();
        $this->sent++;
    }

    private function takeAsLongAsAMailServer(): void
    {
        $done = microtime(true) + $this->sendSeconds;

        while (($left = $done - microtime(true)) > 0) {
            usleep((int) ($left * 1_000_000));
        }
    }
}
