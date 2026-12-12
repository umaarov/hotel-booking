# Quality scenarios

## Stakeholders

| Who | What they care about |
|---|---|
| Guest | Finds a free room fast and never loses a booking |
| Receptionist | Never promises the same room twice and can cancel at the desk |
| Hotel manager (knows the rules) | Correct rules today; deposits and SMS soon |
| Development team | Can change one area without breaking another |
| Email, SMS and payment providers | Outside systems that can be slow or down |

## S1 · Performance: fast search

| Part | S1 |
|---|---|
| Source | 200 guests |
| Stimulus | They search free rooms for 12–14 November |
| Environment | All within one minute |
| Artifact | Free-room search (`BookingService::findFreeRooms`) |
| Response | Each guest gets the correct free rooms |
| Measure | p95 response time ≤ 1 second (95 of every 100 searches answer within 1 second) |
| Checked in | P08 (cache), P23 (load test) |

## S2 · Data integrity: no double booking

| Part | S2 |
|---|---|
| Source | 100 pairs of guests |
| Stimulus | Both guests of a pair book the same room and nights at the same moment |
| Environment | Normal operation |
| Artifact | `BookingService::reserve` and the reservation store |
| Response | One guest of each pair gets the room and the other is refused |
| Measure | Exactly 1 Confirmed reservation per pair; 0 double bookings |
| Checked in | P09 |

## S3 · Availability: a failed message keeps the booking

| Part | S3 |
|---|---|
| Source | The email provider |
| Stimulus | It stops answering |
| Environment | For 10 minutes, during normal bookings |
| Artifact | `BookingService::reserve` and the notification sender |
| Response | Every valid booking is still Accepted and saved, and the failed message is reported |
| Measure | 0 lost bookings; 100% of failed messages counted |
| Checked in | P04 (rule R6 test), P10 |

## S4 · Security: reservations are private

| Part | S4 |
|---|---|
| Source | A guest |
| Stimulus | Tries 100 times to read another guest's reservation |
| Environment | Normal operation |
| Artifact | Looking up a reservation by its id |
| Response | The app does not show a reservation to someone who does not own it |
| Measure | 0 reservations shown to the wrong guest |
| Checked in | P21 |

## S5 · Modifiability: adding SMS

| Part | S5 |
|---|---|
| Source | The hotel manager |
| Stimulus | Asks for SMS confirmations |
| Environment | During development |
| Artifact | The notification code |
| Response | SMS is added without changing the booking rules |
| Measure | `BookingService` is not edited; at most 2 files change |
| Checked in | P04 (SMS sender) |

## S6 · Sustainability: less energy per search

| Part | S6 |
|---|---|
| Source | Guests searching |
| Stimulus | The same 1,000 searches run before and after a change |
| Environment | Same machine and same load |
| Artifact | Free-room search |
| Response | The same answers using less energy |
| Measure | At least 20% fewer watt-hours per 1,000 completed searches |
| Checked in | P08, P24 |

## S7 · Release independence: an email change does not restart bookings

| Part | S7 |
|---|---|
| Source | The hotel's marketing team |
| Stimulus | Changes the wording of the confirmation email |
| Environment | Every week, while guests are booking |
| Artifact | The Notifications module and the program that runs it |
| Response | The new email is live the same day, and the booking API keeps answering |
| Measure | 0 restarts of the booking API for an email change |
| Checked in | P13 (scored), P14 (built) |

## Where the app stands today

| Scenario | Today |
|---|---|
| S1 | Cached searches took 5.9 ms on average, 8.0 ms at the 95th percentile (`cache-experiment.md`). There is no web interface yet. |
| S2 | Met. PostgreSQL refuses two overlapping reservations (`interleaving.md`). |
| S3 | Met for email: the note waits in the outbox while the broker is down. A booking still fails when the card company is down. |
| S4 | Not met. There is no login, and anyone who knows an id can look it up. |
| S5 | Met. SMS needed a new class and its test, and `BookingService` was not edited. |
| S6 | Not measured. |
| S7 | Not met. The email code ships with the booking code. |
