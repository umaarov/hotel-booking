<?php

declare(strict_types=1);

namespace App\Modules\Payments;

enum PaymentStatus: string
{
    case Paid = 'Paid';
    case Declined = 'Declined';
}
