# Checking six suspected defects

Date: 2026-12-28. Commit `e11f77b`. Laravel 13.49.0, PHP 8.5.14, PHPUnit 13.5.5.
The project code, tests and configs were not changed.

## How to read this

- **Read** — the conclusion follows from the project code and `vendor/`, it was not reproduced with a request.
- **Run** — confirmed by execution.
- Scenarios 1–5 were not reproduced with requests: there is no ready-made test, and writing new ones was forbidden.

Severity scale:

- **critical** — mass data loss or access to other users' data without special conditions;
- **major** — other users' rights are violated, or the user loses something they cannot get back themselves;
- **minor** — reversible, rare, or deviates only from a rule or the contract.

## Summary

| # | Suspicion | Verdict | Severity | Key location |
|---|------------|---------|-------------|----------------|
| 1 | `new_password` is trimmed, `password` at login is not | confirmed | major | `app/Http/Middleware/TrimStrings.php:16-18` |
| 2 | `MessageSent` takes the last message | confirmed for overlapping requests; the queue has nothing to do with it | minor | `app/Events/MessageSent.php:33-36` |
| 3 | `DeleteService` does not check the owner of deleted ones | confirmed, the consequences are broader than the original wording | major | `app/Repositories/Message/MessageRepository.php:93-100` |
| 4 | `dialogs/delete`, `dialogs/restore` without validation | confirmed, the wording is incomplete | minor | `app/Http/Controllers/Api/DialogsController.php:56,71` |
| 5 | `/broadcasting/auth` bypasses `DenyDeleted` | confirmed | minor | `app/Providers/BroadcastServiceProvider.php:14` |
| 6 | `@depends` in a docblock has no effect | confirmed; does not affect the correctness of the tests | minor | `vendor/phpunit/phpunit/src/Metadata/Parser/Registry.php` (`build()`) |

## 1. Password with leading or trailing spaces — confirmed, major

The chain:

- `TrimStrings` is in the global stack (`app/Http/Kernel.php:21`). The `$except` property is overridden and contains only `password` and `password_confirmation` (`app/Http/Middleware/TrimStrings.php:16-18`).
- The field name is compared as a whole (`vendor/laravel/framework/src/Illuminate/Foundation/Http/Middleware/TrimStrings.php:68-74,84-87`), so `new_password` and `new_password_confirmation` are trimmed. `Str::trim` also strips invisible Unicode characters (`Support/Str.php:1722-1731`).
- The password change hashes the trimmed value: `ProfileController.php:54` → `UserRepository.php:35`.
- Login compares the untrimmed one: `LoginRequest.php:37` → `AuthController.php:25`.
- Registration hashes the untrimmed one (`RegisterService.php:17`), so the "registration → login" pair works. Only the password change is broken.

Reproduction:

1. `POST /api/profile/settings/change-password` with `new_password` and `new_password_confirmation` equal to `"secret123 "` → 200, the DB holds the hash of `"secret123"`.
2. `POST /api/auth/login` with `password: "secret123 "` → 422 `Incorrect login or password.` Expected 200.

Severity: the server silently saves a password other than the one the user entered, and the API has no password reset (`route:list`). The only way to log in is to guess that the space must be removed. The probability is low: it takes a leading or trailing space, usually from the clipboard. Whether the frontend trims the value was not checked (out of scope).

Tests: not covered. `tests/Feature/ProfileTest.php:205` (`testChangePassword`) should have caught it, but the password there has no spaces and there is no login after the change.

## 2. Race in `MessageSent` — confirmed with a clarification, minor

What gets into the payload:

- The event constructor selects the record with the maximum `id` from the mirror dialog (`app/Events/MessageSent.php:33-36`), although `SendService` has just created a specific `$partnerMessage` (`SendService.php:48`) and did not return it.
- The mirror dialog holds both the partner's incoming messages and their own outgoing ones. So their own reply may go out instead of the sent message.

The queue does not cause the substitution. The query runs in the constructor, inside the HTTP request. `SerializesModels` replaces only models themselves with an identifier (`Queue/SerializesAndRestoresModelIdentifiers.php:27-52`), while here the property is a `JsonResource`, which is serialized together with its data. The worker will send what was read.

When the wrong one goes out:

- The window is from the commit (`MessagesController.php:85`) to the select in the constructor (`:88`). Two publications to RabbitMQ fall into it: `afterCommit` callbacks run before `DB::transaction` returns (`ManagesTransactions.php:68`).
- A second send to the same dialog waits for the lock on the `dialogs` row and continues right after the first one commits, that is, it lands exactly in this window.
- If the next request is sent after the response to the previous one, there is no error: the event has already been built by then.

