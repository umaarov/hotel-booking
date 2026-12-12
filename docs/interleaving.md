# The interleaving that double-books R7

## What I ran

One app instance in FrankenPHP, with `HOTEL_SLOW_STEP=1`. `php tools/race.php` sends two bookings for R7, 12–14 November: Maya's first, Omar's 500 ms later.

```text
Maya -> 201 Created {"id":"R101","status":"Confirmed","notificationFailed":false}
Omar -> 201 Created {"id":"R102","status":"Confirmed","notificationFailed":false}

Accepted bookings for R7 on 12-14 Nov: 2
DOUBLE BOOKED: the room has two confirmed reservations for the same nights.
```

## The interleaving, statement by statement

Taken from the PostgreSQL statement log of that run. Maya and Omar used two different database connections. The log does not show results; both checks found nothing, because both bookings were accepted. The reads of the rooms table are left out.

| # | Time | Maya's request | Omar's request | What the database holds |
|---|---|---|---|---|
| 1 | 06.663 | `BEGIN` | | no confirmed reservation for R7 |
| 2 | 06.668 | overlap check (`select exists`): none | | unchanged |
| 3 | 07.178 | | `BEGIN` | unchanged |
| 4 | 07.180 | | overlap check: none | unchanged, Maya has inserted nothing |
| 5 | 07.676 | `SELECT nextval` | | unchanged |
| 6 | 07.678 | `insert R101` | | R101 exists, not yet committed |
| 7 | 07.683 | `COMMIT` | | R101 is visible to everyone |
| 8 | 08.190 | | `SELECT nextval` | unchanged |
| 9 | 08.192 | | `insert R102` | R102 is added next to R101 |
| 10 | 08.195 | | `COMMIT` | two confirmed reservations for the same nights |

Omar's check (row 4) was true when it ran. By the time of his insert (row 9) it was not, and nothing looked again. The gap between the check and the save is the whole bug.

## Which anomaly this is

Write skew: both requests read the same set of rows, found it empty, and each inserted a different row. It is not a lost update, because neither overwrote the other. Repeatable Read does not stop it, because no row that either request read was changed. Serializable does, by aborting one of the two transactions.

`SELECT ... FOR UPDATE` on the overlapping reservations does not help. At the time of the check there are none, so there is nothing to lock.

## The rule that is broken

A room never has two confirmed reservations for the same night.

## The repairs, and what each one cost

| Repair | Stopped the double booking? | What it cost |
|---|---|---|
| Check inside the app's own store | Only inside one process: `hotel:demo --race` now gives the room to one guest. The web app does not use this store, and two instances still double-booked. | Almost nothing, and it protects nothing that is shared. |
| `SELECT ... FOR UPDATE` on a guard row | Yes | Omar waited 0.98 seconds for a room he did not get. Every booking of a room queues behind the one in front. |
| Version check on the guard row | Yes | Nobody waited. The loser rolled back and did the work a second time. |
| Exclusion constraint on `reservations` | Yes, on one instance and on two, and for a direct `INSERT` | The double booking had to be cleared first, and inserts for one room had to be put in a queue to avoid deadlocks. |

## The check inside the app

`InMemoryReservationStore::save()` now refuses an overlapping reservation by throwing `OverlapRejected`, and `BookingService` answers `Unavailable`. The course puts a lock around the check and the append. PHP needs none here: the demo interleaves with Fibers, and a Fiber is never interrupted inside `save()`.

This does not help the web app. PHP requests share no memory, so the rows have to live in the database, and so does the rule.

## Two instances

A second container was started on port 5081, sharing the same PostgreSQL and Redis:

```sh
HOTEL_SLOW_STEP=1 docker compose up -d app
HOTEL_SLOW_STEP=1 docker compose run -d --rm --publish 5081:5080 --name hotel-app-2 app
php tools/race.php http://127.0.0.1:5081
```

Both answers were 201 and the table held two confirmed rows. A rule that several processes must obey has to live in the thing they share.

## The guard row experiments

These two were run as plain SQL in two `psql` sessions, not through the app. A temporary table held one row for each room:

```sql
CREATE TABLE room_booking_guard (room text PRIMARY KEY, version integer NOT NULL DEFAULT 0);
INSERT INTO room_booking_guard (room) VALUES ('R7'), ('R8');
```

Times are seconds on the database clock.

### Lock the row (`SELECT version ... FOR UPDATE`)

```text
35.112 Maya BEGIN
35.112 Maya holds the lock on R7
35.113 Maya overlap check sees 0
35.640 Omar BEGIN
35.641 Omar SELECT ... FOR UPDATE, waiting
36.621 Maya INSERT R101
36.623 Maya COMMIT, which releases the lock
36.623 Omar holds the lock now
36.625 Omar overlap check sees 1
36.626 Omar COMMIT, nothing inserted
```

Maya held her transaction open for 1.5 seconds. Omar's wait was 0.98 seconds. Only R101 was saved.

### Check the version (`UPDATE ... WHERE version = 0`)

```text
37.022 Maya BEGIN
37.023 Maya reads version 0
37.023 Maya overlap check sees 0
37.566 Omar BEGIN
37.566 Omar reads version 0
37.566 Omar overlap check sees 0
37.567 Omar UPDATE ... WHERE version = 0 matched 1 rows
37.567 Omar INSERT R102
37.568 Omar COMMIT
38.534 Maya UPDATE ... WHERE version = 0 matched 0 rows
38.535 Maya ROLLBACK, then tries again
38.537 Maya reads version 1
38.537 Maya overlap check sees 1
38.538 Maya COMMIT, nothing inserted
```

Only R102 was saved. A retry has to read everything again, including the overlap check, and needs a limit.

The guard table was dropped after the experiments.

## What it took to turn the constraint on

The table still held a double booking from the race, and PostgreSQL refused:

```text
ERROR:  could not create exclusion constraint "reservations_no_overlap"
DETAIL:  Key (room, daterange(check_in, check_out, '[)'::text))=(R7, [2026-11-12,2026-11-14)) conflicts with key (room, daterange(check_in, check_out, '[)'::text))=(R7, [2026-11-12,2026-11-14)).
```

After `UPDATE reservations SET status = 'Cancelled' WHERE id = 'R102';` the same `ALTER TABLE` worked. A cancelled row does not count.

The same race, with the same slow step, then gave:

```text
Maya -> 201 Created {"id":"R101","status":"Confirmed","notificationFailed":false}
Omar -> 409 Conflict {"title":"Unavailable","status":409,"detail":"The room is booked for at least one night of this stay."}

Accepted bookings for R7 on 12-14 Nov: 1
```

Two instances gave the same result. An overlapping `INSERT` typed into `psql` was refused:

```text
ERROR:  conflicting key value violates exclusion constraint "reservations_no_overlap"
```

## What I kept

The check before the save, the constraint behind it, and a lock for each room around the insert. The reasons are in `adr-003-booking-concurrency.md`.

