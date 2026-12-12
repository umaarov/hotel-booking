<?php

declare(strict_types=1);

namespace App\Http;

final class AvailabilityCache
{
    private const TTL_SECONDS = 30;

    private const VERSION_KEY = 'availability:version';

    public function __construct(private readonly KeyValueStore $store) {}

    public function key(string $checkIn, string $checkOut): string
    {
        $version = $this->store->get(self::VERSION_KEY) ?? '0';

        return "availability:v{$version}:{$checkIn}:{$checkOut}";
    }

    public function get(string $key): ?array
    {
        $rooms = $this->store->get($key);

        return $rooms === null ? null : json_decode($rooms, true, flags: JSON_THROW_ON_ERROR);
    }

    public function put(string $key, array $rooms): void
    {
        $this->store->set($key, json_encode($rooms, JSON_THROW_ON_ERROR), self::TTL_SECONDS);
    }

    public function invalidate(): void
    {
        $this->store->increment(self::VERSION_KEY);
    }
}
