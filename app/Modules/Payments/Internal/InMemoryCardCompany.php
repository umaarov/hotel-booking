<?php

declare(strict_types=1);

namespace App\Modules\Payments\Internal;

use App\Modules\Payments\CardCompany;
use App\Modules\Payments\ChargeStatus;
use App\Modules\Payments\RefundStatus;

final class InMemoryCardCompany implements CardCompany
{
    private array $decisions = [];

    private array $calls = [];

    private array $closed = [];

    public function __construct(private array $balancesInCents = [
        'maya@example.com' => 50000,
        'omar@example.com' => 50000,
        'nora@example.com' => 50000,
        'ali@example.com' => 10000,
    ]) {}

    public function charge(string $requestId, string $reservationId, string $guestEmail, int $amountInCents): ChargeStatus
    {
        $this->calls[] = "charge {$requestId}";

        if (isset($this->decisions[$requestId])) {
            return $this->decisions[$requestId] === 'charge' ? ChargeStatus::Charged : ChargeStatus::Declined;
        }

        if (isset($this->closed[$guestEmail]) || ($this->balancesInCents[$guestEmail] ?? 0) < $amountInCents) {
            $this->decisions[$requestId] = 'declined';

            return ChargeStatus::Declined;
        }

        $this->balancesInCents[$guestEmail] -= $amountInCents;
        $this->decisions[$requestId] = 'charge';

        return ChargeStatus::Charged;
    }

    public function refund(
        string $requestId,
        string $chargeRequestId,
        string $reservationId,
        string $guestEmail,
        int $amountInCents,
    ): RefundStatus {
        $this->calls[] = "refund {$requestId}";

        if (! isset($this->decisions[$chargeRequestId])) {
            $this->decisions[$chargeRequestId] = 'void';

            return RefundStatus::Refunded;
        }

        if ($this->decisions[$chargeRequestId] !== 'charge' || isset($this->decisions[$requestId])) {
            return RefundStatus::Refunded;
        }

        if (isset($this->closed[$guestEmail])) {
            return RefundStatus::Refused;
        }

        $this->balancesInCents[$guestEmail] += $amountInCents;
        $this->decisions[$requestId] = 'refund';

        return RefundStatus::Refunded;
    }

    public function closeCardOf(string $guestEmail): void
    {
        $this->closed[$guestEmail] = true;
    }

    public function balanceInCents(string $guestEmail): int
    {
        return $this->balancesInCents[$guestEmail] ?? 0;
    }

    public function calls(): array
    {
        return $this->calls;
    }
}
