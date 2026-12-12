<?php

declare(strict_types=1);

namespace App\Modules\Payments;

interface CardCompany
{
    public function charge(string $requestId, string $reservationId, string $guestEmail, int $amountInCents): ChargeStatus;

    public function refund(
        string $requestId,
        string $chargeRequestId,
        string $reservationId,
        string $guestEmail,
        int $amountInCents,
    ): RefundStatus;
}
