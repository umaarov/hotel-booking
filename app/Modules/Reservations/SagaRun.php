<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

final readonly class SagaRun
{
    public function __construct(
        public string $reservationId,
        public SagaState $state,
        public string $guestEmail,
        public int $amountInCents,
        public string $chargeRequestId,
        public ?string $refundRequestId = null,
        public ?SagaOutcome $outcome = null,
        public ?string $note = null,
    ) {}

    public function charged(): self
    {
        return $this->with(SagaState::Charged);
    }

    public function done(): self
    {
        return $this->with(SagaState::Done, SagaOutcome::Booked);
    }

    public function declined(): self
    {
        return $this->with(SagaState::Compensated, SagaOutcome::DepositDeclined);
    }

    public function owingARefund(SagaOutcome $outcome): self
    {
        return $this->with(SagaState::Compensating, $outcome, refundRequestId: "r-{$this->reservationId}");
    }

    public function compensated(): self
    {
        return $this->with(SagaState::Compensated);
    }

    public function stuck(string $note): self
    {
        return $this->with(SagaState::Stuck, note: $note);
    }

    private function with(
        SagaState $state,
        ?SagaOutcome $outcome = null,
        ?string $refundRequestId = null,
        ?string $note = null,
    ): self {
        return new self(
            $this->reservationId,
            $state,
            $this->guestEmail,
            $this->amountInCents,
            $this->chargeRequestId,
            $refundRequestId ?? $this->refundRequestId,
            $outcome ?? $this->outcome,
            $note ?? $this->note,
        );
    }
}
