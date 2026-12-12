# L05 notes

Reconstructed from the exit check of the L05 lecture. These are not the notes written in class.

1. **Invariant.** No two confirmed reservations of one room share a night.
2. **Anomaly.** Write skew: two bookings read "free" and then insert two different rows. Repeatable Read allows it, because neither booking changes a row the other one read.
3. **Repair for P09.** An exclusion constraint in PostgreSQL, because no code path can skip it. One cost: the app has to recognise the refusal and turn it into `Unavailable`, and the rule is now tied to PostgreSQL.
