<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use Closure;

final class OutboxRelay
{
    public function __construct(
        private readonly Outbox $outbox,
        private readonly Broker $broker,
        private readonly Closure $inTransaction,
        private readonly Closure $beforeMark,
    ) {}

    public function publishNext(): bool
    {
        return ($this->inTransaction)(function (): bool {
            $note = $this->outbox->lockNextUnsent();

            if ($note === null) {
                return false;
            }

            $this->broker->publish($note);
            ($this->beforeMark)($note->id);
            $this->outbox->markSent($note->id);

            return true;
        });
    }
}
