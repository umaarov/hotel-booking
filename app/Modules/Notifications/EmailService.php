<?php

declare(strict_types=1);

namespace App\Modules\Notifications;

use Closure;

final class EmailService
{
    public function __construct(
        private readonly Broker $broker,
        private readonly EmailLog $emails,
        private readonly NotificationSender $sender,
        private readonly Closure $inTransaction,
    ) {}

    public function handleWaiting(Closure $say): int
    {
        $handled = 0;

        foreach ($this->broker->read() as $delivery) {
            ($this->inTransaction)(fn () => $this->handle($delivery->note, $say));
            $this->broker->acknowledge($delivery);
            $handled++;
        }

        return $handled;
    }

    private function handle(Note $note, Closure $say): void
    {
        if (! $this->emails->record($note->id, $note->reservationId)) {
            $say("Note {$note->id} again: already handled, no second email.");

            return;
        }

        $this->sender->sendConfirmation($note->confirmation());
        $say("Email for {$note->reservationId} sent (note {$note->id}).");
    }
}
