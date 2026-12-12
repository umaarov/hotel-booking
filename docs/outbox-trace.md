# The confirmation that was owed

## Step 1: the queue app, killed after the commit

12 December 2026, with a mail server that takes 10 s (`HOTEL_EMAIL_SECONDS=10`).

| What was killed, one second after a 201 | `/stats` before | `/stats` after the restart |
| --- | --- | --- |
| the web app | accepted 1, completed 0 | accepted 1, completed 1 |
| the worker, while sending | accepted 2, completed 1, queued 0 | accepted 2, completed 1, queued 0 |

- Killing the web app loses nothing here. PHP keeps the queue in Redis, outside the web process, and the worker is another process. The lesson's apps keep the queue in memory and lose it at this point.
- Killing the worker loses the email for good. It had taken the job off the queue, so the booking is Confirmed, nothing is queued, and nothing anywhere records that an email is owed.
- A second gap is in the code: the job is queued after the commit, so an app that dies between the two loses it as well.

## Step 2: the outbox

The booking now writes a note to the `outbox` table in the transaction that confirms it. A relay publishes notes to the broker and then marks them sent. The email service records each note id before it acknowledges it.

- With the broker stopped, Maya's booking still answered 201. Note 9001 waited in the outbox (`sent = f`) and the relay said once that the broker did not answer. When the broker came back, the note was published and marked, and one email was sent.
- With `HOTEL_CRASH_BEFORE_MARK=1` the relay died (exit 137) after publishing note 9002 and before marking it. After a restart it published 9002 again: the stream held 3 entries for 2 notes. The email service sent one email and said `Note 9002 again: already handled, no second email.`

Publish first, then mark: a crash can repeat a note, never lose it. The `emails` table is what makes the repeat harmless. An email service that dies after sending and before its commit would still send twice.
