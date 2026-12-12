# Capacity estimate: hotel booking app

These numbers come from assumptions, not from measurements. The real app is measured later.

## Assumptions

| Assumption | Value | Reason |
|---|---|---|
| Visitors per day | 1,440 | About one visitor a minute on the booking page |
| Searches per visitor | 20 | Guests try several dates |
| Bookings per day | 20 | 40 rooms, and most stays are two nights |
| Peak factor | 10 | Friday evenings and holiday sales are ten times busier than the average |
| Queries per search | 40 | `findFreeRooms` asks the database once for each of the 40 rooms |
| Size of one reservation row | 600 bytes | The row and its index |
| Size of one search answer | 2 KB | JSON with the free rooms |
| Photos per visit | 2 MB | Ten room photos of 200 KB each |

The demo database has only two rooms, R7 and R8. The estimate is for a hotel with 40 rooms.

## Results

| Number | Calculation | Result |
|---|---|---|
| Searches, average | 1,440 × 20 = 28,800 a day; 28,800 ÷ 86,400 seconds | 0.33 a second |
| Searches, peak | 0.33 × 10 | 3.33 a second, or 200 a minute (scenario S1) |
| Database queries, peak | 3.33 × 40 rooms | 133 a second |
| Storage | 20 bookings × 365 days × 600 bytes | 4.38 MB a year |
| Bandwidth, peak | 3.33 × 2 KB for search answers; 0.17 visitors a second × 2 MB for photos | 6.67 KB/s for searches, 333 KB/s for photos |

Almost all of the 133 queries a second come from searches. Booking and cancelling are rare: about 20 bookings a day.

## To measure later

- The 95th percentile of 1,000 searches for 12–14 November. The target is 1 second or less (scenario S1).
- The number of database queries one search makes.
