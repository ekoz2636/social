# audit-and-comments: diagnosis and plan

Branch `audit-and-comments` from `master` (9a067ce), main working tree. Two independent parts, two commits.

## Goal and scope

1. Clear the 5 advisories that make `.github/workflows/audit.yml` red (`composer audit --locked`).
2. Redo the intent of `30cd07d` on current master: shorter comments on queue messages, no behaviour change.

Not included: other package updates, `composer.json`, code outside comments, a merge or cherry-pick of `30cd07d`, other comments of the project.

## Part 1. Packages

### Cause

`composer.lock` pins versions that are inside the affected ranges of advisories published on 26-28 December 2026. Fixed releases exist for all four packages.

| Package | Lock now | After | Affected | Required by | Advisory |
|---|---|---|---|---|---|
| egulias/email-validator | 4.0.5 | 4.0.7 | <=4.0.5 | laravel/framework `^4.0`, symfony/mailer | GHSA-gqww-hx7q-rvqm, GHSA-8fc8-4g95-gg3h (high) |
| league/commonmark | 2.11.4 | 2.12.2 | <2.12.0 | laravel/framework `^2.8.1` | GHSA-5gh6-chcf-gvwv (medium) |
| nette/utils | v4.1.6 | v4.1.7 | >=4.1.0,<4.1.7 | nette/schema `^4.0` | GHSA-hccp-p4jh-xqp3 (low) |
| predis/predis | v3.8.2 | v3.9.0 | <=3.8.2 | the project, `^3.0` | GHSA-76pm-m236-89rf (medium) |

`composer update --dry-run` with these four names: 0 installs, 4 updates, 0 removals, nothing else moves. `composer.json` needs no edit: `^3.0` already allows 3.9.0. `-W` is not needed.

The advisory page of predis lists no patched version, but its range ends at 3.8.2 and the 3.9.0 changelog names the advisory as fixed. The email-validator page says in its text that no release carries the fix, while its metadata and the 4.0.7 release notes name 4.0.7. Both ranges used by `composer audit` exclude the new versions.

### Impact on the project

| Package | Where it is used | Changes that matter |
|---|---|---|
| predis | `config/database.php` (`'client' => 'predis'`): cache, sessions, login throttling. No `persistent`, `prefix`, cluster or sentinel | None found. The release lists no breaking changes. ACL users now need `ECHO` for reuse of persistent sockets; `config/database.php` has no `username` and no persistent connections. The vulnerability itself needs `persistent`, so the project was not exposed |
| email-validator | the `email` rule in `RegisterRequest` and `SettingsSaveRequest` (`RFCValidation`) | 4.0.7 rejects a bare CRLF and domain labels over 63 characters after the first one; 4.0.6 changes the parsing of folding whitespace. Ordinary addresses are not affected. Laravel already refuses CR and LF, and caps the length at 254, before the package is called |
| commonmark | only inside Laravel (`Str::markdown`, mail); `app/` renders no Markdown | Output changes of 2.12 do not reach the project |
| nette/utils | through nette/schema, used by league/config of commonmark | No use in `app/` |

### Steps

1. `docker-compose exec -T -e XDEBUG_MODE=off app composer update egulias/email-validator league/commonmark nette/utils predis/predis`
2. `git diff --stat`: only `composer.lock`; in it only the four packages.
3. `docker-compose restart queue reverb`: they keep the old classes in memory and share `vendor/` with `app`. `scheduler` starts a new process for every run.

The "dubious ownership" message of git inside the container is noise and does not affect the result; do not change the git config for it.

### Proof

- `docker-compose exec -T -e XDEBUG_MODE=off app composer audit --locked --abandoned=report` exits 0 (the command of the workflow).
- `composer validate --strict` (CI runs it), `make check`.
- Redis: the tests use the `array` driver for cache and sessions, so **no test runs predis**. Smoke check on the running environment after the update:
  - a round trip of a unique key with a TTL of 10 seconds: `docker-compose exec -T -e XDEBUG_MODE=off app php artisan tinker --execute='$k = "audit-smoke-" . uniqid(); Cache::store("redis")->put($k, "ok", 10); echo Cache::store("redis")->pull($k);'` prints `ok`;
  - `GET /api/csrf-cookie` through nginx answers without a 5xx: it starts a session in Redis.
  The first one writes and removes one temporary key in the working Redis; nothing else is touched.
- `docker-compose logs --tail=20 queue reverb` after the restart shows no errors.

