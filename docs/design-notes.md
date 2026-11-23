# Design notes

Short notes on decisions and on where PHP/Laravel differs from the Java/C# the course uses.

## Versions

- PHP 8.5.9 (CLI, installed with Homebrew on macOS)
- Laravel Framework 13.43.0 (needs PHP 8.3 or newer)
- Composer 2.10.1
- Created with `composer create-project laravel/laravel`, checked with `php artisan --version` on 2026-11-23.

## Why design before code

Low-level design decides which classes exist (Guest, Room, Reservation and so on), what data each class keeps, which methods it has, and which class calls which. We draw these decisions as UML diagrams first, because a diagram is cheap to change and code is not. Example: the overlap rule is written once, in `DateRange::overlaps()`. The website and the reception desk both call it, so they cannot give different answers for the same room.

## Where the methods live

- `Reservation::cancel()` lives in Reservation, because cancelling changes the reservation's own status. Nothing is deleted, so the history stays.
- `ReservationStore::hasOverlap()` lives in ReservationStore, because only the store can see all reservations and so only it can say whether one of them shares a night.

## Activity traces

Each trace follows the activity diagram "Activity - book". Maya already has R7 for 12–14 November.

- Omar, R7, 13–15 November. First diamond (check-out after check-in?): yes. Second diamond (a Confirmed booking shares a night?): yes, the night of the 13th. The request ends at Unavailable and nothing is saved.
- Nora, R7, 14–16 November. First diamond: yes. Second diamond: no, because Maya's check-out day (the 14th) is not a night she sleeps there. The reservation is saved as Confirmed, the email is sent, and the answer is Accepted with the next id (R102).
- Omar, R8, 15–15 November. First diamond: no, because check-out is the same day as check-in. The request ends at InvalidDates and nothing is saved. The second diamond is never reached.
