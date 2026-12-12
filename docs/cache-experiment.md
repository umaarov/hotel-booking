# Cache experiment: the free-room search

PostgreSQL is the source of truth. This file measures the search before and after it is cached in Redis.

## How it is measured

`php tools/measure.php` sends 1,000 searches for 12–14 November, one after another, and prints the average, the p95 (the time that 95 of 100 searches beat) and the change in `GET /stats`.

Conditions: Apple M1 Pro, PHP 8.5.9, `php artisan serve` (PHP's built-in server, debug mode on), PostgreSQL 18 and Redis 8 in Docker. The database holds one confirmed booking (R7, 12–14 November), so each search answers R8 only.

## Measurements

| Run | Searches | Database queries | Cache hits | Average | p95 |
|---|---|---|---|---|---|
| No cache | 1,000 | 2,000 | 0 | 15.4 ms | 16.4 ms |
| Cache-aside, TTL 30 s | 1,000 | 2 | 999 | 5.9 ms | 8.0 ms |

Three runs gave averages of 15.5, 15.3 and 15.4 ms, and p95 of 16.7, 16.2 and 16.4 ms. The table shows the third run.

With the cache, Redis was emptied before each run (`redis-cli FLUSHALL`). Three runs gave averages of 6.1, 5.9 and 5.9 ms, and p95 of 8.4, 7.8 and 8.0 ms, each with 1 miss and 999 hits.

Both rows meet the target of a p95 of at most 1 second. The cache removes 1,998 of the 2,000 counted queries. The average also fell by more than half. A likely reason, not measured separately, is that a search without the cache has to open a new connection to PostgreSQL.

The 2,000 queries are two for each search, one for each room. The counter only counts the reservation store. The app also reads the rooms table once in every search, so PostgreSQL receives three queries for each search.

A cache hit does not use PostgreSQL at all. With the database stopped, a cached search still answered 200, and a search that was not cached failed with a server error.

## Stale result, before invalidation

Starting from an empty database and an empty cache, within 30 seconds:

1. Search 12–14 November: R7 and R8. It is a miss, and the answer is kept for 30 seconds.
2. Maya books R7 for 12–14 November: 201 `R101`.
3. Search again: R7 and R8. This is stale, because R7 is booked.
4. Omar asks for R7 for 13–15 November: 409 `Unavailable`.

The search was wrong, but no room was booked twice. Booking reads PostgreSQL and never the cache.

## After invalidation

Every successful booking or cancel now raises `availability:version`, which is part of each key. The same four requests from an empty database give:

1. Search: R7 and R8.
2. Maya books R7: 201 `R101`. The version becomes 1.
3. Search again: R8 only. The key with version 1 does not exist yet, so PostgreSQL is asked.
4. Omar asks for R7: 409 `Unavailable`.
