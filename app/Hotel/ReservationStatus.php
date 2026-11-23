<?php

declare(strict_types=1);

namespace App\Hotel;

enum ReservationStatus: string
{
    case Confirmed = 'Confirmed';
    case Cancelled = 'Cancelled';
}
