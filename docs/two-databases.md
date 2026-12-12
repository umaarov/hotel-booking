# One booking, two databases

Run with the two-phase version of the app. It was later replaced by a saga (`adr-008-sagas-and-one-database.md`), so the switch named below no longer exists.

A booking writes to the hotel database and takes a deposit in the payments database, which is a separate server. Walked through on 12 December 2026.

## One after the other

Omar books R8 for one night, 120 EUR. The hotel commits, and the session ends before payments commits.

| Database | What it holds afterwards |
| --- | --- |
| hotel | reservation R901, Confirmed |
| payments | no payment, Omar still has 500.00 |

The room is booked and unpaid. No order of two separate commits avoids this: the other order gives a paid and unbooked room.

## Two-phase commit, by hand

Both databases are asked to `PREPARE TRANSACTION`, and both sessions are closed.

| Moment | hotel | payments |
| --- | --- | --- |
| Both prepared, sessions closed | no R902 visible, `booking-R902` in `pg_prepared_xacts` | no payment visible, `payment-R902` in `pg_prepared_xacts` |
| Decision row written, then `COMMIT PREPARED` on both | R902 Confirmed | 120.00 paid, Omar has 380.00 |

A prepared transaction is a promise on disk. It survives the session, and only `COMMIT PREPARED` or `ROLLBACK PREPARED` ends it.

## The app dies between the phases

`HOTEL_CRASH_BETWEEN_PHASES=1` kills the app right after it writes the decision. Maya books R7.

| Step | What happened |
| --- | --- |
| Maya's request | no answer, the connection closed; the app exited with code 137 |
| hotel | `booking-R101` prepared; `decisions` says `commit` |
| payments | `payment-R101` prepared; Maya still has 500.00 |
| Omar books R7, 13-15 November | no answer: the request waits |
| `pg_stat_activity` | waiting on an advisory lock, blocked by `{0}` |
| `pg_locks` | locks held with no `pid`: they belong to the prepared transaction |
| By hand: read `decisions`, then `COMMIT PREPARED` on both | Omar gets 409, Maya has 260.00, nothing left prepared |

Nothing finishes this by itself. The restarted app does not look at `pg_prepared_xacts`, so the room stays locked until a person reads the decision and tells both databases.
