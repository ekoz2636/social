# Decision: Queue messages through a table
**Date:** 2026-12-28
**Status:** active
**Pipeline:** new-code/queue-messages-outbox

## Context
Jobs and `MessageSent` were published after the commit. If RabbitMQ was down, the data was saved, the client got a 500, and indexing and realtime delivery were lost with nothing to retry them.

## Decision
- `EnqueueService::enqueue()` writes the message to `queue_messages` in the transaction of the data. The first attempt is made right after the commit, the `queueMessages:publish` command retries every minute. The user chose this over publishing by cron only, which delays the chat by up to a minute.
- 5 attempts, pauses of 1, 2, 5 and 30 minutes. Success means that the broker has confirmed the message, not that the job is done.
- If the broker is down, only the message that met the failure spends an attempt (the user's choice), so not everything becomes `failed` after 38 minutes.
- Deduplication: a partial unique index on the queue and the hash of the serialized job, for unfinished statuses.
- Finished rows are kept for 30 days. `queueMessages:requeue` returns `failed` rows by hand.
- `AMQPTimeoutException` counts as a lost connection: after it the channel of the worker mixes up replies, so the worker exits and docker starts it again.

## Alternatives
- Cron only: up to 60 seconds of delay in the chat and search.
- `MessageSent` without the table: instant, but no retries.
- Tracking whether the job is done: the worker already retries jobs and has `failed_jobs`.

## Consequences
- Without the `scheduler` service there are no retries.
- Delivery is at least once: consumers must tolerate duplicates.
- Do not use `enqueue()` for jobs like "recalculate X": the second one is dropped while the first is unfinished.
- Renaming a job class or its properties breaks waiting rows, and `failed` ones for up to 30 days.
- `queue_messages` keeps the text of private messages for up to 30 days, even after the message is deleted.
- `schedule:pause` and `schedule:interrupt` do not work: the schedule does not read Redis.
