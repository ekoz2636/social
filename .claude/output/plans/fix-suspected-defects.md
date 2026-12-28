# Fix plan: fix-suspected-defects

Date: 2026-12-28. Input: `.claude/output/reviews/suspected-defects.md`. The code was read from the worktree `.worktrees/fixes` (branch `fixes`, commit `87a4eed`, same as master). Nothing was run: all conclusions below come from reading the project code and `vendor/`.

## 1. Goal and scope

Fix the six confirmed defects and the five incidental findings of the report. Each fix comes with a regression test that fails before the change and passes after it.

Not included:

- `../social-frontend` (only risks and `make api-sync`).
- Finding 6 of the report (inaccuracy in `.claude/memory/analysis/api-contracts.md:206`) — this is a memory document, not code; the memory stage of the pipeline fixes it.
- An unlinked pair of dialogs (both copies exist, `partner_dialog_id = null`): `DialogRepository::create()` will fail on `UNIQUE(owner_id, partner_id)`. It exists independently of the races and arises only from factory data; there is no endpoint for creating a dialog. Noted, not fixing.
- A channel subscription opened before the profile was deleted will keep receiving events: it can only be closed on the Reverb side. Noted, not fixing.
- No item has migrations: `make test-db-install` is not needed, no queues are added.

## 2. Checking the report against the code

All 11 items are confirmed by reading. Clarifications:

| Item | What was clarified |
|-------|--------------|
| 2 | The payload does not change when an in-memory model is passed to the event: `Resources\MessageSent` takes the same five fields, `created_at` is in both cases a `Y-m-d H:i:s` string → Carbon. The payload key is the name of the public property `receiverMessage`; it must not be renamed. |
| 3 | `docs/openapi.json` describes only 200/401/422 for `messages/delete`; the actual 400/403/404 did not make it into the contract. We are not changing this. |
| 5 | The regression test for `deleted` does not need the `reverb` driver: the middleware responds before the broadcaster. With the `null` driver, before the change a deleted user and a guest get 200. Only the test for item 9 needs the `reverb` driver. |
| 7 | The cycle is formed by two `UPDATE dialogs` (`SendService.php:46-50` → `DialogRepository.php:105-107`), not by the message inserts. `DB::transaction` with `attempts > 1` would retry the transaction: `ConcurrencyErrorDetector` recognizes `deadlock detected`. |
| 11 | `AuthenticateSession` itself saves the new hash to the current session after the response (`AuthenticateSession.php:70-74`), because the controller changes the same `User` object. No extra code is needed in `changePassword`. But enabling the middleware breaks existing tests, see item 11. |

No incorrect items were found in the report.

## 3. Decisions for the owner

At each decision point the recommendation comes first. The plan below is written for the recommendations.

### (a) Password with leading or trailing spaces

1. **Do not trim `new_password` and `new_password_confirmation`** (recommended). One change in `$except`. The behavior becomes the same as for registration and login, which already do not trim.
2. Trim the password everywhere (registration, login, current password). Breaks login for those who registered with a leading or trailing space: registration currently hashes the untrimmed value.
3. Forbid leading and trailing spaces through validation (422). A new contract rule that would also affect registration.

Already saved passwords: for those who changed their password with a leading or trailing space, the DB holds the hash of the trimmed value. Such users cannot be identified, and the hash cannot be recalculated. With option 1 nothing changes for them: they can log in by entering the password without the leading or trailing space. The API has no password reset.

### (b) How to pass the message to `MessageSent`

1. **`SendService::send()` returns a DTO with both copies, the event receives the receiver's copy as the second argument** (recommended). The payload, event name and channel do not change.
2. Pass only the `id` of the receiver's copy to the event and read the row in the constructor. An extra query, the same result.
3. Dispatch the event from `SendService`. Violates the rule "events — after the transaction, from the controller".

### (c) `dialogs/delete|restore`: 422 for an invalid `id`

