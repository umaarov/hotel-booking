<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

interface EmailLog
{
    public function record(int $noteId, string $reservationId): bool;
}
