# Hotel contexts

A context is one business area with its own words and rules. The hotel has four: Rooms, Reservations, Payments and Notifications. Reservations is the core one, because correct bookings are the reason the app exists. The picture is the page "Context map" in `diagrams.drawio`.

## Words

| Word | Meaning here | Name in our code |
|---|---|---|
| Guest | A person who stays at the hotel, with a name and an email | `Guest` |
| Room | One room the hotel sells, such as R7 | `Room` |
| Room type | The kind of room, such as Standard or Deluxe | `Room::$type` |
| Nightly price | What one night in a room costs; it depends on the room type | not in code yet |
| Out of service | A room that cannot be offered, for example during repairs | not in code yet |
| Stay | Check-in to check-out, half-open: 12–14 November means the nights of the 12th and 13th | `DateRange` |
| Reservation | A guest, a room, a stay and a status, with an id such as R101 | `Reservation` |
| Confirmed | The room is promised to this guest for these nights | `ReservationStatus::Confirmed` |
| Cancelled | The promise is withdrawn and the nights are free again | `ReservationStatus::Cancelled` |
| Book | Ask for a room for a stay and get an answer | `BookingService::reserve()` |
| Cancel | Withdraw a reservation by its id | `BookingService::cancel()` |
| Free rooms | Rooms with no Confirmed reservation that shares a night with the stay | `BookingService::findFreeRooms()` |
| Deposit | 30% of the stay's price, taken when the guest books | not in code yet |
| Paid | The deposit was taken | not in code yet |
| Declined | The deposit was refused | not in code yet |
| Confirmation message | The email or SMS that tells the guest the booking is confirmed | `NotificationSender::sendConfirmation()` |
| Sent | The message reached the provider | not stored yet; the senders only count messages |
| Failed | The message could not be sent | not stored yet; `BookingResult::$notificationFailed` only reports it |

## Rooms

Job: knows which rooms the hotel sells.

| Word | Meaning here |
|---|---|
| Room | One room the hotel sells, such as R7 |
| Room type | Standard or Deluxe |
| Nightly price | What one night costs; it depends on the room type |
| Out of service | The room is not offered to guests |

Rules this context owns:
- A room that is out of service is not offered to guests.
- The nightly price depends on the room type.

Needs from other contexts: nothing.

Tells other contexts: nothing.

## Reservations

Job: decides whether a guest gets a room for some nights, and keeps every reservation.

| Word | Meaning here |
|---|---|
| Guest | The person the reservation is for |
| Stay | Check-in to check-out, half-open: 12–14 November means the nights of the 12th and 13th |
| Reservation | Guest, room number, stay and status, with an id such as R101 |
| Confirmed | The room is promised to this guest for these nights |
| Cancelled | The promise is withdrawn and the nights are free again |
| Book | Ask for a room for a stay and get an answer |
| Cancel | Withdraw a reservation |
| Free rooms | Rooms with no Confirmed reservation that shares a night with the stay |

Rules this context owns:
- A room never has two Confirmed reservations that share a night.
- Check-out must be after check-in.
- Cancelling a reservation frees its nights for new bookings.

Needs from other contexts: the list of rooms (Rooms). From P17, the answer to a deposit request (Payments).

Tells other contexts: ReservationConfirmed (Notifications).

## Payments

Job: takes deposits and records whether they were paid.

| Word | Meaning here |
|---|---|
| Deposit | Money taken for a booking: 30% of the stay's price |
| Paid | The deposit was taken |
| Declined | The deposit was refused |

Rules this context owns:
- The deposit is 30% of the stay's price.
- Only a Paid deposit can be refunded.

Needs from other contexts: the nightly price (Rooms) to work out an amount. See the open question below.

Tells other contexts: nothing. It only answers the question it is asked.

## Notifications

Job: tells guests what happened, by email or SMS.

| Word | Meaning here |
|---|---|
| Confirmation message | The email or SMS about a confirmed booking |
| Sent | The message reached the provider |
| Failed | The message could not be sent |

Rules this context owns:
- A failed message is recorded as Failed and never changes the reservation.

Needs from other contexts: nothing. Everything it needs arrives inside the event.

Tells other contexts: nothing.

## Same word, different meaning

| Word | Rooms | Reservations | Payments | Notifications |
|---|---|---|---|---|
| Room | R8: Deluxe, with a nightly price, maybe out of service | Only the number R8 on a reservation | Not used | Text in a message: "Room R8" |
| Status | In service or out of service | Confirmed or Cancelled | Paid or Declined | Sent or Failed |
| Cancel | Take a room off sale | Withdraw a reservation | Refund a deposit | Not used |

If Notifications could change a reservation's status to Failed, Maya would lose room R7 only because her email did not go out. That breaks rule R6.

## Rule owners

The owner of a rule is the context that keeps the data the rule reads.

| Card | Rule | Owner | Why this owner |
|---|---|---|---|
| 1 | A room never has two Confirmed reservations that share a night. | Reservations | Only it keeps every reservation of a room, so only it can compare them. |
| 2 | Check-out must be after check-in. | Reservations | The stay is its word, and it refuses wrong dates before anything else. |
| 3 | Cancelling a reservation frees its nights for new bookings. | Reservations | It keeps the status, and only Confirmed reservations block a room. |
| 4 | A room that is out of service is not offered to guests. | Rooms | It knows which rooms are on sale. |
| 5 | The nightly price depends on the room type. | Rooms | It keeps each room's type and price. |
| 6 | The deposit is 30% of the stay's price. | Payments | It is a money rule; it uses the price that Rooms keeps. |
| 7 | Only a Paid deposit can be refunded. | Payments | It keeps the payment status. |
| 8 | A failed message is recorded as Failed and never changes the reservation. | Notifications | It keeps the message status. |

## Between contexts

### Reservations → Notifications: ReservationConfirmed (event)

Sent when: a reservation is saved as Confirmed.

Fields:
- reservationId: R101
- guestEmail: maya@example.com
- roomNumber: R7
- checkIn: 2026-11-12
- checkOut: 2026-11-14

Reservations does not wait for an answer. A failed message never changes R101 (rule R6).

Never crosses: the list of reservations. Notifications never reads it.

Today the code still passes the whole `Reservation` to the sender. A small message with only these five fields replaces it when the contexts become modules.

### Reservations → Rooms: which rooms exist? (question)

Sent when: a guest searches for free rooms or books a room.

What Reservations sends: only the question, with no fields.

The answer, for each room:
- roomNumber: R7
- roomType: Standard

Never crosses: reservations. Rooms never asks about them, so there is no arrow back.

### Reservations → Payments: take a deposit (question, from P17)

Sent when: a booking needs its deposit.

What Reservations sends:
- reservationId: R101
- amount: the deposit amount

The answer:
- result: Paid or Declined

Reservations decides what the answer means for the booking.

Never crosses: the reservation's status. Payments never changes it.

## Open question

Rule 6 says Payments owns the 30% deposit and uses the price from Rooms. The context map has no arrow from Payments to Rooms, and the deposit request sends the amount from Reservations. If Reservations works out the amount, the money rule has moved out of Payments. This must be decided before deposits are built: either add an arrow from Payments to Rooms, or send the stay's price and let Payments work out the 30%.
