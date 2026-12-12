<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use Stringable;

final readonly class SagaAnswer implements Stringable
{
    private function __construct(
        public ?string $reservationId = null,
        public ?SagaOutcome $outcome = null,
        public ?string $refused = null,
        public bool $inProgress = false,
        public bool $keyReused = false,
    ) {}

    public static function of(?SagaRun $run, string $reservationId): self
    {
        if ($run === null) {
            return new self($reservationId, SagaOutcome::Booked);
        }

        return $run->outcome === null
            ? new self($reservationId, inProgress: true)
            : new self($reservationId, $run->outcome);
    }

    public static function refused(string $reason): self
    {
        return new self(refused: $reason);
    }

    public static function keyReused(): self
    {
        return new self(keyReused: true);
    }

    public function __toString(): string
    {
        return match (true) {
            $this->outcome === SagaOutcome::Booked => "Accepted {$this->reservationId}",
            $this->outcome !== null => $this->outcome->value,
            $this->refused !== null => $this->refused,
            $this->inProgress => 'BookingInProgress',
            default => 'IdempotencyKeyReused',
        };
    }
}
