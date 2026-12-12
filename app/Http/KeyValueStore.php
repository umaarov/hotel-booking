<?php

declare(strict_types=1);

namespace App\Http;

interface KeyValueStore
{
    public function get(string $key): ?string;

    public function increment(string $key): void;
}