1. **FormRequest, 422 with `errors.id`** (recommended). The contract changes: both methods gain a 422 response, the request body becomes a named schema. `make openapi` is mandatory. A nonexistent `id` and someone else's `id` still give 403.
2. Strict parsing without changing the code (garbage → 403). `docs/openapi.json` does not change, but this departs from the rule "input data — FormRequest".

### (d) `@depends`

1. **Remove all 13 docblocks** (recommended). They currently have no effect, and the tests do not depend on order (report: reverse order and running one at a time both pass). The behavior of the suite does not change.
2. Replace with `#[Depends]`. This brings back skipping of dependent tests, but, according to the report, a test run alone through `--filter` will be skipped. This breaks the "single test" command from `CLAUDE.md`.

Consequence of option 1: four `MessagesTest` tests fail rather than get skipped when Elasticsearch is unavailable. This is already the case now.

### (e) Deadlock and the first-send race

1. **Lock both `dialogs` rows with a single `SELECT … ORDER BY id FOR UPDATE` at the start of the transaction** (recommended). Closes both findings, does not change the API responses.
2. `DB::transaction(…, attempts: 3)`. One line, but it closes only the deadlock, and each occurrence costs a second of waiting (`deadlock_timeout`). A `UNIQUE` violation on the first send is not retried.
3. Advisory lock on the pair of users. Simpler in terms of ordering, but this is raw SQL, which the project does not have.
4. Upsert of the mirror dialog. Closes only the first-send race.

### (f) Whether to terminate other sessions on password change

1. **Enable `AuthenticateSession`, as a separate last commit** (recommended). There is no password reset, so changing the password is the only way to kick out an intruder. Behavior change: the other sessions get 401 on their next request. Sessions opened before the rollout are not reset: the hash is written on the first request. Cost: changes to existing tests.
2. Do not do it in this round, move it to a separate task. This is a new feature, not a bugfix.

### (g) `messages/delete`: someone else's, deleted and nonexistent ids

1. **Silently skip them without touching anything** (recommended). The response codes stay the same, repeated deletion stays idempotent.
2. Respond with 404 or 422 if at least one id is not found. Breaks repeated requests and changes the contract.

I am not introducing a limit on the size of `ids`: after the change a long list has no effect, while a limit changes the contract. The frontend sends an arbitrary array (`deleteMessages(ids)`).

### (h) `/broadcasting/auth`: a guest will get 401 instead of 403

1. **Middleware `auth` + `deleted` on the route** (recommended). A deleted profile gets 403 `account_deleted`, as in the API. As a side effect, a guest gets 401 `Unauthenticated.` instead of 403.
2. A `trashed()` check in `DialogChannel::join()`. A guest stays on 403, but a deleted profile gets 403 without `code`.

### (i) New password confirmation

1. **`required` + `same`** (recommended). A request without `new_password_confirmation` will get 422; the field becomes required in OpenAPI. The error key does not change.
2. `confirmed` on `new_password`. The error key moves to `new_password` — a breaking change.

## 4. Fixes by item

The access level of all affected API endpoints is `auth` + `deleted`, the methods are POST.

### 1. `new_password` is trimmed

- Cause: `app/Http/Middleware/TrimStrings.php:16-19`; the name is compared as a whole (`vendor/.../Middleware/TrimStrings.php:68-74,84-87`).
- Change: add `new_password` and `new_password_confirmation` to `$except`.
- Test (new `tests/Feature/Api/ChangePasswordTest.php`): change the password to `"secret123 "` → 200; `Hash::check('secret123 ', …)` is true; `POST /api/auth/login` with `"secret123 "` → 200, with `"secret123"` → 422. Before the change the first login gives 422.

### 2. `MessageSent` takes the last message

- Cause: `app/Events/MessageSent.php:33-36`; `SendService.php:48` creates the needed copy and does not return it.
- Change:
  - new `app/Dto/Message/SentMessagesDto.php` (both copies, getters `getMessage()`, `getPartnerMessage()`);
  - `SendService::send()` returns it;
  - `MessagesController::send()` (`:85-90`): the response is built from `getMessage()`, the event is `new MessageSent($dialog, $sent->getPartnerMessage())`. The re-read of the dialog after the transaction stays: it provides the channel;
  - `MessageSent::__construct(Dialog $dialog, Message $receiverMessage)`: remove the query; if the message's `dialog_id` does not equal the dialog's `partner_dialog_id` — `\LogicException`.
