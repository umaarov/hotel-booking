<?php

declare(strict_types=1);

namespace App\Modules\Reservations\Internal;

use App\Modules\Reservations\SagaLog;
use App\Modules\Reservations\SagaOutcome;
use App\Modules\Reservations\SagaRun;
use App\Modules\Reservations\SagaState;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

final class PostgresSagaLog implements SagaLog
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function start(SagaRun $run): void
    {
        $this->runs()->insert([
            'reservation_id' => $run->reservationId,
            'state' => $run->state->value,
            'guest_email' => $run->guestEmail,
            'amount' => number_format($run->amountInCents / 100, 2, '.', ''),
            'charge_request' => $run->chargeRequestId,
        ]);
    }

    public function move(SagaRun $run, SagaState $from): bool
    {
        return $this->runs()
            ->where('reservation_id', $run->reservationId)
            ->where('state', $from->value)
            ->update([
                'state' => $run->state->value,
                'refund_request' => $run->refundRequestId,
                'outcome' => $run->outcome?->value,
                'note' => $run->note,
                'updated_at' => $this->db->raw('now()'),
            ]) === 1;
    }

    public function find(string $reservationId): ?SagaRun
    {
        $row = $this->runs()->where('reservation_id', $reservationId)->first();

        return $row === null ? null : $this->toRun($row);
    }

    public function unfinished(): array
    {
        return $this->runs()
            ->whereIn('state', array_map(fn (SagaState $state): string => $state->value, SagaState::unfinished()))
            ->orderBy('reservation_id')
            ->get()
            ->map(fn (object $row): SagaRun => $this->toRun($row))
            ->all();
    }

    private function toRun(object $row): SagaRun
    {
        return new SagaRun(
            $row->reservation_id,
            SagaState::from($row->state),
            $row->guest_email,
            (int) round((float) $row->amount * 100),
            $row->charge_request,
            $row->refund_request,
            $row->outcome === null ? null : SagaOutcome::from($row->outcome),
            $row->note,
        );
    }

    private function runs(): Builder
    {
        return $this->db->table('saga_runs');
    }
}
