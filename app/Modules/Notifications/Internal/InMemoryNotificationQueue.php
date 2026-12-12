<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationQueue;

final class InMemoryNotificationQueue implements NotificationQueue
{
    private array $waiting = [];

    public function offer(Confirmation $confirmation): void
    {
        $this->waiting[] = $confirmation;
    }

    public function take(): ?Confirmation
    {
        return array_shift($this->waiting);
    }

    public function size(): int
    {
        return count($this->waiting);
    }
}
