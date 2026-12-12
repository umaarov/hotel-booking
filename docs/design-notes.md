# Design notes

Short notes on decisions and on where PHP/Laravel differs from the Java/C# the course uses.

## Versions

- PHP 8.5.9 (CLI, installed with Homebrew on macOS)
- Laravel Framework 13.43.0 (needs PHP 8.3 or newer)
- Composer 2.10.1
- Created with `composer create-project laravel/laravel`, checked with `php artisan --version` on 2026-11-23.

## Why design before code

Low-level design decides which classes exist (Guest, Room, Reservation and so on), what data each class keeps, which methods it has, and which class calls which. We draw these decisions as UML diagrams first, because a diagram is cheap to change and code is not. Example: the overlap rule is written once, in `DateRange::overlaps()`. The website and the reception desk both call it, so they cannot give different answers for the same room.

## Where the methods live

- `Reservation::cancel()` lives in Reservation, because cancelling changes the reservation's own status. Nothing is deleted, so the history stays.
- `ReservationStore::hasOverlap()` lives in ReservationStore, because only the store can see all reservations and so only it can say whether one of them shares a night.

## Activity traces

Each trace follows the activity diagram "Activity - book". Maya already has R7 for 12–14 November.

- Omar, R7, 13–15 November. First diamond (check-out after check-in?): yes. Second diamond (a Confirmed booking shares a night?): yes, the night of the 13th. The request ends at Unavailable and nothing is saved.
- Nora, R7, 14–16 November. First diamond: yes. Second diamond: no, because Maya's check-out day (the 14th) is not a night she sleeps there. The reservation is saved as Confirmed, the email is sent, and the answer is Accepted with the next id (R102).
- Omar, R8, 15–15 November. First diamond: no, because check-out is the same day as check-in. The request ends at InvalidDates and nothing is saved. The second diamond is never reached.

## Prediction

Written before the first run. Nora asks for R7 on 14–16 November, and Maya already has R7 for 12–14. Nora's check-in (the 14th) is not before Maya's check-out (the 14th), so the two stays share no night. Expected line: `Nora books R7 14-16 Nov: Accepted R102`. The store already holds one reservation, so the id is R101 + 1.

## The race

Prediction, written before the first run: when Maya and Omar book R7 for 12–14 November at the same moment, R7 will end with 2 Confirmed reservations. Both requests check before either one saves, so both checks see an empty store.

Result: `php artisan hotel:demo --race` printed `Maya: Accepted R101`, `Omar: Accepted R102` and `Confirmed reservations for R7 on 12-14 Nov: 2`. The prediction was right. In `BookingService::reserve()`, `hasOverlap()` (the check) and `save()` (the act) are two separate calls, and a second request can run between them. Both requests acted on an answer that was already out of date, so requirement R3 is broken. Every single-request example passes, so a test that sends one request at a time can never find this bug.

This is not fixed in version 1. A lock in the code would only help while the app is one process. The fix belongs in the database, in a later practice.

## Where PHP differs from the course language

- **Threads.** The course demo starts two threads. PHP has none, so the race demo uses two Fibers. A Fiber can pause inside a method and be resumed later. Each request pauses in the slow step, between its check and its save, so the other request runs in that gap. This reproduces the order of events inside one process. It is not a real race. A real one needs two separate processes, and that is the case under php-fpm.
- **Memory under php-fpm.** Each web request runs in its own process with its own memory. An in-memory `ReservationStore` would forget every booking when the request ends. Version 1 only runs from the command line. From the HTTP API on, the store has to be a database.
- **Slow step.** The course sleeps for 500 ms between check and save. Here `BookingService` takes an optional callable that runs at that point. It is null normally.
- **Types.** `record` becomes `final readonly class`. `enum` becomes a PHP backed enum (`ReservationStatus`). A value comparison such as `Room == room` becomes `Room::equals()`, because PHP compares objects by identity with `===`. `DateOnly` becomes `DateTimeImmutable` created from `YYYY-MM-DD`, so it is at midnight.
- **Entry point.** `Program.cs` becomes the Artisan command `php artisan hotel:demo` (add `--race` for the race). In the first version the classes lived in `app/Hotel/`, one class per file. They moved into modules later (see the P06 notes below).
- **Names.** The diagrams use the course names (`HasOverlap`). The code uses PHP style (`hasOverlap`).