Reproduction:

1. Two parallel `POST /api/messages/send` to one dialog: "A" and "B" (or an opposing send from the partner).
2. "B" is committed between the commit of "A" and the select in the event of "A".
3. Both events carry "B"; "A" does not arrive over WebSocket. Expected one event per message.

Severity: the data in the DB is correct, the message will appear after the list is reloaded, overlapping requests are required.

Tests: `tests/Feature/Api/DialogTest.php:59` checks only sequential sends, it could not have caught the race.

## 3. Owner in `DeleteService` — confirmed, major

One set is checked, another is modified:

- `DeleteService.php:35` finds dialogs through `Message::query()`, so it sees only existing messages that are not deleted. The other ids silently drop out of the check.
- `DeleteService.php:51` passes the entire original list to `massDelete()`.
- `MessageRepository.php:93-95` updates it through `DB::table()` without `owner_id`, `dialog_id` or a condition on `deleted_at`; `:97-100` queues a job that deletes the same ids from Elasticsearch.
- `DeleteRequest.php:24-27` limits neither the size of the list nor the existence of the ids.

### 3a. Someone else's already deleted messages (the original suspicion)

`POST /api/messages/delete {"ids": [<own active>, <someone else's deleted>]}` → 200, the `deleted_at` of the other user's row is overwritten. It always works, but there are almost no consequences: `messages.deleted_at` is not returned anywhere in `app/`, and there is no message restoration.

### 3b. Someone else's messages that do not exist yet (worse)

The ids come from a shared sequence, and `messages/send` returns your own latest id.

Reproduction:

1. Send your own message, get `id = N`.
2. `POST /api/messages/delete {"ids": [N, N+1, …, N+1000]}` → 200: only `N` went through the check.
3. Other users' messages with these ids, created before the job runs, disappear from their owner's search. In the DB they remain active; only `elasticsearch:createIndex` can bring them back into the search.

Why the window is large: the worker is started without `--sleep` (`docker-compose.yml:92`), the default is 3 seconds of idling (`WorkCommand.php:52`). Queues are read by priority, `messageAddToIndex` before `messagesDeleteFromIndex`, so someone else's message is first added to the index and then deleted.

A second, narrow window: a message committed between the `SELECT` (`DeleteService.php:35`) and the `UPDATE` (`MessageRepository.php:93`) will get a `deleted_at` in the DB. The isolation level is not set in `config/database.php`, so READ COMMITTED applies (the PostgreSQL default), and the `UPDATE` sees new rows. The owner will lose their copy of the message. The window is on the order of milliseconds.

### Information about other users' data

Almost none. The response makes it possible to tell someone else's active message (403, together with your own — 400) from a deleted or nonexistent one (404, together with your own — 200). If someone else's dialog is deleted, the 404 names its id: `No query results for model [App\Models\Dialog] 57` (`DeleteService.php:44`). Message texts are not disclosed.

Severity: an authorized user without special rights corrupts someone else's search and, more rarely, deletes someone else's messages. A deliberate request is required. CWE-639, CWE-367.

Tests: not covered. `MessagesTest.php:343` (`testDeleteFail`) checks only someone else's active messages; there is no case for "own + someone else's deleted" or "own + nonexistent id".

## 4. `dialogs/delete` and `dialogs/restore` — confirmed, minor

- `DialogsController.php:56` and `:71`: `(int) $request->post('id')`. A missing field, an empty string or `"abc"` → 0 → owner `null` → 403 (`:59-61`, `:74-76`).
- The original wording is incomplete: not every non-numeric value gives 403. `(int) "12abc"` is 12, `(int) [5]` is 1. If such a dialog belongs to the user, it will be deleted with a 200 response.
- Someone else's dialog cannot be deleted this way: the owner is checked for the already cast id.

Reproduction:

1. `POST /api/dialogs/delete {}` → 403 `You are not allowed to delete this dialog`. Expected 422.
2. `POST /api/dialogs/delete {"id": "12abc"}` with your own dialog 12 → 200, the dialog is deleted. Expected 422.

Severity: a wrong response code and lax parsing, `dialogs/restore` reverses the deletion. In `docs/openapi.json` the `id` field is a required integer, but neither method has a 422 response.

Tests: `DialogsTest.php:181,189` check only the successful case. No test checks someone else's, a missing or a non-numeric `id`.

