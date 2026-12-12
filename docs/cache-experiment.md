# Cache experiment: the free-room search

PostgreSQL is the source of truth. This file measures the search before and after it is cached in Redis.

## How it is measured

`php tools/measure.php` sends 1,000 searches for 12–14 November, one after another, and prints the average, the p95 (the time that 95 of 100 searches beat) and the change in `GET /stats`.

Conditions: Apple M1 Pro, PHP 8.5.9, `php artisan serve` (PHP's built-in server, debug mode on), PostgreSQL 18 and Redis 8 in Docker. The database holds one confirmed booking (R7, 12–14 November), so each search answers R8 only.

## Measurements

| Run | Searches | Database queries | Cache hits | Average | p95 |
|---|---|---|---|---|---|
| No cache | 1,000 | 2,000 | 0 | 15.4 ms | 16.4 ms |

Three runs gave averages of 15.5, 15.3 and 15.4 ms, and p95 of 16.7, 16.2 and 16.4 ms. The table shows the third run.

The 2,000 queries are two for each search, one for each room. The counter only counts the reservation store. The app also reads the rooms table once in every search, so PostgreSQL receives three queries for each search.
