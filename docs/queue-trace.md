# The confirmation email and the queue

These runs were made with the Redis queue. It was later replaced by an outbox (`outbox-trace.md`).

`HOTEL_EMAIL_SECONDS` makes the simulated sender as slow as a mail server. `php tools/burst.php` sends 30 bookings, one after another: R7 and R8, one night each, 1 to 15 December. All 30 are allowed by the booking rule. Empty those nights before each run.

## Before: the email is sent inside the request

| Email takes | Accepted | Slowest booking | Total |
|---|---|---|---|
| 0 s | 30 | 40 ms | 0.5 s |
| 1 s | 30 | 1057 ms | 31.3 s |

The guest owns the room as soon as it is saved, and then waits one second for an email that changes nothing.

In this app it costs more than the wait. The email is sent before the transaction commits, so the lock on the room is still held. Four bookings for R7 on different nights, sent at once, with a one-second email:

```text
night 1 -> 201 after 1.073237 s
night 3 -> 201 after 2.085562 s
night 7 -> 201 after 3.093529 s
night 5 -> 201 after 4.108315 s
```

Each guest waits for the emails of everybody in front. A booking that rolled back after this point would also have sent a confirmation for a room that does not exist.

## With a queue and no limit

The request now puts the confirmation on a list in Redis, after the booking has committed. A second container (`worker`, running `php artisan notifications:work`) takes one at a time and sends it. The email still takes 1 s.

| | Slowest booking | Total for 30 | Waiting right after |
|---|---|---|---|
| Email inside the request | 1057 ms | 31.3 s | nothing waits |
| Queue | 36 ms | 0.5 s | 29 |

The four bookings for R7 sent at once each took about 30 ms, instead of 1 to 4 s. The worker then sent all 34 confirmations.

With the worker stopped, a booking still answered 201 in 66 ms. Its confirmation waited in Redis and was sent when the worker came back.

The 29 waiting emails are the new problem. Nothing refused them, and nothing would refuse 30,000.

## With a limit of 10 and counted refusals

The queue now takes at most `HOTEL_QUEUE_CAPACITY` confirmations (10 by default). When it is full, a confirmation is refused and counted. The booking still answers 201.

Right after the burst:

```text
{"notificationsAccepted":11,"notificationsRejected":19,"notificationsCompleted":0,"notificationsQueued":10}
```

13 seconds later:

```text
{"notificationsAccepted":11,"notificationsRejected":19,"notificationsCompleted":11,"notificationsQueued":0}
```

11 and not 10, because the worker takes the first one while the burst is still arriving. All 30 bookings were accepted, slowest 39 ms. Thirty bookings sent at the same moment gave the same 11 and 19.

Once the worker has caught up, `accepted = completed + queued`. While an email is being sent it is in neither, so the two sides can differ by one for each worker.

`rejected` above zero in normal running means guests are not getting their emails: the worker is too slow or there are too few of them. In this design they are not sent later.

## Stopping the worker

A mail server that takes 3 s, five bookings, and `docker compose stop worker` one second later.

| | Without signal handling | With signal handling |
| --- | --- | --- |
| Time to stop | 10.2 s: Docker waits, then kills | 2.0 s |
| Exit code | 137 (killed) | 0 |
| Right after the stop | completed 3, queued 1 | completed 1, queued 4 |
| After the worker starts again | completed 4 of 5 | completed 5 of 5 |

The worker traps `SIGTERM` and `SIGINT`, finishes the email in its hand and leaves the rest in Redis. It does not need to empty the queue first, because the queue does not live in the worker. This needs the `pcntl` extension in the image.

## What this design still loses

- A worker that is killed, or a machine that loses power, loses the email being sent.
- An app that dies between the commit and putting the job in the queue loses it too.
- A full queue refuses emails. They are counted and never sent.

All three need the same fix: record that an email is owed in the booking's own transaction. See `outbox-trace.md`.
