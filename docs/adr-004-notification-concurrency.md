# ADR-004: Send confirmation emails from a bounded queue

Status: Superseded by ADR-008: the queue was replaced by an outbox

## Context

The confirmation email was sent inside the booking request. With a mail server that takes one second, a booking took 1057 ms, and 30 bookings took 31.3 s. The email was also sent before the commit, so bookings for one room waited for each other's emails. The numbers are in `queue-trace.md`.

A queue with no limit only moves the problem: a burst of 30 left 29 emails waiting, and nothing would refuse 30,000.

## Decision

- A list in Redis holds at most 10 confirmations (`HOTEL_QUEUE_CAPACITY`).
- One worker process (`php artisan notifications:work`) sends them one at a time.
- The job is added only after the booking has committed.
- A full queue refuses the email and counts it. The booking still succeeds.
- `GET /stats` shows accepted, rejected, completed and queued.
- Asked to stop, the worker finishes the email it is sending and leaves the rest in Redis.

## Alternatives considered

- **Send inside the request.** Simplest. Every guest waits for the mail server, and when it is down, booking looks broken.
- **A queue with no limit.** The limit is then the memory of the machine, chosen by accident.
- **An actor for each room.** It serialises a room's work, which would move the booking rule out of the database.
- **A reactive pipeline.** Much to take on for one stage.
- **Fork–join.** It waits for the parts, and nobody waits for this.
- **Structured concurrency, or `defer()` in Laravel.** Both tie the email to the request, and have no limit.
- **Software transactional memory.** There is no shared state to combine.
- **Laravel's queue (`queue:work`).** Good tooling, but it has no limit to set, so the limit and the counters would still be ours.

## Consequences

- A booking answers in about 40 ms and does not depend on the mail server.
- Under a burst some guests get a room and no email. It is counted, and nothing sends it later.
- A worker that is killed loses the email it was sending, and nothing records which one.
- Emails waiting in Redis survive a restart of the app or the worker, not the loss of the Redis container.
- The worker is one more process to run, and it must be restarted after a code change.

## When to revisit

- A lost confirmation stops being acceptable. The job then has to be written in the same transaction as the booking (an outbox).
- `notificationsRejected` is regularly above zero.
- A second kind of background job appears. Then a full job runner is cheaper than our own code.