# P04 design notes

## Refactoring

Refactoring changes how the code is organised (names, files, which class another class depends on) but not what the app does for the guest.

Must stay the same:
- The tests from Step 2: they all still pass after every small move.
- The demo output: the same nine lines as in P03.
- The race demo: it still prints "Double booking!". Refactoring does not fix bugs; the fix is a separate step.

## What our code breaks

- `BookingService` asks for exactly `ReservationStore`, a list in memory (D, dependency inversion). When the database arrives, `BookingService` would have to be edited only to change where the rows are kept.
- `BookingService` asks for exactly `EmailSender` (D and O, open for extension). Adding SMS would mean editing `BookingService`.
- There is no way to make the email fail in a test (D), so we cannot prove that a failed email keeps the booking.
- Not a problem in PHP: the course says all classes sit in one file (S, one job per file). Here every class is already in its own file, because PHP autoloading needs that.
- Left on purpose: the slow step inside `reserve()`. It exists only so the race can be shown, and it goes when the database arrives.

## How the refactoring looks in PHP

- `EmailSender` became `EmailNotificationSender`, and `ReservationStore` became `InMemoryReservationStore`. The names `ReservationStore` and `NotificationSender` now belong to two interfaces.
- `BookingService` asks for the two interfaces, so its constructor no longer names a concrete class. The slow-step hook was not touched.
- PHP interfaces have no `I` prefix here. The `HotelDemo` command is the only place that chooses the real classes and passes them in. Wiring through Laravel's service container comes later, together with the database store.
- The moves were made one at a time, with the tests run after each. The first rename move turned the tests red once, because a mechanical rename had not been applied to two files. It was fixed in that same move, and the tests went green before the next move started.

## Proof

- Tests: 16 passed, 0 failed (`php artisan test`). They include the six tests of this lesson, and they passed before and after the refactoring.
- Demo: the same nine lines as before. The output was compared with a copy saved before the first move, and there was no difference.
- Race: still double-booked (`Confirmed reservations for R7 on 12-14 Nov: 2`, then `Double booking!`). Compared with the copy saved before the first move, there was no difference.

## What the interfaces made easy

- **A fake sender in the tests.** `FakeNotificationSender` (in `tests/Fakes`) writes down the ids it would confirm, or throws on purpose. The confirmation tests now check the exact ids, `R101` and `R102`, and not only a count.
- **Rule R6, a failed message must not lose a booking.** This is new behaviour, so it is not a refactoring. The test was written first and failed with "The mail server is down.", because the error escaped from `reserve()`. After the fix, `reserve()` saves first, then tries to send. If sending fails, it still answers Accepted, and `BookingResult::notificationFailed` is true. The booking is not undone and not hidden. The result does not retry or resend; that is for a later practice.
- **SMS without touching `BookingService`.** `SmsNotificationSender` is one new class and one test. A checksum of `BookingService.php` taken before this step and after it was identical, so the file was not edited (O in SOLID).
- **Tests at the end of step 7:** 18 passed. The lesson counts 8: its six, R6 and SMS. We have 18 because the P03 tests stay.
- **Demo and race after step 7:** still identical to the output saved before the refactoring.

# P06 design notes

## Before

- Tests: 18 passed, 41 assertions (`php artisan test`).
- Demo: the same nine lines as after P04.
- Race: still double-books (`Confirmed reservations for R7 on 12-14 Nov: 2`, then `Double booking!`).

## Modules

| Module | Public contract (others may use) | Internal code (only the module, the wiring and the tests) |
|---|---|---|
| Rooms | `Room`, `RoomCatalog` | `InMemoryRoomCatalog` |
| Reservations | `BookingService`, `BookingResult`, `Reservation`, `DateRange`, `Guest`, `ReservationStatus`, `ReservationStore` | `InMemoryReservationStore` |
| Payments | `PaymentStatus`, `PaymentService` | `SimulatedPaymentService` |
| Notifications | `Confirmation`, `NotificationSender` | `EmailNotificationSender`, `SmsNotificationSender` |

