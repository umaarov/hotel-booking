# Service boundaries

## What runs today

Taken from the running app after one booking on empty databases, 12 December 2026.

| Store or program | Runs where | Tables or keys | Written by |
| --- | --- | --- | --- |
| web app | container `app`, port 5080 | nothing of its own | - |
| relay, email service | containers `relay` and `worker`, same image and code as the app | nothing of their own | - |
| hotel database | container `db`, port 5432 | `reservations`, `saga_runs`, `idempotency_keys`, `clashes` | the API and the saga |
| | | `outbox` | the saga writes the note, the relay marks it sent |
| | | `emails` | the email service |
| | | `rooms` | `db/init.sql`; the front desk sets `in_service` by hand |
| replica | container `replica`, port 5433 | a copy of the hotel database | PostgreSQL itself |
| card company | container `payments`, port 5434 | `accounts`, `charges` | the card company, when the saga asks |
| cache | container `cache`, port 6379 | search answers, `availability:version`, `stats:*` | the API |
| broker | container `broker`, port 6380 | the stream `notes` | the relay |

R101 left a row in `reservations`, `saga_runs`, `outbox` (note 9001) and `emails`, a charge `c-R101` at the card company, and one entry in `notes`.

Four parts of one program write to the hotel database: the API, the saga, the relay and the email service.

## One change, three ways

Marketing rewrites the confirmation email.

| | Monolith | Modular monolith (today) | Microservices |
| --- | --- | --- | --- |
| Code that changes | the email code, and whatever reaches into it | only the Notifications module; the architecture test guards it | only the notification service |
| Released | the whole app | the whole app | the notification service |
| Restarted | everything | every process of the app: they share one image | the notification service |
| Who agrees on the day | everybody | booking team and marketing | marketing |

The booking team changes the rule for overlapping stays.

| | Monolith | Modular monolith (today) | Microservices |
| --- | --- | --- | --- |
| Code that changes | the booking code, and anything that copied the rule | Reservations, and the constraint in the schema | the booking service and its database |
| Released | the whole app | the whole app | the booking service |
| Restarted | everything | every process of the app | the booking service; bookings stop while it restarts |
| Who agrees on the day | everybody | booking team and marketing | booking team |

Microservices help the email change much more than the booking change. A split spares only the parts a change does not touch, and the overlap rule lives in the part that takes bookings: in all three ways bookings restart.

## Who owns what

The diagram is the page "Service boundaries" in `diagrams.drawio`.

| Capability | Module | Owner | Data it owns | What it needs from others | How it gets it |
| --- | --- | --- | --- | --- | --- |
| Sell each room once | Rooms, Reservations | booking team | `rooms`, `reservations`, `saga_runs`, `idempotency_keys`, `clashes` | the deposit | a call to Payments, which calls the card company |
| Take and refund deposits | Payments | booking team | none: the card company owns `accounts` and `charges` | the guest's money | a call |
| Remember that an email is owed | the outbox and its relay (code in Notifications) | booking team | `outbox` | - | written in the booking's own transaction |
| Tell the guest | Notifications | marketing team | `emails` | guest email, room, dates | an event: the note on the broker |

On the wrong side of the line: `emails` belongs to the email service and sits in the booking team's database.

## What fails with what

Both failures were made on the running app.

| Failure | The booking | The guest was told | In the booking's failure domain? |
| --- | --- | --- | --- |
| Broker stopped (an event) | R102 confirmed; note 9002 waited unsent and was emailed after the broker came back | 201 in 0.16 s | No |
| Card company stopped (a call) | R103 Cancelled at once, a refund owed; settled at the next start of the app, when `c-R103` became a void and Nora paid nothing | 503 DepositUnconfirmed in 0.23 s | Yes |

The deposit cannot be an event: "booked" is only true once the money is taken. The email can: the booking is finished whether or not it has gone out.

In this PHP app the email loop is already its own process, so a crash in the email code does not stop the web app. What the two still share is one codebase, one release and one database.