## 5. `/broadcasting/auth` and a deleted profile — confirmed, minor

- `BroadcastServiceProvider.php:14` calls `Broadcast::routes()` without arguments, the framework takes the `web` group (`BroadcastManager.php:83-89`). `route:list` shows only `web` on the route; the group does not contain `auth` and `deleted` (`app/Http/Kernel.php:32-40`).
- A guest gets 403 from the framework itself (`PusherBroadcaster.php:91-95`).
- A deleted user is considered logged in: `CustomUserProvider.php:23-26` removes `SoftDeletingScope`.
- `DialogChannel.php:15-21` checks only dialog ownership, it does not check `trashed()`.

Reproduction:

1. `POST /api/profile/delete`; after that `GET /api/dialogs/{id}` → 403 `account_deleted`.
2. `POST /broadcasting/auth {"socket_id": "1.1", "channel_name": "private-dialog.X.Y"}` for your own dialog → 200 with a signature. Expected 403.
3. The subscription receives new messages: `SendService` does not forbid writing to a deleted partner.

Severity: the rule from `DenyDeleted.php:14` ("can only restore it or log out") is violated, but the user sees only their own dialogs and can restore the profile at any time through `profile/restore`. A subscription opened before the profile was deleted will also keep working.

Tests: there are no tests for `DialogChannel` and `/broadcasting/auth`. `phpunit.xml` sets `BROADCAST_CONNECTION=null`, and `NullBroadcaster::auth()` is empty, so a future test needs the `reverb` driver, otherwise it will always get 200.

## 6. `@depends` in a docblock — confirmed, minor

- In PHPUnit 13.5.5 the only source of metadata is `AttributeParser` (`src/Metadata/Parser/Registry.php`, `build()`); there is no docblock parsing in `src/Metadata`. Dependencies are read from there too (`src/Metadata/Api/Dependencies.php:35`).
- Run: four dependent tests one at a time through `--filter`. A working dependency would have produced the skip `This test depends on … to pass` (`DependencyResolver.php`), but all four executed and passed.
- Run: five classes with `@depends` in reverse order (`--order-by=reverse`) — 52 tests, all passed.
- None of the 13 tests takes arguments from the previous one: the data is created in `setUp()` or in the test itself.

What is lost: four tests in `MessagesTest.php` (lines 121, 151, 270, 323) should be skipped when Elasticsearch is unavailable, but will fail. `setUp()` there deliberately swallows `NoNodeAvailableException`. Elasticsearch is up in CI, so this does not affect the build.

Locations: `ProfileTest.php:40,82,140,168,186`, `DialogsTest.php:127`, `MessagesTest.php:121,151,270,323`, `Api/RegisterTest.php:29`, `Unit/User/DateOfBirthTest.php:32,41`.

## What was run

| Command | Result |
|---------|-----------|
| `make test` | 107 tests, 443 assertions, all passed |
| `phpunit --filter` for `testRestore`, `testGetDateFormatted`, `MessagesTest::testDelete`, `testRegisterFull` | each executed separately and passed, not skipped |
| `phpunit --order-by=reverse --filter` for five classes | 52 tests, all passed |
| `php artisan route:list -v` | middleware of the routes from items 3–5 |

## Additional findings (read, not reproduced)

1. **Deadlock on opposing sends.** `SendService.php:45-50` updates its own dialog first, then the partner's dialog; for the partner the order is reversed. On simultaneous sends PostgreSQL will abort one transaction, `DB::transaction` has no retries (`MessagesController.php:85`) → 500, the message is not sent.
2. **Two parallel first sends.** Both see `partner_dialog_id = null` and create a mirror dialog (`SendService.php:37-38`); the second one will violate `unique(owner_id, partner_id)` → 500.
3. **Non-numeric channel name.** `private-dialog.abc.def` passes the channel pattern, but `DialogChannel::join()` expects `int` → `TypeError` → 500 instead of 403.
4. **New password confirmation is optional.** `ChangePasswordRequest.php:30`: `same` without `required` is not checked if the field is absent from the request.
5. **Changing the password does not terminate other sessions.** `AuthenticateSession` is commented out in the `web` group (`Kernel.php:36`), and the `api` group does not have it.
6. **Inaccuracy in `.claude/memory/analysis/api-contracts.md:206`.** There is no CSRF check on `/broadcasting/auth`: the framework excludes it together with its descendants (`BroadcastManager.php:89`, `Router.php:860-864`). I do not consider this a defect.

## Verdict: BLOCK
