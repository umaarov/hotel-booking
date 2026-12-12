# The confirmation email and the queue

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
