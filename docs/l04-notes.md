# L04 notes

Reconstructed from the exit check of the L04 lecture. These are not the notes written in class.

1. **Peak load.** 3.33 searches a second, or 200 a minute. 1,440 visitors × 20 searches = 28,800 searches a day. Divided by 86,400 seconds that is 0.33 a second on average. Times the peak factor 10 it is 3.33.
2. **Why PostgreSQL before two instances.** Each instance of the app would keep its own list of reservations, so two instances could accept R7 for the same nights, even both as R101. One shared database lets every instance see every booking.
3. **Risk of caching the search.** The answer can be stale. After Maya books R7, a cached search may still show R7 as free for up to 30 seconds. The rule that keeps bookings correct: booking never reads the cache. It always checks PostgreSQL, and every booking makes the cached searches out of date.
