# ADR-008: Sagas across systems, one database inside

Status: Accepted, 12 December 2026. Replaces ADR-007.

## Context

The deposit is now taken by a card company. It commits each charge at once and will not hold a transaction open for the hotel, so two-phase commit is not possible. The confirmation email was also still not safe: a killed worker lost it (`outbox-trace.md`).

## Decision

| Job | Decided | How |
| --- | --- | --- |
| A room is never sold twice | inside one database | the exclusion constraint, which counts Pending too |
| Booking and deposit | saga | hold, charge, confirm, run by `BookingSaga`; progress in `saga_runs` |
| Confirmation email | outbox | the note commits with the confirmation |
| Cancel | inside one database | one status change; the deposit is kept |
| Special request | version vector | a clash is noticed and kept, never guessed |

Each charge and refund carries a request id made once, so any step can be repeated. Unfinished runs are carried on when the app starts.

## Consequences

- A booking works with a system the hotel does not control, and no lock is held while it is asked.
- Others can see the middle of a booking: the room is Pending and not free.
- A refund can fail for good. Such a run is `stuck`, and a person has to read the in-tray.
- A run that waits for an unreachable card company is only retried when the app starts again. A timer would be better.
- Two more processes run beside the web app: the relay and the email service.
- A note that cannot be sent is tried again for ever and holds up the notes behind it. There is no dead-letter list yet.
- The queue of ADR-004 and its limit are gone. The outbox has no limit: it grows while the broker is down.

## Rejected

- **Two-phase commit** (ADR-007). It worked, and the card company cannot take part.
- **A choreographed saga**, where each part reacts to events. Nobody would own the question "is this booking finished?".
- **Charging before holding the room.** A guest could pay for a room that someone else gets.
- **Last write wins** for the special request. It drops one side without saying so.
