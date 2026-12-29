# Implementation: queue-messages-outbox (PHP)

Date: 2026-12-28. Steps 2–12 of section 4 of the plan.

## Files

New:
- `app/Models/QueueMessage.php`
- `app/Repositories/QueueMessage/QueueMessageRepository{,Interface}.php`
- `app/Services/QueueMessage/{BrokerQueue,PublishService,EnqueueService}.php`
- `app/Console/Commands/QueueMessages/{Publish,Requeue}.php`

Changed:
- `config/queue.php`: `connections.rabbitmq.options.channel_rpc_timeout`, section `messages`
- `app/Providers/{Repositories,App}ServiceProvider.php`: `bind` of the repository, `singleton` of `BrokerQueue` and `EnqueueService`
- `app/Jobs/MessageAddToIndex.php`: a deleted message is skipped
- `app/Console/Kernel.php`: two schedule entries
- `app/Repositories/Message/MessageRepository.php`, `app/Http/Controllers/Api/MessagesController.php`: `enqueue()` instead of `dispatch()` and `event()`
- `docker-compose.yml`: service `scheduler`
- `.claude/skills/{storage,architecture,testing}/SKILL.md`

The signatures are those of section 5 of the plan, plus `QueueMessageRepositoryInterface::countFailed(): int`.

## Deviations from the plan

1. `Schedule::withoutInterruptionPolling()` in `Kernel::schedule()`. `schedule:run` reads the pause signal from the cache (Redis) before it runs anything, so without Redis publishing would stop even without `withoutOverlapping()`. Side effect: `schedule:pause` and `schedule:interrupt` do not work.
2. `@throws ModelNotFoundException` on `MessagesController::send()`. Scramble does not see `findOrFail()` inside the closure, and the 404 disappeared from OpenAPI. With the tag `docs/openapi.json` does not change.
3. `countFailed()` in the repository: `queueMessages:requeue` prints how many messages are still failed.
4. The plan lists only `tearDown()` for `DialogTest`; its `testBothSidesGetTheSameChannelAfterTheFirstMessage` also uses `Event::fake([MessageSent::class])` and must be changed.

## Notes for the test author

- Four existing tests fail because `event()` is no longer called: `DialogTest::testBothSidesGetTheSameChannelAfterTheFirstMessage`, `MessageSendLockTest::testPartnerCopyCreatedByParallelSendIsReused`, `MessageSentTest::testEventCarriesTheSentMessageWhenNewerOneExists`, `MessageSentTest::testPayloadContract`. Replace with `Queue::fake([BroadcastEvent::class])` and `$job->event`.
- Rows of `queue_messages` left by the current tests stay in `social_test` until `tearDown()` deletes them. Tests that count rows should start from an empty table.
- `available_at` is a string (`Y-m-d H:i:s`), the model has no casts.
- Closed port: set `queue.default` to `rabbitmq` and replace `queue.connections.rabbitmq.hosts` before the first use of the connection.
- A second `claim()` of an interrupted message needs `travel()` of more than 5 minutes.
- An attempt at 12:00:59 is repeated at 12:02 (the nearest minute is 12:01, plus one).
- For `BrokerQueue` the stubs are `RabbitMQQueue` (`getChannel`, `getConnection`, `push`), `AbstractConnection` (`isConnected`) and `AMQPChannel`; `Queue::shouldReceive('connection')` returns the first one.

## Checked

With a temporary test (not in the repository) on `social_test`: sending and deleting, closed port and recovery, pauses 1/2/5/30 and `failed`, deduplication, late `markSuccess`, exhausted messages, requeue, pruning, rollback, unreadable body, `BrokerQueue` on stubs, use of the partial index, `schedule:run` without Redis.

Not checked: confirmations on a real RabbitMQ (section 8, step 6 of the plan).

## Fixes after the review (findings 1-4)

1. `AppServiceProvider::boot()`: `LostConnectionDetector::detectUsing()` treats `AMQPTimeoutException` as a lost connection, so the worker exits after an RPC timeout. Test: `BrokerQueueTest::testWorkerStopsAfterTimeout`. Also checked with the real `queue:work` against a local fake broker that completes the handshake and then stays silent: "Worker STOPPED Lost connection", the process ended after 14 seconds with exit code 1 (closing the hung connection timed out too).
2. `QueueMessagesTest::testMessageTakenByParallelProcessIsNotClaimed`: a second connection claims the message right before the UPDATE of the first one.
3. `markFailed()` returns `bool`, `PublishService::fail()` logs only if the row was changed. Test: `testFailureIsNotLoggedByTheProcessThatHasLostTheMessage`.
4. Tests: `testScheduleDoesNotDependOnTheCache`, `BrokerQueueTest::testReplyOfTheBrokerIsNotAwaitedForever`.

Each new test was checked by breaking the code it covers in a temporary copy inside the container (removed): each breakage was noticed.
