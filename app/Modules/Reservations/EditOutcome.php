<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

enum EditOutcome
{
    case Applied;
    case Stale;
    case Clash;
    case Ahead;
    case NotFound;
}
