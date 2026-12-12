<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Redis\Connections\Connection;

final class RedisKeyValueStore implements KeyValueStore
{
    public function __construct(private readonly Connection $redis) {}

    public function get(string $key): ?string
    {
        return $this->redis->command('get', [$key]);
    }

    public function increment(string $key): void
    {
        $this->redis->command('incr', [$key]);
    }
}
