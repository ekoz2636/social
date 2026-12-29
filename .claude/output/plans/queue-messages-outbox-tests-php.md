# Tests: queue-messages-outbox (PHP)

Date: 2026-12-28. Phase TESTS, section 7 of the plan.

## Files

New:
- `tests/Feature/QueueMessagesTest.php`: 40 cases, scenarios 1-12 of the plan
- `tests/Unit/Services/BrokerQueueTest.php`: 7 cases, the only test with mocks, only of `RabbitMQQueue`, `AbstractConnection` and `AMQPChannel`

Changed:
- `Feature/Api/MessageSentTest`, `Feature/Api/MessageSendLockTest`, `Feature/Api/DialogTest`: `Queue::fake([BroadcastEvent::class])` and `$job->event` instead of `Event::fake`; `MessageSentTest` also checks the queue `default`
- the same three, `Feature/Api/MessageDeleteTest`, `Feature/MessagesTest`: `tearDown()` deletes `queue_messages`

## How it is tested

- `testEventCarriesTheSentMessageWhenNewerOneExists`: the newer message is created from a `QueryExecuted` listener after the second insert into `messages`. Checked by breaking the controller (newest message of the partner dialog): the test failed with `Newer` instead of `Sent`. The controller is restored, its sha256 is the same.
- Broker down: the `rabbitmq` connection with 127.0.0.1:1. The working RabbitMQ is not used.
- Errors of a job: a `JobProcessing` listener that throws. It also gives the driver exceptions that decide whether the loop goes on, without mocks.
- `BrokerQueueTest` returns the stub through `Queue::addConnector()`, so the `Queue` facade is not mocked.
- Beyond the plan: rollback of a sending when its third queue message cannot be written, cleaning of the error text, a message whose model is gone.

## Result

- `make check`: exit code 0; 210 tests, 839 assertions; style, phpcs, PHPStan and OpenAPI without remarks.
- `make test` twice more: both green. After each run `queue_messages`, `users`, `dialogs` and `messages` in `social_test` are empty.
- Defects in `app/`: none found.

## Not covered

- Confirmations, nack and return on a real RabbitMQ: section 8, step 6 of the plan (manual).
- A race of two processes for one message: only two `claim()` calls in a row in one process.
- The race in `queueMessages:requeue` between the check and the update (section 3.9 of the plan).
- A database error after the commit (500 for the client, section 3.3 of the plan).
- `schedule:run` without Redis: the tests use the `array` cache; only the schedule entries are checked.
- Except for the event test above, the tests were not checked by breaking the code: writing in `app/` was out of scope.
