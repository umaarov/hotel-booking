<?php

declare(strict_types=1);

namespace App\Modules\Payments\Internal;

use App\Modules\Payments\PaymentService;
use App\Modules\Payments\PaymentStatus;

final class SimulatedPaymentService implements PaymentService
{
    public function takeDeposit(string $reservationId, int $amountInCents): PaymentStatus
    {
        return $amountInCents > 0 ? PaymentStatus::Paid : PaymentStatus::Declined;
    }
}
