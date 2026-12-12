<?php

declare(strict_types=1);

namespace App\Http;

use Throwable;

final class Stats
{
    private const SEARCHES = 'stats:searches';

    private const DATABASE_QUERIES = 'stats:databaseQueries';

    private const CACHE_HITS = 'stats:cacheHits';

    private const CACHE_MISSES = 'stats:cacheMisses';

    public function __construct(private readonly KeyValueStore $store) {}

    public function countSearch(): void
    {
        $this->increment(self::SEARCHES);
    }

    public function countDatabaseQuery(): void
    {
        $this->increment(self::DATABASE_QUERIES);
    }

    public function countCacheHit(): void
    {
        $this->increment(self::CACHE_HITS);
    }

    public function countCacheMiss(): void
    {
        $this->increment(self::CACHE_MISSES);
    }

    public function counts(): array
    {
        return [
            'searches' => $this->read(self::SEARCHES),
            'databaseQueries' => $this->read(self::DATABASE_QUERIES),
            'cacheHits' => $this->read(self::CACHE_HITS),
            'cacheMisses' => $this->read(self::CACHE_MISSES),
        ];
    }

    private function increment(string $key): void
    {
        try {
            $this->store->increment($key);
        } catch (Throwable $failure) {
            report($failure);
        }
    }

    private function read(string $key): int
    {
        return (int) $this->store->get($key);
    }
}
