<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Modules\Notifications\Confirmation;
use App\Modules\Notifications\NotificationSender;
use RuntimeException;

final class FakeNotificationSender implements NotificationSender
{
    public array $sent = [];

    public function __construct(private readonly bool $fail = false) {}

    public function sendConfirmation(Confirmation $confirmation): void
    {
        if ($this->fail) {
            throw new RuntimeException('The mail server is down.');
        }

        $this->sent[] = $confirmation->reservationId;
    }
}
