<?php

declare(strict_types=1);

namespace App\Http;

final class Stats
{
    private const SEARCHES = 'stats:searches';

    private const DATABASE_QUERIES = 'stats:databaseQueries';

    private const CACHE_HITS = 'stats:cacheHits';

    private const CACHE_MISSES = 'stats:cacheMisses';

    public function __construct(private readonly KeyValueStore $store) {}

    public function countSearch(): void
    {
        $this->store->increment(self::SEARCHES);
    }

    public function countDatabaseQuery(): void
    {
        $this->store->increment(self::DATABASE_QUERIES);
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

    private function read(string $key): int
    {
        return (int) $this->store->get($key);
    }
}
