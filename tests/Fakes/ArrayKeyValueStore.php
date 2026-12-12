<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Http\KeyValueStore;

final class ArrayKeyValueStore implements KeyValueStore
{
    private array $values = [];

    public function get(string $key): ?string
    {
        return $this->values[$key] ?? null;
    }

    public function set(string $key, string $value, int $ttlSeconds): void
    {
        $this->values[$key] = $value;
    }

    public function increment(string $key): void
    {
        $this->values[$key] = (string) ((int) ($this->values[$key] ?? 0) + 1);
    }
}
