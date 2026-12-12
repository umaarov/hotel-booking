<?php

declare(strict_types=1);

namespace App\Http;

final readonly class ReadAnswer
{
    public function __construct(
        public mixed $result,
        public ReadFrom $from,
    ) {}
}
