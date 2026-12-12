<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Internal;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationCounts;
use App\Modules\Notifications\NotificationQueue;

final class InMemoryNotificationQueue implements NotificationQueue
{
    private array $waiting = [];

    private int $accepted = 0;

    private int $rejected = 0;

    private int $completed = 0;

    public function __construct(private readonly int $capacity = 10) {}

    public function offer(Confirmation $confirmation): void
    {
        if (count($this->waiting) >= $this->capacity) {
            $this->rejected++;

            return;
        }

        $this->waiting[] = $confirmation;
        $this->accepted++;
    }

    public function take(): ?Confirmation
    {
        return array_shift($this->waiting);
    }

    public function complete(): void
    {
        $this->completed++;
    }

    public function counts(): NotificationCounts
    {
        return new NotificationCounts($this->accepted, $this->rejected, $this->completed, count($this->waiting));
    }
}
