<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Notifications\Broker;
use App\Modules\Notifications\OutboxRelay;

final class OutboxRelayCommand extends PollingCommand
{
    protected $signature = 'outbox:relay';

    protected $description = 'Publish the notes waiting in the outbox';

    public function handle(OutboxRelay $relay, Broker $broker): int
    {
        return $this->poll('Relay', $broker, fn (): bool => $relay->publishNext());
    }
}
