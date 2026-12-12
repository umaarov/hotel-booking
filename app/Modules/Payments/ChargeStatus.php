<?php

declare(strict_types=1);

namespace App\Modules\Payments;

enum ChargeStatus
{
    case Charged;
    case Declined;
    case Unavailable;
}