**No new test.** Email validation is covered by `RegisterTest` (valid, `wrong_email`, array), `ProfileEditTest` and `ProfileValidationTest`. A test of the CRLF or of predis itself would test the package. The regression check for advisories is the Audit workflow.

## Part 2. Comments

### Cause

`30cd07d` was made on `91b6713` and never merged. Then `be2ff02` rewrote seven of the same comments into one line and changed some code next to them, and `c3134ec` moved `BrokerQueueTest` to `tests/Unit/Services/QueueMessage/` and removed or replaced several tests.

A merge would also bring back deleted code (`ShouldBeUnique` in `MessageAddToIndex`, `$isWaiting` in `requeueFailed()`, `testFailedJobDoesNotReachTheClient`, `testMessageIsClaimedOnce`, `outboxErrors()`), so do not cherry-pick; edit by the table.

### Decision rule

- The comment is unchanged since `30cd07d~1`: apply the hunk as it is, also in the moved test file.
- `be2ff02` rewrote it: keep the text of master. It is already one line and says more than the shorter version.
- The code or test is gone: obsolete.

### Applies

"delete" removes the comment with its docblock if nothing else is left in it.

| File | Current comment | New |
|---|---|---|
| `app/Console/Kernel.php` | the pause signal is read from the cache: without Redis no command would be run at all | `// otherwise nothing runs without Redis` |
| same | no withoutOverlapping(): a message is taken by one process only, and the lock would depend on Redis | `// no withoutOverlapping(): its lock needs Redis` |
| `app/Http/Controllers/Api/MessagesController.php` | what event() does, but the message is saved together with the data | delete |
| `app/Models/QueueMessage.php` | A message for the queue, written in the same transaction as the data it is about. | delete the line and the empty one after it |
| same | `$body` base64 of the serialized job: it contains NUL bytes, which PostgreSQL does not store in a text | `$body base64: a serialized job contains NUL bytes` |
| same | `$attempts` attempts that have been started | `$attempts` without a description |
| same | `$available_at` when the message may be taken; for IN_PROGRESS, when the attempt is considered interrupted | `$available_at for IN_PROGRESS, the end of the lease` |
| same | `$last_error` kept after a success | `$last_error` without a description |
| same | Exactly the statuses of the partial unique index: with any other set the index is not used. | `/** Must match the partial unique index. */` |
| `app/Providers/AppServiceProvider.php` | remembers the channel that is already in the confirm mode | delete |
| same | collects the messages of one transaction | delete |
| `app/Repositories/QueueMessage/QueueMessageRepository.php` | the conflict columns are not passed: PostgreSQL does not match them with a partial index | `// no conflict columns: a partial index would not match them` |
| same | The message may have been taken again after the lease expired: a late process must not overwrite the newer attempt. | `A late process must not overwrite a newer attempt.` |
| same | The time of the application, not of the database: tests replace it. | delete |
| `app/Repositories/QueueMessage/QueueMessageRepositoryInterface.php` | `add()`: null if the same message is already waiting in the queue | `@return int\|null null for a duplicate` |
| same | `getExhausted()`: Messages that have no attempts left but have not been finished: the last attempt was interrupted. | delete the line and the empty one, keep `@return` |
| same | `claim()`: Starts an attempt. | delete the line and the empty one |
| same | `claim()`: null if the message is not due, for example another process has taken it | `@return QueueMessage\|null null if another process has it` |
| same | `markFailed()`: false if another process has already finished the message or taken it again | `@return bool false if another process has it` |
| same | `requeueFailed()`: number of the messages that will be published again | delete the docblock |
| `app/Services/QueueMessage/BrokerQueue.php` | Pushes jobs to the queue and makes sure that RabbitMQ has accepted them. Must be a singleton. | `Must be a singleton.` |
| same | An exception means that the message has not been accepted. | delete |
| same | the connection is not kept: Queue::fake() replaces it in tests | delete |
| same | the driver returns a closed channel as it is; a live one must not be replaced, a worker acknowledges its job there | `// a live channel must stay: the worker acknowledges its job there` |
| same | without the handlers both cases look like a success | `// without them a rejection looks like a success` |
| `app/Services/QueueMessage/EnqueueService.php` | Replaces dispatch() and event(). Must be a singleton: it collects the messages of one transaction. | `Must be a singleton: collects the messages of one transaction.` |
| same | Writes the job in the current transaction … the first one may have already read the old data. (4 lines) | `Drops duplicates of unfinished jobs, so it does not suit jobs like "recalculate X".` |
| `app/Services/QueueMessage/PublishService.php` | nobody has tried to send the rest, so they do not lose an attempt | delete |
| same | Finishes messages whose last attempt was interrupted: nothing else would take them. | delete |
| same | the class of the job may have been renamed or deleted since the message was written | delete |
| same | another process has the message now, its result is the one to report | delete (conflicts only because the call below it changed) |
| same | without the body: it contains the text of private messages | `// no body: it contains private messages` |
| same | PostgreSQL rejects NUL and broken UTF-8, and then the error would reach the client. | `/** PostgreSQL rejects NUL and broken UTF-8. */` |
| same | A closed channel is the only error of the protocol that is caused by the message itself. | `/** A channel error is caused by the message itself. */` |
| `config/queue.php` | the banner "Queue Messages" | delete with the empty line after it |
| same | `pauses`: minutes after the first, second and following attempts; the last pause is repeated … | `// minutes after each attempt` |
| same | `lease`: minutes after which an interrupted attempt is repeated | `// minutes until an interrupted attempt is repeated` |
| same | `confirm_timeout`: seconds to wait until the broker confirms a message | `// seconds` |
| same | `batch`: messages per run of the command | delete |
| same | `keep_days`: finished messages are deleted after this number of days | delete |
| `docker-compose.yml` | publishes the messages RabbitMQ has not accepted at once … (2 lines, `scheduler`) | `# retries queue_messages; no restart needed after code changes` |
| `tests/Feature/Api/MessageSentTest.php` | a newer message appears in the partner dialog after both copies are written … (2 lines) | `// a newer message appears before the event is built` |
| same | the insert of the newer message is the third one, so it does not create another | delete |
| `tests/Feature/QueueMessagesTest.php` | class: The queue is "sync": a successful publication means that the job has been executed. | delete |
| same | the tests count all rows, and an interrupted run may have left some | `// an interrupted run may have left rows` |
| same | the id of the rolled back message does not get in the way of the next one | delete |
| same | The data and the queue messages are saved together or not at all. | delete |
| same | only the message that has discovered the failure loses an attempt | delete |
| same | so does each run of the command | delete |
| same | the broker is back | delete |
| same | `testErrorTextIsCleaned`: PostgreSQL rejects such a text, and the error would reach the client. | delete (conflicts only because the test above is gone) |
| same | the last second when it is too early, the run that takes the message, the next attempt | delete |
| same | a failed message is never taken again | delete |
| same | the transaction must stay usable: in PostgreSQL a violated index would abort it | `// a violated index would abort the transaction` |
| same | nothing is finished between the requests, so the index would drop a duplicate | delete |
| same | Two processes cannot be raced here, so a second connection plays the parallel one … (2 lines) | `/** The second connection plays a parallel process. */` |
| same | the same database as the default connection, so the guard of TestCase covers it too | delete |
| same | a claim that locks the row first must fail here, not hang | `// fail instead of hanging on a lock` |
| same | The last attempt outlived its lease, and the command of another process has already finished the message. | delete; the test is now `testFinishedMessageIsNotOverwrittenByTheLateProcess`, the name says it |
| same | `testScheduleDoesNotDependOnTheCache`: The pause signal is read from the cache before anything is run … | delete |
| same | the property is static, another test may have changed it | `// static: another test may have changed it` |
| same | the job is written before the message is deleted and is executed after it | delete |
| same | `goodJob()`: Deletes from the index an id that is not there … | delete |
| same | `breakBroker()`: Nothing listens on the port: a real refusal, and the working RabbitMQ is not touched. | `/** A closed port, not the working RabbitMQ. */` |
| same | `failJobs()`: Selected by the name: "sync" does not tell the job its queue. | delete the line and the empty one |
| same | `failJobs()`: `@param class-string $name` class of the job or of the broadcast event | the same without the description |
| same | `createRow()`: A row as if it had been left by earlier attempts; by default it is already due. | delete |
| same | `rows()`: queue, status and attempts in the order of sending | `queue, status, attempts` |
| `tests/Unit/Services/QueueMessage/BrokerQueueTest.php` (moved) | The only test with mocks: there is no RabbitMQ in CI … (2 lines) | `The only test with mocks: CI has no RabbitMQ.` |
| same | `$calls`: calls to the driver in the order they were made | `/** @var list<string> */` |
| same | the refusal belongs to that message only | delete |
| same | A late reply would be taken for the reply to the next request … | delete |
| same | stopWhenEmpty only keeps the test from running forever if the timeout is ignored | `// stopWhenEmpty: a failure must not run forever` |
| same | Without the timeout a hung broker would block the request … | delete |
| same | `$nacks` whether the broker refuses the first, second and following messages | `$nacks   for each message` |
| same | `$returns` the same for messages that no queue has received | `$returns for each message` |
| same | `$newChannel` what the driver opens instead of the first channel; null if it must not be asked to | `$newChannel null if it must not be opened` |

