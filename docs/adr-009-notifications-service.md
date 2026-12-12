# ADR-009: Notifications becomes its own service; everything else stays in one app

Status: Accepted, 12 December 2026

## Context

- The plan, not a measurement: the confirmation email changes every week, the booking rules about once a month.
- Today every email change releases the whole app: 5 releases a month, 4 of them for emails.
- The email service already gets everything from one event, the note on the broker. It writes one table, `emails`, in the booking team's database.
- The deposit is a call that the booking waits for. With the card company down, a booking fails.

## Decision

Take Notifications out as its own program with its own database for `emails`. It keeps reading the note from the broker. The outbox and the relay stay with the booking, because the note must commit with the reservation. Rooms, Reservations and Payments stay in one app.

## Consequences

- An email change no longer releases the booking app: 1 release a month instead of 5.
- SMS can be added inside the notification service alone.
- One more database to run, update, back up and watch, and it holds guest email addresses.
- The fields of the note (reservation id, guest email, room, check-in, check-out) become a contract between two teams. Renaming one needs both, and a contract test has to check it.
- The notification service cannot join `emails` with `reservations`. What it needs about a booking has to travel in the note.

## Rejected

- **Take Payments out.** One more program on a path the booking waits for, and no release is saved, because its rules change rarely.
- **Every module its own service.** Four programs and four databases for independence nobody has asked for. The confirm step, which checks the room and the reservation in one transaction, would become a call.
- **Stay one app.** 4 of every 5 releases of the booking app would be for emails, and each needs both teams to agree on the day.

## What would change our mind

- Email changes fall to about one a month: the gain is gone, stay one app.
- One developer does all of it: a second program costs more than it saves.
- The way deposits work starts to change every week: score Payments again.
