# Review: fix-suspected-defects (branch `fixes`)

Date: 2026-12-28. Branch `fixes`, HEAD `6f72f07`, 19 commits on top of master (`87a4eed`). The code was read from `.worktrees/fixes`. Code, tests and git were not changed.

## Summary

There are no blocking findings. All 11 defects are closed, including in variants outside the tests, which I worked through by reading. I found no new holes in the owner check and no false tests. Two WARN and several INFO.

What I did not verify: that each new test fails on master. That requires a checkout, which is forbidden; the assessment of the tests below is based on reading.

## Findings

| # | Area | Severity | File:line | Problem | CWE | Recommendation |
|---|-------------|----------|-------------|----------|-----|--------------|
| 1 | Security | WARN | `app/Services/Message/DeleteService.php:50-59` | After the change the owner is checked only on the messages (`messages.owner_id`). `dialogs.owner_id` is no longer compared, although the dialog is modified further down (`updateUpdatedAt($dialogId)`). On consistent data this is equivalent: a message's `owner_id` always equals the owner of its dialog. On inconsistent data (factories, manual edits) a user will shift the `updated_at` of someone else's dialog. Master did have the dialog check. | CWE-639 | Add the condition `owner_id = $user->id` to `Dialog::query()->findOrFail($dialogId, ['id'])`, or select `owner_id` and compare (403). One line, adds no queries. |
| 2 | Architecture | WARN | `app/Events/MessageSent.php:31`, `app/Http/Kernel.php:36,47` | A broadcasting event class was changed. I found no confirmation of `docker-compose restart queue reverb`: there is no developer report, and the state file has only phase statuses. While the branch is in a worktree, the containers hold the master code anyway. | — | After merging into the main working tree, run `docker-compose restart queue reverb`. The format of the serialized event is compatible in both directions (the properties are the same), nothing in the queue will be lost. |
| 3 | Business logic | INFO | `app/Http/Kernel.php:47` | A race inherent in `AuthenticateSession`: if another request in the same session runs in parallel with the password change, having started before it and finished after it, it will write the old hash to the session. The next request will get 401 on the very device that changed the password. The window is narrow, the consequence is logging in again. | — | Accept as is. If it shows up — session locking on the `change-password` route. |
| 4 | Business logic | INFO | `app/Services/Message/SendService.php:62-63` | The lock is taken with `withTrashed()`, and after it there is no recheck that the sender's dialog is not deleted. If the dialog was deleted between the read without a lock and the lock, the message will go to a deleted dialog. The window existed on master too. | — | Do not fix in this branch. |
| 5 | Tests | INFO | `tests/Feature/Api/MessageSendLockTest.php:97-101` | The check of the SQL text (`where "id" in (?, ?)`, `order by "id" asc for update`) is tied to the implementation and to the builder's grammar. The test does have the behavioral part (both rows are locked before the first message insert); the lock order cannot be checked any other way. | — | Keep. If the locking method changes, the test will have to be rewritten. |
| 6 | Tests | INFO | `tests/Feature/Api/MessageSentTest.php`, `MessageSendLockTest.php` | Sending through the API with `QUEUE_CONNECTION=sync` adds documents to `messages_test`; `tearDown()` deletes the rows, the documents remain. `DialogTest` on master behaves the same way. It does not interfere with other tests: the search filters by `dialog_id` and re-reads the rows from the DB. | — | Optionally, delete the documents in `tearDown()`, as in `MessageDeleteTest`. |
| 7 | Contract | INFO | — | The changes visible to the frontend are listed below. All match the approved plan. | — | `make api-sync` in the frontend after the merge. |

## Checking the fixes by item

### Message deletion (item 3)

- `DeleteService` selects `id, dialog_id, owner_id` of active messages only and from then on works only with them. Nonexistent and deleted ids do not reach `massDelete()` or the job.
- The `UPDATE` rechecks `dialog_id`, `owner_id` and `deleted_at IS NULL`. The window between `SELECT` and `UPDATE` is closed: the list contains only ids that existed at the time of the check. Someone else's row that appears later cannot get into it.
- The index job receives the checked ids, not the original list. Scenario 3b (a range of future ids) is closed.
- If your own message was deleted in parallel, the `UPDATE` will skip it, and repeated deletion from the index is idempotent.
- Response codes: 404, 400, 403, and 404 for your own deleted dialog are preserved. Someone else's message in someone else's deleted dialog now gives 403 without the dialog id.
- There is no other call to `massDelete()` in `app/`.

### Locks in `SendService` (items 7, 8)

- Both rows are locked with a single `SELECT … WHERE id IN (…) ORDER BY id FOR UPDATE`. Opposing sends take the locks in the same order.
- First send: the second parallel request waits for its own dialog's row, after the first one commits it gets the updated version of that row (READ COMMITTED) with `partner_dialog_id` filled in, and does not create a mirror dialog. The additional lock on the new row does not violate the order.
- Other paths that touch `dialogs`:
  - message deletion — locks `messages` rows, then one `dialogs` row;
  - dialog deletion and restoration — one `dialogs` row;
  - profile deletion — a `users` row, does not conflict with the `FOR KEY SHARE` from inserts.
  None of them holds what a send waits for, so there is no wait cycle.
- A deleted mirror copy is locked (`withTrashed()`), sending to it works as on master.
- An unlinked pair of dialogs (both copies exist, no link) still gives 500 on `UNIQUE`. The plan states this as out of scope.

