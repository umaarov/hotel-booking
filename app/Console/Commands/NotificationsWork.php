<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Notifications\NotificationWorker;
use Illuminate\Console\Command;
use Throwable;

final class NotificationsWork extends Command
{
    protected $signature = 'notifications:work {--until-empty : Stop when nothing is waiting}';

    protected $description = 'Send the queued confirmation emails';

    public function handle(NotificationWorker $worker): int
    {
        while (true) {
            try {
                $sent = $worker->sendNext();
            } catch (Throwable $failure) {
                report($failure);
                sleep(1);

                continue;
            }

            if ($sent !== null) {
                $this->line("Sent the confirmation for {$sent->reservationId}");

                continue;
            }

            if ($this->option('until-empty')) {
                return self::SUCCESS;
            }

            usleep(50_000);
        }
    }
}
