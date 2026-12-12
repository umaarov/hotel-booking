<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Notifications\Broker;
use App\Modules\Notifications\EmailService;
use Throwable;

final class NotificationsWork extends PollingCommand
{
    protected $signature = 'notifications:work';

    protected $description = 'Send the confirmation emails that the broker holds';

    public function handle(EmailService $emails, Broker $broker): int
    {
        $ready = false;

        return $this->poll('Email service', $broker, function () use ($emails, $broker, &$ready): bool {
            if (! $ready) {
                $broker->prepare();
                $ready = true;
            }

            try {
                return $emails->handleWaiting($this->line(...)) > 0;
            } catch (Throwable $failure) {
                $ready = false;

                throw $failure;
            }
        });
    }
}
