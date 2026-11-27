<?php

declare(strict_types=1);

namespace App\Modules\Payments;

interface PaymentService
{
    public function takeDeposit(string $reservationId, int $amountInCents): PaymentStatus;
}
