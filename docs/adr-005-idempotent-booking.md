# ADR-005: A booking carries an Idempotency-Key

Status: Accepted, 12 December 2026

## Context

`POST /reservations` changes data, so sending it twice can do the work twice. When the answer is lost, the client has only two choices: send again, or leave the guest not knowing. Before this change the second attempt answered 409 for the guest's own booking.

## Decision

The client may send an `Idempotency-Key` header. The server keeps the key, a fingerprint of the request and the reservation id in the `idempotency_keys` table, which belongs to Reservations. The claim and the booking are one transaction. A repeat is answered with the stored reservation. A key reused for another request is refused with 422.

## Consequences

- A client can retry safely, also while the first attempt is still running.
- Every booking with a key costs one more insert and one update.
- The table grows. The promise to clients is 24 hours, and nothing removes old keys yet, so a cleanup job is needed before this runs for long.
- A client that makes a new key for every attempt gets no protection.

## Rejected

- **Check whether the booking already exists** (same guest, room and dates). A guest may really book the same room twice after cancelling, and two requests can both check before either saves.
- **Remember keys in Redis.** The claim could not commit together with the booking.
- **Make the client choose the reservation id and use PUT.** The hotel hands out ids, and it would change the API for every client.
