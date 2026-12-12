<?php

declare(strict_types=1);

namespace App\Modules\Payments;

enum RefundStatus
{
    case Refunded;
    case Refused;
    case Unavailable;
}