- Do not change: the property name `receiverMessage`, `broadcastAs()`, `Resources\MessageSent`.
- Tests (new `tests/Feature/Api/MessageSentTest.php`):
  - `Event::fake([MessageSent::class])`; a `TransactionCommitted` listener creates, once, a newer message in the mirror dialog through a factory; send "A". The event must carry the text "A". Before the change it carries the inserted message.
  - Payload contract: the keys of `resolve()` are exactly `id, dialogId, ownerId, text, createdAt`, the event name is `message-sent`.
- Mirror model: when `partner_dialog_id = null`, `SendService` creates the copy and the event receives the message from it; the existing `DialogTest.php:59` covers this.

### 3. Owner in `DeleteService`

- Cause: `DeleteService.php:35` checks one set, `:51` and `MessageRepository.php:93-100` modify another.
- Change:
  - `DeleteService::delete()`: select `id, dialog_id, owner_id` of the found messages. Order of checks: no rows → 404; more than one dialog → 400; any row's `owner_id` does not equal the user → 403; `Dialog::query()->findOrFail()` (own deleted dialog → 404, as now); then `massDelete()` with the found ids only.
  - `MessageRepository::massDelete(int $dialogId, int $ownerId, array $ids)` and the interface: add `owner_id`, `dialog_id`, `whereNull('deleted_at')` to the `UPDATE`; pass the same checked ids to the job.
- Where the owner is checked: `messages.owner_id` in the service and again in the `UPDATE`.
- Codes: all are preserved except one — someone else's message in someone else's deleted dialog gives 403 instead of 404 with the dialog id in the text.
- Both copies: only the owner's copy is deleted, the mirror one is not affected (as now).
- Tests (new `tests/Feature/Api/MessageDeleteTest.php`):
  - own active + someone else's deleted with a fixed `deleted_at` → 200, the `deleted_at` of the other user's row has not changed. Before the change it is overwritten.
  - someone else's message: add it to the index, mark it deleted in the DB, send it together with your own → after `MessageIndex::refresh()` the other user's id remains in `MessageIndex::search()`. Before the change it disappears.
  - someone else's message in someone else's deleted dialog → 403, the body has no dialog id. Before the change 404.
  - the existing `MessagesTest::testDeleteFail` passes without changes.

### 4. `dialogs/delete`, `dialogs/restore` without validation

- Cause: `DialogsController.php:56,71`.
- Change: new `app/Http/Requests/Dialog/DialogIdRequest.php` (`'id' => ['required', 'integer']`, getter `getId()`), one for both actions; remove the `#[BodyParameter]` attributes. The name `DeleteRequest` is taken: the short class name is the OpenAPI schema name.
- Codes: garbage → 422 `errors.id`; someone else's and nonexistent → 403 (as now).
- Tests (in `tests/Feature/Api/DialogTest.php`), for both actions: without `id` → 422; `"<own id>abc"` → 422, the dialog state has not changed (before the change 200 and the dialog is deleted); `[<own id>]` → 422; someone else's → 403 without changing the row.

### 5. `/broadcasting/auth` bypasses `DenyDeleted`

- Cause: `BroadcastServiceProvider.php:14`.
- Change: `Broadcast::routes(['middleware' => ['web', 'auth', 'deleted']])`. `deleted` alone is not possible: `DenyDeleted.php:23` will fail on a guest.
- Tests (new `tests/Feature/Api/BroadcastingAuthTest.php`): deleted user → 403 `account_deleted`; guest → 401. Before the change both get 200.

### 6. `@depends`

