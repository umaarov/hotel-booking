<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Internal;

use App\Modules\Reservations\SagaLog;
use App\Modules\Reservations\SagaRun;
use App\Modules\Reservations\SagaState;

final class InMemorySagaLog implements SagaLog
{
    private array $runs = [];

    public function start(SagaRun $run): void
    {
        $this->runs[$run->reservationId] = $run;
    }

    public function move(SagaRun $run, SagaState $from): bool
    {
        if (($this->runs[$run->reservationId] ?? null)?->state !== $from) {
            return false;
        }

        $this->runs[$run->reservationId] = $run;

        return true;
    }

    public function find(string $reservationId): ?SagaRun
    {
        return $this->runs[$reservationId] ?? null;
    }

    public function unfinished(): array
    {
        return array_values(array_filter(
            $this->runs,
            fn (SagaRun $run): bool => in_array($run->state, SagaState::unfinished(), true),
        ));
    }
}