### `MessageSent` (item 2)

- The event receives the receiver's copy created in this same transaction. The "last message of the dialog" query is gone.
- The race has not come back by another route. The event property is a `JsonResource`, not a model, so `SerializesModels` does not replace it with an identifier and the worker does not re-read the model. Verified by running: the serialized `BroadcastEvent` has no `ModelIdentifier`.
- The payload after serialization and restoration: `{"receiverMessage":{"id","dialogId","ownerId","text","createdAt":"2026-12-28T10:00:00.000000Z"},"socket":null}` — the same keys and date format as on master. The event name and channel have not changed.

### Sessions and broadcasting (items 5, 9, 11)

- Password change in the current session: the controller changes the same `User` object that `$request->user()` returns, so the middleware puts the new hash into the session after the response.
- Login: a guest passes through the middleware without a hash being written, the hash appears on the next request.
- Login as another user without logging out: the new user's hash is written after the response.
- Logout: the session is destroyed, no hash remains.
- "Remember me" is not used at login, the recaller-cookie branch is not involved.
- The `api` and `web` groups use one guard, hence one key `password_hash_web`. `/broadcasting/auth` terminates another session the same way the API does.
- `route:list`: `/broadcasting/auth` has `web`, `auth`, `deleted`. A guest gets 401 JSON (`Handler::shouldReturnJson()` is always `true`, there is no redirect to a nonexistent `login`), a deleted profile gets 403 `account_deleted`.
- `DialogChannel`: the parameters arrive as strings from the channel name, the pattern `/^[0-9]{1,18}$/D` rejects letters, a sign, an exponent, a space and values beyond bigint.

### The rest (items 1, 4, 6, 10)

- `TrimStrings`: `new_password` and `new_password_confirmation` are not trimmed. A password consisting only of spaces is still rejected by `required`.
- `DialogIdRequest`: `required|integer`, 422 for a missing value, `"12abc"`, a fraction, an array. Someone else's and a nonexistent id — 403, as before.
- `new_password_confirmation` — `required` + `same`.
- No `@depends` left in `tests/`.

## Security

No operations on someone else's `Dialog` and `Message` have been opened up. The owner check in `dialogs/delete|restore` has not changed; in `messages/delete` it became stricter; `SendService` checks the owner before locking. The only weakening is finding 1.

## Tests

- The regression tests check behavior:
  - `MessageSentTest` inserts a newer message on `TransactionCommitted`;
  - `ChangePasswordTest` resets the guard between "browsers" and checks both route groups;
  - `MessageDeleteTest` checks both the DB and the index;
  - `BroadcastingAuthTest` enables the `reverb` driver and verifies the signature.
- `tearDown()` in all new classes deletes rows through `forceDelete()` with `withTrashed()`. The second connection is closed through `DB::purge()`.
- The three existing tests with `flushSession()` are not weakened: the assertions are the same. The reset is needed because the test switches the user within one session, which does not happen in the application without a login.
- There is no order dependency: forward, reverse and random order are green.

## Contract

`docs/openapi.json` matches the result of `scramble:export` for the branch code. The diff contains only the `DialogIdRequest` schema, the 422 response of `dialogs/delete|restore` and the required `new_password_confirmation`.

Visible to the frontend:

- `dialogs/delete|restore`: 422 instead of 403 for an invalid `id`.
- `change-password`: without `new_password_confirmation` — 422; leading and trailing spaces of the new password are preserved.
- `messages/delete`: someone else's message in someone else's deleted dialog — 403 instead of 404.
- `/broadcasting/auth`: guest — 401 instead of 403; deleted profile — 403 `account_deleted`; non-numeric channel — 403 instead of 500.
- Other sessions get 401 after a password change.
- The `MessageSent` body has not changed.

## Project rules

`strict_types`, types and strict comparisons are observed. No `try/catch`, custom exceptions, `@phpstan-ignore`, enum or `final` were added to `app/`. The new repository method is in both the interface and the implementation. The transaction stays in the controller, jobs use `afterCommit()`, the event comes after the transaction. The old-style skeleton is untouched. I did not update `.claude/memory/issues.md` and `patterns.md`: under the terms of the task only this file is created.

## What was run

| Command (in `app`, `-w /social/.worktrees/fixes`) | Result |
|---|---|
| `vendor/bin/phpunit` | 162 tests, 669 assertions, green |
| `vendor/bin/phpunit --order-by=reverse` | 162 tests, green |
| `vendor/bin/phpunit --order-by=random` | 162 tests, green |
| `vendor/bin/phpstan analyse --memory-limit=1G` | no errors |
| `vendor/bin/phpcs` | no findings |
| `vendor/bin/php-cs-fixer check --diff` | 0 files to fix |
| `php artisan route:list -v` | `/broadcasting/auth`: `web`, `auth`, `deleted` |
| `php artisan scramble:export --path=/tmp/…` + `diff` with `docs/openapi.json` | matches; the temporary file was deleted |
| `php -r`: serialization of `BroadcastEvent` with in-memory models, no DB | the model is not replaced with an identifier, payload as on master |

By reading only: the absence of deadlocks with other paths, the `AuthenticateSession` scenarios, the races in `DeleteService`, the failure of the new tests on master.

## Verdict: PASS WITH WARNINGS