### Already covered: keep the text of master

| File | Comment of master that stays |
|---|---|
| `app/Providers/AppServiceProvider.php`, `boot()` | after a timeout the replies get mixed up, so the worker must exit; docker starts it again |
| `QueueMessageRepository.php`, `claim()` | a conditional UPDATE, not a row lock: a parallel process rechecks the condition and finds nothing |
| `QueueMessageRepository.php`, `requeueFailed()` | the unique index allows only one unfinished message with the same body (`30cd07d` deleted it, but `be2ff02` kept it on the new `whereNotExists`, which it explains) |
| `BrokerQueue.php`, `$confirmedChannel` | Turned on once per channel: a second time the client counts messages from one again, the broker does not. |
| `EnqueueService.php`, `afterCommit` | registered every time: ids left by a rollback do not mean there is a callback; the first one publishes everything |
| `PublishService.php`, `publish()` | the data is already committed: a broker failure must not reach the client or stop the other messages |
| `PublishService.php`, `registerFailure()` | rounded: the command starts a little late and would miss a pause counted from the exact time |
| `config/queue.php`, `channel_rpc_timeout` | seconds; without it a hung broker blocks the process; must not exceed the read timeout (3 by default) |
| `MessagesController.php`, `send()` | `@throws ModelNotFoundException for OpenAPI: Scramble does not see what the transaction closure throws` (`be2ff02` used the same wording in `delete()`; "needed by OpenAPI" would lose the reason) |

