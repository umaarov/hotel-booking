# ADR-010: Serve the app with FrankenPHP in Docker

Status: Accepted, 12 December 2026

## Context

The app has to handle several requests at the same moment, as a real hotel site does. PHP's built-in server (`php artisan serve`) runs one process and answers one request at a time. Raced against it, two bookings for the same room gave one 201 and one 409, although nothing in the app protects the rule: the second request only waited for the first. A server like that hides concurrency bugs. Its several-workers option is experimental and meant for development only.

## Decision

Run the app with FrankenPHP (`dunglas/frankenphp`, PHP 8.5) as the service `app` in `docker-compose.yml`, on port 5080. It runs in classic mode: every request starts the app anew, as under php-fpm, and several threads serve requests at once. The image adds the `pdo_pgsql` extension, and `pcntl` for the queue worker. The project folder is mounted into the container.

## Alternatives considered

- **nginx with php-fpm.** The most common PHP setup, with one process for each request. It needs two containers and an nginx configuration for each instance.
- **Built-in server with `PHP_CLI_SERVER_WORKERS`.** Nothing to install, and it does show the race. It is not meant for production.
- **FrankenPHP worker mode (Octane).** The app stays in memory between requests, which is faster. State could then leak from one request into the next, and this project does not need the speed yet.

## Consequences

- One instance already runs requests side by side (16 threads on the development laptop). The race is reproduced with `HOTEL_SLOW_STEP=1 docker compose up -d app` and `php tools/race.php`.
- A lock in PHP memory cannot protect the booking rule, because requests share no memory. The protection has to be in something they all use.
- Docker is now needed to run the app as it is meant to run. Port 5080 is taken by the container, so `php artisan serve` needs another port.
- The tests still run on the host with `php artisan test` and need no container.
- Measurements in `cache-experiment.md` were taken on the built-in server. With FrankenPHP and the cache, 1,000 searches averaged 7.2 ms (p95 8.0 ms).

## Revisit when

Starting the app for every request becomes the main part of the response time. Then worker mode is worth its risks.
