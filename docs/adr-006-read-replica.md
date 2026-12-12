# ADR-006: Reads that may be a moment old go to a replica

Status: Accepted, 12 December 2026

## Context

Searches and booking pages are read far more often than rooms are booked, and they share one database with the bookings. A streaming replica was measured: under a burst of writes it was 34 MB behind for a moment and caught up within 3 s; when quiet it was less than a millisecond behind. The numbers are in `replica-lag.md`.

## Decision

| Request | Database |
| --- | --- |
| Book, cancel, and the checks inside them | primary |
| Search, on a cache miss | replica |
| Booking page, `GET /reservations/{id}` | replica |
| Search or booking page, for 5 s after the same client booked or cancelled | primary |
| Any read when the replica does not answer | primary |

The 5 s window is remembered in a cookie, `hotel-wrote-at`, so any instance can apply it. `HOTEL_READ_YOUR_WRITES_SECONDS` changes it. `Hotel-Read-From` says which database answered.

## Consequences

- The primary does less reading, and a stopped replica does not stop the site.
- Another guest may see a room as free for a moment after it was taken. The booking is still refused by the primary.
- A search answer read from a lagging replica is cached and can stay for 30 s.
- Read-your-writes holds for one browser only. A guest who switches device, or whose client drops cookies, may not see the booking at once.
- A second database has to be run and watched, and its slot keeps up to 1 GB of changes while it is down.

## Rejected

- **All reads on the primary.** Simplest, and enough today. Reads and writes then compete as the site grows.
- **Synchronous replication.** No lag to explain, but with the replica stopped every booking hung.
- **Remembering the guest's log position** and reading a replica that has reached it. Exact, but more code and another query on every read.
