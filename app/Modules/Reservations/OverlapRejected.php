<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

use RuntimeException;

final class OverlapRejected extends RuntimeException {}
