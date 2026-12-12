<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Reservations\BookingSaga;
use Illuminate\Console\Command;

final class SagaRecover extends Command
{
    protected $signature = 'saga:recover';

    protected $description = 'Carry on every booking that a crash left unfinished';

    public function handle(BookingSaga $saga): int
    {
        foreach ($saga->resumeUnfinished() as [$reservationId, $found, $ended]) {
            $this->line("Recovery: {$reservationId} was {$found->value}, now {$ended->value}.");
        }

        return self::SUCCESS;
    }
}