- Cause: PHPUnit 13 reads only attributes.
- Change: remove 13 docblocks: `tests/Feature/ProfileTest.php:40,82,140,168,186`, `DialogsTest.php:127`, `MessagesTest.php:121,151,270,323`, `Api/RegisterTest.php:29`, `Unit/User/DateOfBirthTest.php:32,41`.
- There is no regression test: test metadata is what changes. Check: `grep -rn "@depends" tests` is empty, the number of tests has not decreased.

### 7 and 8. Deadlock and the first-send race

- Cause: `SendService.php:30,37-38,45-50`; `MessagesController.php:85` without retries.
- Change:
  - `DialogRepository` and the interface: a method that locks a set of dialogs — `Dialog::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()`, result keyed by id;
  - `SendService::send()`: read your own dialog without a lock (404, 403 — as now); lock your own and the mirror one with a single query; from then on work with the locked rows. If after locking your own dialog has gained a `partner_dialog_id` — lock that row too (its id is greater, the order is preserved). If it is still `null` — create the mirror dialog. Split into private methods: the complexity limit is 10.
- Tests (new `tests/Feature/Api/MessageSendLockTest.php`), a second DB connection and `Connection::beforeExecuting()`:
  - first-send race: before `insert into "dialogs"` the second connection, in its own transaction, does `SELECT … FOR UPDATE NOWAIT` on its own dialog and, on success, creates the mirror one and sets the link. Expected: 201 and a `NOWAIT` refusal. Before the change — 500 on `UNIQUE`.
  - lock order: before the first `update "dialogs"` the second connection tries `FOR UPDATE NOWAIT` on both rows and rolls back. Expected: refusal on both, for a send from each side. Before the change the mirror row is free. Plus a check of the locking query text for `order by "id" asc`.
- Constraint: PHPUnit does not reproduce a real race between two processes; the tests check the condition under which it is impossible.

### 9. Non-numeric channel name

- Cause: `DialogChannel.php:13` expects `int`, the channel pattern lets any characters through (`Broadcaster.php:377-382`).
- Change: the `join()` parameters are `string`; both must match `[0-9]{1,18}` (as in `routes/api.php:41`), otherwise `false` → 403.
- Test (in `BroadcastingAuthTest`): switch `broadcasting.default` to `reverb` with test `key/secret/app_id/host`, include `routes/channels.php` again (the channels are registered on the `null` driver). `private-dialog.abc.def` → 403 (before the change 500); own dialog → 200 with `auth`; someone else's → 403.
- Not verified by running: that the `reverb` driver can be built in a test without a network.

### 10. New password confirmation is optional

- Cause: `ChangePasswordRequest.php:30`.
- Change: `['required', 'same:new_password']`; keep the comment `/** @var string */`.
- Test (in `ChangePasswordTest`): a request without `new_password_confirmation` → 422 `errors.new_password_confirmation`, the password is not changed. Before the change 200.

### 11. Changing the password does not terminate other sessions

- Cause: `Kernel.php:36` (commented out), the `api` group does not have the middleware.
- Change: add `AuthenticateSession` to the `api` group after `StartSession` and uncomment it in `web` (for `/broadcasting/auth`).
- Tests (in `ChangePasswordTest`): request → password changed "from another device" → the next request gives 401 (before the change 200); after `change-password` in the same session `GET /api/me` → 200.
- Existing tests: factory users have different hashes (`UserFactory.php:32`), the session within a test is shared. Tests that send requests from two users in a row will start getting 401: `Api/ErrorsTest.php:63-70`, `Api/DialogTest.php:59-80`, `MessagesTest.php:137`. The session must be reset before switching users. The list has not been verified by running.

## 5. Order of work and commits