Each module is a folder in `app/Modules/`. Its internal code is in the folder `Internal/`. `HotelDemo` is the wiring: the only application file that names internal classes. The tests may name them too.

Order of the moves: Rooms and Notifications first, because they depend on nothing. Then Reservations, which uses both. Payments is new, and nothing calls it yet.

## How the modules look in PHP

- **No "internal" keyword.** Java has packages and C# has `internal`. In PHP every class can be used from anywhere, so the folder name `Internal` is only a sign. A test has to keep the border.
- **Namespaces.** Composer finds `app/Modules/Rooms/Room.php` as `App\Modules\Rooms\Room`, so no autoload setting had to change.
- **Money.** The course uses a decimal type for the deposit amount. PHP has no built-in decimal type and floats round badly, so the amount is an integer number of cents.
- **Confirmation.** Notifications has its own message with five fields. `BookingService` builds it, so Notifications no longer depends on Reservations.
- **Empty folders.** Git does not keep empty folders, so each module folder appeared with its first file.

## Architecture rules

1. Reservations uses only the public contracts of other modules.
2. Rooms does not depend on any other module.
3. Payments and Notifications do not depend on Reservations.
4. Only a module itself and the wiring use its internal code.

Rules 1 to 3 come from this lesson. Rule 4 is ours: rules 1 to 3 would not notice Payments using the internal code of Rooms.

The checks are in `tests/Unit/ArchitectureTest.php` and run with `php artisan test`. The Java version uses the ArchUnit library, which reads compiled classes. Here a small test parses the PHP files with `nikic/php-parser` (it was already installed with PHPUnit and is now listed in `require-dev`). It turns every class name into its full name, so imports, grouped imports and full names written inside the code are all seen. A class name hidden in a string, such as `'App\Modules\...'`, is not seen.

## Broken on purpose

`BookingService` was changed to create `EmailNotificationSender` itself. Rules 1 and 4 failed, and both messages named `app/Modules/Reservations/BookingService.php` and the email sender class. The booking tests stayed green: 20 passed, 2 failed. After the change was removed the file was identical to the committed one, and all tests passed.

## After

- Tests: 22 passed, 49 assertions (the 18 from "Before" and 4 border checks).
- Demo: the same nine lines as before.
- Race: still double-books, with the same lines as before. Moving code does not fix it.

The decision is recorded in `adr-001-modular-monolith.md`, and the dependencies are drawn on the page "Modules" in `diagrams.drawio`.

# P07 design notes

## Capacity

The estimate is in `capacity.md`. At the peak, 3.33 searches a second cause 133 database queries a second, almost all of them from searches. This is why the free-room search is the first thing to measure and to cache.

## Database

- Two tables, one for each module: `rooms` belongs to Rooms and `reservations` belongs to Reservations. There is no foreign key between them, because each module keeps its own data.
- The database keeps three rules by itself: `id` is the primary key, so a second `R101` is refused; `status` can only be `Confirmed` or `Cancelled`; and `check_out` must be after `check_in`. The rule that two confirmed stays cannot share a night is still checked only by `BookingService`. It moves into the database when the double booking is fixed.
- `db/init.sql` runs only when the database is created for the first time. `docker compose down` keeps the data in the volume `hotel-data`. `docker compose down -v` deletes it, and the next start is an empty database again.
- From PostgreSQL 18 the image keeps its data under `/var/lib/postgresql`, so the volume is mounted there.
- The port on the laptop comes from `DB_PORT` in `.env` (default 5432). Docker Compose reads the same `.env` file as Laravel, so one setting changes both. The user, password and database are all `hotel`. That is only for a laptop.
- These files carry no comments, as the project rule says, so the explanations are here.

## API decisions

