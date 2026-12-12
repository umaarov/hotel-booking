# Hotel booking

A small booking API for a hotel with two rooms, built with Laravel 13 as a modular monolith: Rooms, Reservations, Payments and Notifications. It is a study project in software design and architecture.

## What it does

- Search free rooms, book a room, read and cancel a reservation, change its special request.
- Never sells a room twice: PostgreSQL refuses overlapping stays.
- Takes a deposit from a simulated card company with a saga.
- Sends the confirmation email through a transactional outbox and a Redis stream.

The API is described in [docs/openapi.yaml](docs/openapi.yaml).

## Run it

You need Docker, PHP 8.3 or newer and Composer.

```sh
composer install
cp .env.example .env
php artisan key:generate
docker compose build app
docker compose up -d
```

The API answers on port 5080.

```sh
curl 'http://localhost:5080/rooms/availability?checkIn=2026-11-12&checkOut=2026-11-14'
curl -X POST http://localhost:5080/reservations -H 'Content-Type: application/json' --data @docs/requests/maya-r7.json
docker compose logs worker
```

The database scripts run only on empty volumes. To start over: `docker compose down -v`.

| Service | What it is | Port |
| --- | --- | --- |
| `app` | the API (FrankenPHP) | 5080 |
| `relay`, `worker` | publish outbox notes, send emails | - |
| `db`, `replica` | hotel database and its read replica | 5432, 5433 |
| `payments` | the card company's database | 5434 |
| `cache`, `broker` | Redis | 6379, 6380 |

## Test it

```sh
php artisan test
```

The tests use in-memory parts and need no containers. `php artisan hotel:demo` walks through the booking rules.

## Documents

- [docs/design-notes.md](docs/design-notes.md): how the design grew, and where PHP differs
- `docs/adr-*.md`: decisions and what was rejected
- [docs/service-boundaries.md](docs/service-boundaries.md) and [docs/scorecard.md](docs/scorecard.md): what to split off, and why
