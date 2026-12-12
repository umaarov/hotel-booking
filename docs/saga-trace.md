# The booking as a saga

Run on 12 December 2026 against empty databases.

## Hold, charge, confirm

| Booking | Answer | `saga_runs` | Card company |
| --- | --- | --- | --- |
| R101, Maya, R7 | 201 | done, Booked | `c-R101` charge 240.00 |
| R102, Nora, R7 | 201 | done, Booked | `c-R102` charge 240.00 |
| R103, Ali, R7 | 402, Ali has 100 | compensated, DepositDeclined | `c-R103` declined 0.00 |

Ali's reservation was Cancelled in the same transaction as the decision.

## The app dies after the charge

`HOTEL_CRASH_AFTER_CHARGE=1`, Nora books R8 for 20-22 November.

- No answer (curl: exit 52), the app exited with code 137. The run stayed `room_reserved`, R104 `Pending`, and `c-R104` had taken 240.00.
- With the app down, R104 still held the room: an overlapping reservation typed into psql was refused by `reservations_no_overlap`.
- Then R8 was taken out of service and Nora's card closed. At the next start: `Recovery: R104 was room_reserved, now stuck.` The charge was asked again under `c-R104` and answered from the card company's record, so there is still one charge. R104 was Cancelled, and the refund was refused.

The same crash with an open card (Maya, R105) ended differently: `Recovery: R105 was room_reserved, now compensated.`, with `c-R105` charged, `r-R105` refunded and the balance back to 260.00.

## The in-tray

```sql
SELECT reservation_id, state, outcome, note FROM saga_runs
WHERE state NOT IN ('done', 'compensated') ORDER BY reservation_id;
```

| reservation_id | state | outcome | note |
| --- | --- | --- | --- |
| R104 | stuck | RoomWithdrawn | refund r-R104 refused: the card is closed |

Nora is owed 240.00, and a person has to pay it some other way.
