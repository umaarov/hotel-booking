<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

final readonly class NotificationCounts
{
    public function __construct(
        public int $accepted,
        public int $rejected,
        public int $completed,
        public int $queued,
    ) {}
}
