# ADR-003: Keep the booking rule in the database

Status: Accepted, 12 December 2026

## Context

A room must never have two confirmed reservations for the same night. The only guard was the check in `BookingService`: look for an overlap, then save. Two requests at the same moment both find nothing and both save. It is write skew, and it happens with one app instance as well as with two. The trace is in `interleaving.md`.

## Decision

PostgreSQL enforces the rule with an exclusion constraint:

```sql
CREATE EXTENSION IF NOT EXISTS btree_gist;

ALTER TABLE reservations ADD CONSTRAINT reservations_no_overlap
    EXCLUDE USING gist (room WITH =, daterange(check_in, check_out, '[)') WITH &&)
    WHERE (status = 'Confirmed');
```

- The check before the save stays. It answers the ordinary case without a failed insert.
- When the constraint refuses a row, the PostgreSQL store throws `OverlapRejected` and the guest gets the same 409 `Unavailable`. The insert runs in a savepoint, so only that statement is undone. No other database error is hidden.
- Just before the insert, the store takes an advisory lock for the room (`pg_advisory_xact_lock`). It is released when the transaction ends. The lock does not protect the rule. It stops inserts for one room from deadlocking.

## Alternatives considered

- **A lock inside the app.** PHP requests share no memory, so it protects nothing, and a second instance would not see it anyway.
- **`SELECT ... FOR UPDATE` on a guard row.** It works. The loser waited 0.98 seconds in the experiment. Each room needs a guard row, and every piece of code that books has to remember to lock it.
- **A version number on a guard row.** It works and nobody waits. The loser does its work twice, the retry needs a limit, and every writer has to remember the rule.
- **Serializable isolation.** Not tried. It would need no new schema, but every transaction would have to handle a serialization failure and retry.

## Consequences

- The rule holds for every writer: any instance, any future endpoint, and a person typing SQL.
- The constraint could not be switched on while the double booking from the race was still in the table. One of the two reservations had to be cancelled first. A real hotel would have to call that guest.
- With the constraint and no lock, eight identical bookings sent at once still left one row, but some rounds answered 500: PostgreSQL ended the waiting inserts as deadlocks. Trying the transaction up to three times did not remove this (3 of 15 rounds still had 500 answers). With the lock, 25 rounds of eight gave one 201 and seven 409 each, with no deadlock.
- Inserts for the same room now queue, from the insert to the commit. The check is outside the lock.
- `db/init.sql` runs only for a new database. An existing one needs the two statements above.
- `php artisan test` uses the list store, so it does not reach the constraint. That was checked against the running app and in `psql`.
- A rule that needs more than one table cannot be written this way.

## When to revisit

- A rule appears that spans tables, such as a limit for one guest across several rooms.
- Another kind of write can make reservations overlap, such as changing the dates or moving a booking to another room. It must take the same lock and map the same refusal.