| # | Commit | Items | `app/` files |
|---|--------|--------|--------------|
| 1 | Do not trim the new password | 1 | `Middleware/TrimStrings.php` |
| 2 | Mandatory password confirmation | 10 | `Requests/User/ChangePasswordRequest.php`, `docs/openapi.json` |
| 3 | Delete only own and active messages | 3 | `Services/Message/DeleteService.php`, `Repositories/Message/MessageRepository{,Interface}.php` |
| 4 | Validate `id` in dialogs/delete and restore | 4 | `Requests/Dialog/DialogIdRequest.php`, `Controllers/Api/DialogsController.php`, `docs/openapi.json` |
| 5 | The event carries the sent message | 2 | `Dto/Message/SentMessagesDto.php`, `Services/Message/SendService.php`, `Controllers/Api/MessagesController.php`, `Events/MessageSent.php` |
| 6 | Lock dialogs on send | 7, 8 | `Services/Message/SendService.php`, `Repositories/Dialog/DialogRepository{,Interface}.php` |
| 7 | `auth` and `deleted` on `/broadcasting/auth` | 5 | `Providers/BroadcastServiceProvider.php` |
| 8 | Non-numeric channel name → 403 | 9 | `Broadcasting/DialogChannel.php` |
| 9 | Remove `@depends` | 6 | `tests/` only |
| 10 | Terminate other sessions on password change | 11 | `Http/Kernel.php` + changes to existing tests |

Overlaps:

- `SendService.php` — commits 5 and 6, strictly in this order.
- `ChangePasswordTest.php` — commits 1, 2, 10.
- `BroadcastingAuthTest.php` — commits 7, 8.
- `Api/DialogTest.php` — commits 4 and 10; `MessagesTest.php` — 9 and 10; `Api/ErrorsTest.php` — 10.
- `docs/openapi.json` — commits 2 and 4.
- Commit 10 is the last: it changes tests written in the previous ones.

The other commits are independent.

## 6. After the fixes

- `make openapi` — after commits 2 and 4, the result goes into the same commits (CI compares it).
- `docker-compose restart queue reverb` — after commit 5 (the event class is changed). The format of the serialized event is compatible: the properties are the same.
- `make check` — the final check.
- Constraint: `make` and `docker-compose` must not be run from `.worktrees/fixes`, the containers see the code of the main working tree. The coordinator decides how to run the tests and `make openapi` for the `fixes` branch.

## 7. Acceptance criteria

- Each new test from section 4 fails on `87a4eed` and passes on the branch.
- `make check` is green; `docs/openapi.json` differs only in `dialogs/delete`, `dialogs/restore` (422, schema `DialogIdRequest`) and `ChangePasswordRequest` (`required`).
- The `MessageSent` payload and the event name have not changed.
- `app/` has no `try/catch`, new exception classes, or `@phpstan-ignore`.
- `grep -rn "@depends" tests` is empty.

## 8. Risks for the frontend

| Item | Risk |
|-------|------|
| 2 | None, as long as `receiverMessage`, the five fields and `message-sent` are untouched. The `MessageSentEvent` type in the frontend is written by hand, checks do not catch it. |
| 4, 10 | `docs/openapi.json` changes → `make api-sync`. No changes at runtime: the frontend sends a numeric `id` and always sends the confirmation. |
| 1 | The frontend does not trim the password; a leading or trailing space is now saved as entered. |
| 5 | A guest on `/broadcasting/auth` gets 401 instead of 403. Echo goes there with its own transport, the shared 401 handler does not fire. |
| 11 | Other tabs and devices get 401 after a password change; the frontend does handle 401 (`src/api/session.ts`, `queryClient.ts`). |
| 3, 7, 8 | None. |

## 9. Reuse

- `Dialog::getChannelName()` — the event channel, do not duplicate.
- `Resources\MessageSent` — no changes.
- `Message\SendRequest` — a model for `DialogIdRequest`; `Dto\Dialog\AddMessageDialogDto` — a model for the DTO.
- `MessageIndex::refresh()` and `search()` — in the test for item 3.
- `DenyDeleted`, `AuthenticateSession` (framework) — ready-made middleware.
- No analogues found: the project has no row locks (`lockForUpdate`, `Cache::lock`); the tests have nothing for `/broadcasting/auth` and no second DB connection.

## 10. Open questions

Decision points (a)–(i) from section 3. Separately: how to run the checks for the worktree (section 6).
