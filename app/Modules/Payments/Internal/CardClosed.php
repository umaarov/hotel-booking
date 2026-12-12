<?php

declare(strict_types=1);

namespace App\Modules\Payments\Internal;

use RuntimeException;

final class CardClosed extends RuntimeException {}
