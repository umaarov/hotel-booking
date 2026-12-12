<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

enum Comparison
{
    case Same;
    case Older;
    case Newer;
    case Clash;
}