1. **Order of the free rooms.** Room numbers are text, so rooms come in text order: `R10` is before `R7`. The `after` value is compared as text too, so a client knows what the next page is.
2. **What a client compares.** A client compares the `title` of an error, such as `Unavailable`. The `detail` sentence is for people and may change.
3. **Room types.** The type is data from the `rooms` table, such as `Standard` or `Deluxe`. It is not a fixed list in the API, so a new type needs no change to the contract.

## API tests

The tests send requests through Laravel's HTTP test calls, with no server and no database. `setUp` puts the list store behind the API.

- Search for 12–14 November: 200 and the exact body with R7 and R8.
- Book Maya for R7, then Omar for R7 13–15 November: 201 with `R101`, then 409 `Unavailable`.
- Book with a check-out that equals the check-in: 400 `InvalidDates` as `application/problem+json`.
- Book Maya, then cancel `R101` twice: 204, then 404 `NotFound`.

Four more tests are ours. The lesson checks these by hand with curl on the list store, which cannot work in PHP (see below).

- Paging: `limit=1` gives R7 and `next` is `R7`, then `after=R7` gives R8 and `next` is null.
- A room the hotel does not have: 400 `UnknownRoom`.
- A body with a missing field: 400 `InvalidRequest`.
- `GET /openapi.yaml` serves the contract.

## How the web app looks in PHP

