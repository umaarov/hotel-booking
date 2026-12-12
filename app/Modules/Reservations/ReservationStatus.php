<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

enum ReservationStatus: string
{
    case Pending = 'Pending';
    case Confirmed = 'Confirmed';
    case Cancelled = 'Cancelled';
}
