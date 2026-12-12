# ADR-002: Cache the free-room search in Redis

Status: Accepted, 12 December 2026

## Context

Every search asked PostgreSQL once for each room: 2,000 queries for 1,000 searches with two rooms. At the estimated peak with 40 rooms that is 133 queries a second (`capacity.md`). The answer to a search changes only when somebody books or cancels. The booking rule, that a room is never booked twice for one night, must not depend on an old copy.

## Decision

- Cache only `GET /rooms/availability`, in Redis. Look in Redis first, and ask PostgreSQL on a miss.
- The key is `availability:v{version}:{checkIn}:{checkOut}`. The value is the free rooms with their types. It lasts 30 seconds.
- Every successful booking or cancel raises `availability:version`, after the transaction has finished.
- Booking and cancelling never read the cache. PostgreSQL is the source of truth.

## Alternatives considered

- **No cache.** Simplest and always fresh, but every search costs one query for each room.
- **Only the 30-second limit.** Simple, but a search can show a booked room for up to 30 seconds.
- **Only the version.** Fresh after every change, but if raising it fails once, a wrong copy stays for ever.
- **Delete only the affected keys.** It keeps more of the cache, but the app would have to find every cached stay that shares a night with the booking.

## Consequences

- 1,000 searches for one stay cost 2 counted queries instead of 2,000, and the average time fell from 15.4 ms to 5.9 ms (`cache-experiment.md`).
- A cache hit does not use PostgreSQL at all.
- If raising the version ever fails, a wrong copy lives for at most 30 seconds.
- Every booking and cancel makes all cached searches old, so a busy sale lowers the hit rate.
- Redis is one more program to run. While it is down, searches fail, and a booking or cancel is saved but answers with an error. There is no fallback to PostgreSQL yet.
- Two misses at the same moment both ask PostgreSQL.

## Revisit when

Booking, not searching, limits the app, or the hit rate measured under load is much lower than in `cache-experiment.md`.
