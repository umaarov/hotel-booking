# ADR-007: A booking and its deposit commit with two-phase commit

Status: Superseded by ADR-008

## Context

A booking now takes a deposit of 120 EUR for each night from a second database. With two separate commits a failure in between leaves a room that is booked and unpaid, shown in `two-databases.md`.

## Decision

The app is the coordinator, in this order:

1. Do the booking in the hotel database and take the deposit in the payments database, both uncommitted.
2. `PREPARE TRANSACTION` in both. If either refuses, roll both back and write `abort`.
3. Write `commit` in the `decisions` table. From here there is no way back.
4. `COMMIT PREPARED` in both.

A guest without enough money gets 402. A payments database that does not answer gets 503, and nothing is booked.

## Consequences

- A booking is paid or does not exist.
- About 1 ms more for each booking (median 2.4 ms against 1.3 ms for the commits).
- A coordinator that dies after step 2 leaves both databases holding locks. Nothing recovers this automatically: a person has to read `decisions` and finish by hand.
- Both databases must allow prepared transactions, and so must the replica.
- Every database in a booking has to support two-phase commit.

## Rejected

- **One commit after the other.** Fast, and wrong whenever something fails in between.
- **One database for both.** The simplest correct answer. The money is taken to be in a separate system, which this decision has to respect.
- **A saga** with a refund when a later step fails. It holds no locks, but others can see the middle of a booking, and every step needs a way to undo it.
