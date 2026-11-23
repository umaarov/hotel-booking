<?php

declare(strict_types=1);

namespace App\Hotel;

final readonly class Guest
{
    public function __construct(
        public string $name,
        public string $email,
    ) {}
}
