<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

interface SagaLog
{
    public function start(SagaRun $run): void;

    public function move(SagaRun $run, SagaState $from): bool;

    public function find(string $reservationId): ?SagaRun;

    public function unfinished(): array;
}