- **Routes.** `routes/api.php` has no `/api` prefix (`apiPrefix: ''` in `bootstrap/app.php`), so the paths are the ones in the contract. The api group has no session and no CSRF check, which suits a JSON API.
- **The controller.** `HotelController` is in `app/Http/Controllers`, outside the four modules. It reads the request, checks what the booking rule cannot check, calls `BookingService` once and builds the answer. It uses `UnitOfWork`, an interface in `app/Http`, to run that call.
- **Validation by hand.** The contract says 400 with problem details. Laravel's own validator would answer 422 with a different body, so the checks are written out. A date must match `YYYY-MM-DD` and survive a round trip through `DateTimeImmutable`, so `2026-02-30` is refused.
- **The wiring.** `AppServiceProvider` is the Laravel service container's wiring. It is the second place, after `HotelDemo`, that may name internal classes, and `ArchitectureTest` lists both.
- **One process for each request.** `php artisan serve` starts the app anew for every request, so the list store forgets everything between two requests. With curl, booking Maya twice answered 201 `R101` both times, and cancelling `R101` answered 404. The lesson expects 409 and then 204, which a program that stays running (Java, C#) gives. Here the list store shows that behaviour only in the tests. With PostgreSQL the curl requests behave as the lesson expects (see `api-check.md`).
- **Running it.** `php artisan serve --port=5080` uses PHP's built-in server, which handles one request at a time. The choice of a real server comes before the double-booking practice.

## PostgreSQL stores

`PostgresRoomCatalog` and `PostgresReservationStore` live in the `Internal` folders of Rooms and Reservations, and only the wiring names them. `BookingService` was not edited. The console demo and the race demo still use the lists.

- **Unit of work.** For each request the wiring opens a database transaction, creates a fresh store and a `BookingService`, runs the endpoint's work, and then calls `saveChanges()`. A new booking is inserted at once. A cancel only changes the object, and `saveChanges()` writes the new status.
- **No ORM in the store.** The course stores use an ORM (EF Core, JPA) that notices changed rows by itself. Here the store uses Laravel's query builder, so it remembers each reservation it hands out, with its status, and compares at the end.
- **Rooms are read in every request.** A Java or C# app reads the rooms once when it starts. PHP starts anew for each request, so the rooms table is queried each time, and twice for a booking (once to find the room, once for the service). This matters when the queries are counted for the cache.
- **The schema.** It comes from `db/init.sql`, as in the lesson. Laravel migrations are not used.
- **The transaction does not stop the double booking.** PostgreSQL's default level (read committed) lets two requests both see a free room. They can also both pick the same next id, and then the second insert is refused with a server error. This has not been reproduced over HTTP yet. It is fixed in a later practice.

## After

- Tests: 30 passed, 74 assertions (`php artisan test`). They need no database.
- The seven requests answered as expected against PostgreSQL.
- Restart check: after stopping and starting the app, Maya's booking `R102` was still there.

# P08 design notes

## Counting what a search costs

- **Counters live in Redis.** The course keeps the four counters in the app's memory. PHP starts anew for each request, so they would always be zero. They are kept under `stats:` keys and count from the last time Redis was started or emptied, not from the last start of the app.
- **Counting store.** `CountingReservationStore` wraps the PostgreSQL store, adds one for each question and passes the call on. `BookingService` was not edited.
- **A small contract.** `Stats` uses the `KeyValueStore` interface. The app gives it Redis, and the tests give it an array, so the tests need no Redis.
- **Redis client.** `predis/predis` is written in PHP and is installed by Composer. The other choice, the `phpredis` extension, has to be installed on every machine. `REDIS_PREFIX` is empty, so keys in `redis-cli` have exactly the names the code uses.
- **The measurement tool.** `tools/measure.php` reuses one curl handle, but PHP's built-in server closes the connection after each answer, so every search opens a new one.

## Cache rule

Booking and cancelling never read the cache. PostgreSQL is the source of truth.

## The cache in PHP

- **What is stored.** The key is `availability:v{version}:{checkIn}:{checkOut}` and lasts 30 seconds. The course stores only the free room numbers and takes the room types from a list the app read at start. PHP has no such list between requests, so the stored value holds each free room's number and type. A hit then needs no PostgreSQL query.
- **Where it is.** `AvailabilityCache` uses the same `KeyValueStore` contract as the counters, so the tests run the real key and version code with an array in place of Redis. The array ignores the 30-second limit.
- **When the version rises.** Only after a 201 or a 204, and after the database transaction has finished. Raised earlier, a search in between could store the old answer under the new version.
- **If Redis is down.** A search fails. A booking is saved in PostgreSQL but the request ends in an error, because the version cannot be raised. There is no fallback yet.
- **A counter must not stop a booking.** The counters are written while the booking's transaction is open. In the first version a stopped Redis therefore rolled the booking back. Now a counter that cannot be written is logged and skipped, and a test keeps it that way.

## Tests of the cache

- A second search is answered from the cache: one hit, one miss, two queries.
- A booking and a cancel each make the next search fresh. With the line that raises the version after a booking removed, this test failed.

## After

- Tests: 33 passed (`php artisan test`). The console demo prints the same nine lines, and the race demo still double-books.
- Measurements: 2,000 counted queries and 15.4 ms on average without the cache, 2 queries and 5.9 ms with it (`cache-experiment.md`).
- Stale result: seen on the running app, then fixed by raising the version after every booking and cancel.

The decision is recorded in `adr-002-cache-availability.md`.

# P09 design notes

## Reservation ids

Ids came from counting the rows, so two requests that counted at the same moment got the same id. PostgreSQL now hands them out from the sequence `reservation_ids`, and the list store counts its own rows. `db/init.sql` runs only for a new database, so a database that already exists needs:

```sql
CREATE SEQUENCE reservation_ids START 101;
SELECT setval('reservation_ids', GREATEST(101, (SELECT count(*) FROM reservations) + 101), false);
```

## Making the race happen

- **Slow step.** `HOTEL_SLOW_STEP=1` makes each booking wait one second between its check and its save. It is read in `config/hotel.php` and is off unless the variable is set. It does not create the bug, it only makes it easy to hit.
- **Race tool.** `php tools/race.php` sends Maya's booking and, 500 ms later, Omar's. The course uses async tasks. PHP sends both with `curl_multi`. A second address can be given for Omar.

## The server matters

The same race was run against PHP's built-in server twice, with `HOTEL_SLOW_STEP=1`:

| Server | Answers | Confirmed rows |
|---|---|---|
| `php artisan serve --no-reload` (one process) | 201 and 409 | 1 |
| `PHP_CLI_SERVER_WORKERS=4 php artisan serve --no-reload` | 201 and 201 | 2 |

With one process the tool reports that all is correct, although nothing protects the rule: Omar's request simply waits until Maya's is finished. A test on such a server cannot find this bug. The PHP manual calls the several-workers option experimental and not for production, and it does not work on Windows. Laravel ignores the variable without `--no-reload`.

## The web server

The app now runs in FrankenPHP (`docker compose up -d`, port 5080). The reasons are in `adr-010-web-server.md`. In the container it reaches PostgreSQL as `db` and Redis as `cache`; these settings in `docker-compose.yml` override `.env`.

With `HOTEL_SLOW_STEP=1`, one instance double-books: both calls answer 201 and the table holds two confirmed rows. The seven requests of `api-check.md` were run again against FrankenPHP and gave the same answers.

## The store refuses an overlap

`ReservationStore::save()` now promises to refuse an overlapping reservation. The list store keeps the promise with a check inside `save()`. The PostgreSQL store did not keep it at this step. The two new tests use Fibers where the course uses two threads. The trace and the repairs that were tried are in `interleaving.md`.

## After

- **Before:** the rule lived in one `if` in `BookingService`, and two requests could both pass it.
- **After:** PostgreSQL refuses the second row. The app turns that refusal into `Unavailable`.
- **Savepoint.** In PostgreSQL a failed statement spoils the whole transaction. The store runs the insert inside a nested `transaction()`, which Laravel turns into a savepoint, so the request can still finish.
- **One step the course does not have.** The store locks the room with `pg_advisory_xact_lock` before the insert. Without it, eight bookings at once could end in deadlocks and 500 answers.
- **Ids can skip numbers.** A refused booking has already taken an id from the sequence.
- **An existing database** needs the extension and the constraint added by hand (`adr-003-booking-concurrency.md`). Cancel any double bookings first.


# P10 design notes

## What the email costs

The sender can be made slow with `HOTEL_EMAIL_SECONDS` (`config/hotel.php`). The numbers are in `queue-trace.md`. The email is sent inside the database transaction, so it must not only leave the request: it must also wait until the booking has committed.

## Out of the request

- **Two processes instead of a thread.** The course starts a worker thread inside the app. A PHP request ends when it has answered, so the worker is its own process: `php artisan notifications:work`, in the `worker` service.
- **The queue is a Redis list**, because the two processes share no memory. It survives a restart of the app or the worker. It does not survive losing the Redis container.
- **After the commit.** `QueuedNotificationSender` puts the job on the list only when the transaction has committed (`DB::afterCommit`). A booking that rolls back sends nothing, and the room lock is not held for the email.
- **A failure to queue** (Redis down) is reported and does not fail the booking. It can no longer set `notificationFailed`, because it happens after the service has answered.
- **The worker runs the code it started with.** After changing code, run `docker compose restart worker`.
- **Our own queue, not `queue:work`.** The course needs a hard limit and four counters, and Laravel's queue has no limit to set.

## The limit and the counters

- **One step in Redis.** "Is it full?" and "add it" run as one Lua script (a small program Redis runs without letting another command in between). As two commands, many requests at once could all see room and go over the limit.
- **Counters live in Redis**, next to the list, because the app writes two of them and the worker writes one. `GET /stats` reads them through the `NotificationQueue` contract.
- **Refused, not waiting.** A full queue never makes a booking wait, and never fails it.
- **More workers** means more containers: `docker compose up -d --scale worker=3`.
- **Tests use the list version of the queue.** The Lua script is checked on the running app with `tools/burst.php`.

## Six ways to run the background work

The work: send one email after a booking. Nobody waits for it, it has one stage, it needs a limit, and it shares no state with anything.

- **Bounded queue and worker (kept).** One stage, a limit, and work that outlives the request.
- **Actor, one per room: rejected.** It would put bookings for a room in a line, and so move the booking rule out of the database.
- **Reactive pipeline: rejected.** Its strength is many stages that slow each other down. There is one stage.
- **Fork–join: rejected.** It splits work and waits for all the parts. Nobody waits for this email, and it is not part of the booking.
- **Structured concurrency: rejected.** It keeps work inside the request that started it. This email must outlive the request. Laravel's `defer()` is the same kind of thing: it runs after the response, but still inside the request's process.
- **Software transactional memory: rejected.** It combines changes to shared memory. PHP requests share no memory, and there is nothing to combine.

The kept shape still cannot promise delivery: a worker that is killed loses the email in its hand.

# P11 design notes

## The problem

A client that gets no answer cannot know whether the booking was made. It sends the request again, and the guest sees 409 for a room that is in fact booked in their name. The test `the same key twice makes one booking` was written first and failed for exactly this reason: the second request answered 409.

## The key

The client makes one `Idempotency-Key` for each booking and sends it on every attempt. The server stores the key, a fingerprint of the request (MD5 of the five fields) and the reservation id in `idempotency_keys`, in the same transaction as the booking.

- The same key and the same request answer the first 201 again, byte for byte.
- The same key with a different request answers 422.
- A refused booking removes its key, so the client may try again.
- No header: every request is a new booking, as before.

Eight requests with one key, sent at the same moment to the running app, all answered 201 R102 and made one reservation. The second claim waits on the primary key until the first transaction ends.

The lesson claims the key with a plain insert and catches the unique violation inside a savepoint. Here the insert says `ON CONFLICT DO NOTHING`, which waits the same way and raises nothing.

## Retrying

`App\Support\Backoff` retries only a `TemporaryFailure`: a timeout, a lost connection, a 503. A 400 or 422 would fail again. The ceiling starts at 100 ms and doubles to 3200 ms, the wait is a random time up to the ceiling, and it gives up when the next wait would pass the deadline.

# P12 design notes

A `replica` service copies the database. `GET /reservations/{id}` is new. Which database answers is in `adr-006-read-replica.md`, and the measurements are in `replica-lag.md`.

Laravel can split reads and writes by itself (`read` and `write` in the database config, with `sticky`). `sticky` only remembers a write within one request. Under FrankenPHP the next request starts fresh, so the app keeps the note in a cookie and picks the connection itself.

A request that writes never touches the replica. The `replica` connection has a 2 second connect timeout, and any database error on it is reported and the read is asked again on the primary.

# P12b design notes

A booking takes a deposit through the Payments contract, and the two databases commit together. See `two-databases.md`, `two-phase-cost.md` and `adr-007-two-phase-commit.md`.

## Two-phase commit in PHP

Java has XA and a transaction manager for this. PHP has nothing of the kind, so the coordinator was written by hand (`App\Http\TwoPhaseCommit`, replaced by the saga in P12c) with the SQL commands of PostgreSQL. Laravel does not know about `PREPARE TRANSACTION`: after it the connection is no longer in a transaction, and `rollBack()` is called only to reset Laravel's own counter.

`DB::afterCommit` cannot be used here, so the confirmation is collected during the booking and queued after both commits.

## Stopping in PHP

The course languages keep the queue in the web process, so shutting down has to drain it. Here the queue is in Redis and the worker is its own process. A clean stop only has to finish the current email. PHP needs `pcntl` to receive the signal, and `usleep` returns early when a signal arrives, so the pretend mail server sleeps again until its time is over.

# P12c design notes

A booking is now a saga (`saga-trace.md`), the email leaves through an outbox (`outbox-trace.md`), and a special request carries a version vector (`clash-report.md`). The decisions are in `adr-008-sagas-and-one-database.md`.

If the hotel could keep its own money, the deposit is the job that would move back inside one database.

## How PHP differs

- The course apps run the relay and the email service as threads inside the web app. PHP under FrankenPHP has no thread that lives between requests, so they are two more processes from the same image: `outbox:relay` and `notifications:work`.
- "Before the app takes a request" is `php artisan saga:recover` in the container's start command, ahead of FrankenPHP.
- A crash is imitated with `posix_kill`. The containers run with `init: true`, because the first process of a container ignores `SIGKILL` sent from inside.
- Two-phase commit is gone from the app. `two-databases.md` and `tools/commit_cost.php` still show it, so the databases keep `max_prepared_transactions`.

# P13 design notes

The inventory, the owners and the two failures are in `service-boundaries.md`, the scores in `scorecard.md`, the decision in `adr-009-notifications-service.md`. No code changed for P13.

Before the notification service can be released alone, the two teams have to agree on the fields of the note and on how a field is ever added or removed.
