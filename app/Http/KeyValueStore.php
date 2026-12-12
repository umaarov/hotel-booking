<?php

declare(strict_types=1);

namespace App\Http;

interface KeyValueStore
{
    public function get(string $key): ?string;

    public function set(string $key, string $value, int $ttlSeconds): void;

    public function increment(string $key): void;
}
