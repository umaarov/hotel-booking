# Requirements: hotel booking app, version 1

Version 1 keeps all reservations in memory. Not in version 1: prices, payments, invoices, logins, housekeeping.

A stay is a half-open date range: the check-in day counts, the check-out day does not. A guest who leaves on the 14th does not block a guest who arrives on the 14th.

## R1 · Search
A guest or receptionist can list the rooms that are free for given dates.
Check: empty hotel, 12–14 November → R7, R8.
Proof: `Free rooms 12-14 Nov: R7, R8`

## R2 · Book
A guest or receptionist can book a free room. The app answers with a reservation id.
Check: Maya books R7 for 12–14 November → Accepted R101.
Proof: `Maya books R7 12-14 Nov: Accepted R101`

## R3 · No clash
A room never has two Confirmed bookings on the same night. Check-out must be after check-in.
Check: Omar asks for R7 on 13–15 → Unavailable. 15–15 → InvalidDates.
Proof: `Omar books R7 13-15 Nov: Unavailable` and `Omar books R8 15-15 Nov: InvalidDates`

More examples:
- Maya R7 12–14 → Confirmed (nights of the 12th and 13th).
- Omar R7 13–15 → Unavailable (night of the 13th).
- Nora R7 14–16 → Accepted (no shared night; the 14th is Maya's check-out day).
- R8 is already booked for 20–22 November. A request for R8 22–24 → Accepted (no shared night).
- Same R8 booking. A request for R8 21–23 → Unavailable (shared night: the 21st).

## R4 · Cancel
A booking can be cancelled. It is kept as Cancelled and no longer blocks the room.
Check: Maya cancels R101 → R7 is free again for 12–14.
Proof: `Maya cancels R101: True`, then `Free rooms 12-14 Nov: R7, R8`

## R5 · View
A booking can be looked up by its id.
Check: R101 → Maya, R7, 12–14 November, Confirmed.
Proof: the demo prints no line for this requirement, so the proof is the test `test_a_booking_can_be_looked_up_by_its_id` in `tests/Unit/BookingServiceTest.php`.

## R6 · Failed message
When the confirmation message cannot be sent, the booking stays saved and the answer is still Accepted. The answer also says that the message failed, so the hotel can send it again.
Check: Maya books R7 for 12–14 November while the sender is down → Accepted R101, the booking is saved, and the result reports the failed message.
Proof: the test `test_a_failed_confirmation_keeps_the_booking` in `tests/Unit/BookingServiceTest.php`.
