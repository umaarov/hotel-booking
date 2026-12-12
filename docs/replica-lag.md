# Replica lag

Measured on 12 December 2026 on one laptop. Primary and replica are PostgreSQL 18 containers, streaming, asynchronous. Both numbers come from `pg_stat_replication` on the primary.

```sql
SELECT replay_lag, pg_wal_lsn_diff(pg_current_wal_lsn(), replay_lsn) AS bytes_behind
FROM pg_stat_replication;
```

## Quiet, and right after a burst

The burst inserts 200,000 rows into a scratch table, and the query runs at once.

| Run | When | replay_lag | bytes_behind |
| --- | --- | --- | --- |
| Quiet | | 0.000538 s | 0 |
| 1 | right after | 0.000600 s | 33,715,384 |
| 1 | 3 s later | 0.107633 s | 0 |
| 2 | right after | 0.107633 s | 33,707,080 |
| 2 | 3 s later | 0.118358 s | 0 |
| 3 | right after | 0.018202 s | 33,707,056 |
| 3 | 3 s later | 0.001307 s | 0 |

`bytes_behind` is the one to trust. Right after a burst the replica was 34 MB behind while `replay_lag` still showed less than a millisecond or the value from the run before: it only reports the delay of the last change the replica has already replayed. Within 3 s the replica had caught up every time.

## Reading your own write

With replay paused on the replica (`SELECT pg_wal_replay_pause()`), Maya booked R101.

| Who asks for `/reservations/R101` | Answered by | Answer |
| --- | --- | --- |
| Maya, with her cookie | primary | 200 |
| Someone else | replica | 404 |
| Maya, more than 5 s later | replica | 404 |
| Anyone, after replay resumed | replica | 200 |

## The replica stopped

The booking page and the search answered from the primary (`Hotel-Read-From: primary`), and a booking answered 201.

## Synchronous replication, tried and removed

With `synchronous_standby_names = '*'` and `synchronous_commit = 'remote_apply'` the replica showed `sync`.

- Replica stopped: a booking did not answer within 10 s, and the primary showed no row for it.
- Replica started again: the row appeared. The waiting commit finished, although the client had given up.

Both settings were reset, and the replica is `async` again.
