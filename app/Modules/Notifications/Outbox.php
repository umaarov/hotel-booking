<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

interface Outbox
{
    public function lockNextUnsent(): ?Note;

    public function markSent(int $noteId): void;
}
