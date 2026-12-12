# What two-phase commit costs

`php tools/commit_cost.php` writes one row in each database, 200 times after 20 warm-up runs, in two ways. Measured on 12 December 2026 on one laptop, both databases in Docker.

| Run | One after the other, median / p95 | Two-phase commit, median / p95 |
| --- | --- | --- |
| 1 | 1.29 / 1.45 ms | 2.32 / 3.01 ms |
| 2 | 1.32 / 1.61 ms | 2.37 / 2.94 ms |
| 3 | 1.31 / 2.27 ms | 2.38 / 3.02 ms |

Two-phase commit takes about 1 ms more, 1.8 times as long.

- **Disk writes.** One after the other waits for 2: one commit in each database. Two-phase waits for 5: two prepares, the decision, and two commits of prepared transactions.
- **Locks.** Rows and locks stay held from the first write until `COMMIT PREPARED`, across two round trips to another server. Between prepare and commit nobody but the coordinator may end them.

The extra millisecond is small. The real price is the second point, shown in `two-databases.md`.
