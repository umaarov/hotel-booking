# ADR-001: One application with four modules

Status: Accepted, 27 November 2026

## Context

One small team builds and releases the whole hotel app. It has four business areas: Rooms, Reservations, Payments and Notifications (see `contexts.md`). Two quality scenarios matter most: S2, a room is never booked twice, and S3, a failed message does not lose a booking (see `quality-scenarios.md`). No area has to be released or scaled on its own today.

## Decision

Build one application with four modules in `app/Modules/`. Each module has a public contract. The rest of its code is internal and lives in its `Internal` folder. Reservations owns the booking rule. Tests fail when a module uses the internal code of another module, when Rooms depends on another module, or when Payments or Notifications depend on Reservations.

## Alternatives considered

- **Separate services for Payments and Notifications.** Each could be released and scaled alone. But every call would cross a network, so we would have to handle network failures and retries, and deploy and watch more parts. Rejected for now.
- **One application without borders.** Less work today. But nothing would stop one area from using the internal classes of another, and splitting the app later would get harder. Rejected.

## Consequences

Good:
- One build and one deployment.
- Modules call each other directly, without a network.
- The booking rule lives in one place.

Bad:
- All modules are released together.
- PHP does not enforce the borders. They hold only while the tests are run.

## Revisit when

A module needs its own release schedule or its own scaling, and measurements show it.