### Obsolete

| Hunk of `30cd07d` | Why |
|---|---|
| `MessageAddToIndex::handle()`, "a retry may come after the deletion" | the `trashed()` check is gone, the job passes an id |
| `QueueMessagesTest`, "the context has no body" | the assertion is gone, `testLogOfTheFailureHasNoTextOfTheMessage` checks it now |
| `QueueMessagesTest::outboxErrors()` | the helper is gone |

### Proof

The table was applied to copies of the files outside the repository: the PHP tokens without comments and whitespace are the same as in master for all PHP files, and `docker-compose.yml` without comment lines is the same.

1. After the edit, for every changed PHP file (git runs on the host, PHP in the container):

```bash
P='$o=""; foreach (token_get_all(stream_get_contents(STDIN)) as $t) { if (is_array($t)) { if (in_array($t[0], [T_COMMENT, T_DOC_COMMENT, T_WHITESPACE], true)) continue; $o .= token_name($t[0])." ".$t[1]."\n"; } else $o .= $t."\n"; } echo strlen($o), " ", sha1($o), "\n";'
run() { docker-compose exec -T -e XDEBUG_MODE=off app php -r "$P"; }
for f in $(git diff --name-only master -- '*.php'); do
  a=$(git show "master:$f" | run); b=$(run < "$f")
  [ -n "$a" ] && [ "$a" = "$b" ] && echo "same $f" || echo "DIFF $f"
done
```

The number of `same` lines must equal the number of changed PHP files.

2. `docker-compose.yml`: `diff <(git show master:docker-compose.yml | grep -vE '^\s*#') <(grep -vE '^\s*#' docker-compose.yml)` is empty. Do not use `docker-compose config`, it prints secrets.
3. `make check`. The tokens do not cover docblocks, but PHPStan and Scramble read them: `phpstan` and `openapi-check` must stay green and `docs/openapi.json` unchanged.

**No new test**: there is no behaviour to test. The TESTS phase is the commands above.

## Acceptance criteria

- `composer audit --locked --abandoned=report` exits 0; `composer.lock` differs only in the four packages; `composer.json` is unchanged.
- The Redis smoke check passes, `queue` and `reverb` run after the restart.
- All files of part 2 are `same`; `make check` is green.
- The "Already covered" comments are still in place.

## Risks

- `30cd07d` deletes some comments with a non-obvious reason that master did not rewrite: `Queue::fake()` in `BrokerQueue::push()`, "nobody has tried to send the rest" in `PublishService::publish()`, "the same connection" and "the third insert" in `MessageSentTest`. The plan follows the commit, because that was its intent.

## Open questions

None. The user confirmed the plan and chose to delete the four comments from "Risks", as in `30cd07d`.
