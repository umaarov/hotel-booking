# Scorecard: what to take out of the hotel app

Plan for next month, an assumption and not a measurement: 4 email changes, 1 change to a booking rule.

`+` helps the scenario, `0` changes nothing, `−` makes it worse. Each column is compared with the app as it is today.

| Scenario | Stay one app | Take Payments out | Take Notifications out |
| --- | --- | --- | --- |
| S1 · Performance | 0 Nothing changes. | 0 Search touches neither payments nor emails. | 0 Search does not send email. |
| S2 · Data integrity | 0 The constraint stays where it is. | 0 The constraint stays in the hotel database. | 0 The constraint and the outbox stay with the booking. |
| S3 · Availability | 0 A stopped broker already leaves bookings working. | − A booking waits on one more program. | 0 The email already runs in its own process, and a booking never waits for it. |
| S4 · Security | 0 Nothing new to protect. | − One more program on the network, and it handles money. | − One more database holding guest email addresses. |
| S5 · Modifiability | 0 SMS is a new class, released with everything. | 0 SMS does not touch payments. | + SMS is added and released inside the notification service. |
| S6 · Sustainability | 0 Nothing new runs. | − One more program for one call per booking. | − One more database runs all day. |
| S7 · Release | − Every email change releases the booking app. | − The same: payments is not what changes weekly. | + An email change releases only the notification service. |

| Cost (counted from the plan) | Stay one app | Take Payments out | Take Notifications out |
| --- | --- | --- | --- |
| Releases of the booking app a month | 5 | 5 | 1 |
| Separate programs to release, update and watch | 1 | 2 | 2 |
| Hotel databases to run and back up | 1 | 1 or 2 | 2 |
| Programs a booking waits on | 2: hotel database, card company | 3: and the payments service | 2: unchanged |
| New contracts between the hotel's own programs | 0 | 1: charge and refund | 1: the note |

**Winner: take Notifications out.** It wins on S7 and S5 and takes the booking app from 5 releases a month to 1. It pays on S4 and S6. Taking Payments out gains nothing.

The result depends on the plan. With one email change a month, the gain on S7 almost disappears and staying one app wins.
