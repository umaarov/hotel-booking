<?php

declare(strict_types=1);

namespace App\Modules\Reservations;

final readonly class Guest
{
    public function __construct(
        public string $name,
        public string $email,
    ) {}
}
