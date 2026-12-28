# Tests: patterns of the social project

Static analysis, the tests were not run. All files in `tests/`, `phpunit.xml`, factories, seeders, CI, `Makefile`, `docker-compose.yml` were read.
Versions from `composer.lock`: PHPUnit 13.5.5, Laravel 13.49.0, Mockery 1.6.15. There is no Pest.

## 1. Key points

1. **`RefreshDatabase` and `DatabaseTransactions` are not used.** A test creates its rows itself and deletes them with `forceDelete()` in `tearDown()`. The decision is recorded in `docs/react-migration.md`, section 4.6.
2. **Real PostgreSQL and Elasticsearch are required.** RabbitMQ, Redis, Reverb and Logstash are not needed in tests: the drivers are overridden in `phpunit.xml`.
3. **Safeguard in `tests/TestCase.php`**: the database is not `social_test` or the index is not `messages_test` → `RuntimeException` in `setUp()`. Do not bypass or weaken it.
4. **Factories set `deleted_at` randomly** (User and Dialog 10 %, Message 20 %). In tests pass `'deleted_at' => null` explicitly, otherwise the test will be flaky.
5. Methods are named `testCamelCase`, without `#[Test]`. There are no mocks (Mockery, `createMock`) in the tests.

## 2. Structure

Testsuites in `phpunit.xml`: `Unit` → `tests/Unit`, `Feature` → `tests/Feature`. 18 test classes, 100 methods (Unit 15, Feature 85).

| File | Methods | What it checks |
|---|---|---|
| `tests/Feature/Api/AuthTest.php` | 9 | login, register, logout, `/api/me`, login limit, session regeneration |
| `tests/Feature/Api/RegisterTest.php` | 8 | registration and validation error texts |
| `tests/Feature/Api/CsrfTest.php` | 7 | CSRF with the check enabled, `/api/csrf-cookie` |
| `tests/Feature/Api/ErrorsTest.php` | 5 | JSON errors 401/403/404/422, `X-RateLimit-*` |
| `tests/Feature/Api/DialogTest.php` | 6 | `GET /api/dialogs/{id}`, channel name, the `MessageSent` event |
| `tests/Feature/Api/ProfileTest.php` | 8 | `GET /api/profiles/{id}`, visibility, delete/restore |
| `tests/Feature/Api/ProfileValidationTest.php` | 5 | dates, SVG avatar, email, `visibilityMode` |
| `tests/Feature/ProfileTest.php` | 15 | `profile/edit/save`, `settings/save`, `change-password`, avatar |
| `tests/Feature/DialogsTest.php` | 5 | `dialogs/chunk`, `delete`, `restore` |
| `tests/Feature/MessagesTest.php` | 12 | `messages/search`, `chunk`, `send`, `delete` |
| `tests/Feature/MessageIndexTest.php` | 4 | the `MessageIndex` service on real Elasticsearch |
| `tests/Feature/E2eResetTest.php` | 1 (5 data sets) | refusal of `e2e:reset` outside the e2e environment |
| `tests/Unit/TimestampsTraitTest.php` | 1 | `fromDateTime()` through the `Dialog` model |
| `tests/Unit/Factories/UserFactoryTest.php` | 1 | the factory does not download an avatar |
| `tests/Unit/User/DateOfBirthTest.php` | 4 | `App\Helpers\User\DateOfBirth` |
| `tests/Unit/User/VisibilityTest.php` | 5 | `App\Helpers\User\Visibility` |
| `tests/Unit/Utils/EmailTest.php` | 2 | `Email::obfuscateEmail` |
| `tests/Unit/Utils/Logstash/LoggerTest.php` | 2 | sending to a socket and the fallback file |

- New endpoints are covered in `tests/Feature/Api/` (rule from `docs/react-migration.md`, 4.6). Files directly in `tests/Feature/` are an older layer.
- There are two `ProfileTest` classes in different namespaces: `Tests\Feature` and `Tests\Feature\Api`. The filter `--filter ProfileTest` will catch both.
- Unit tests also extend `Tests\TestCase`, that is, they boot Laravel and pass through the safeguard. `PHPUnit\Framework\TestCase` is not used directly. Unit tests do not access the database: `User::factory()->make()` or `new Dialog()`.

## 3. Environment from phpunit.xml

Values are set through `<server>`, **not** `<env>`: the container passes `.env` into `$_SERVER`, and Laravel reads it first. Add new variables through `<server>` too.

| Variable | Value | Consequence |
|---|---|---|
| `APP_ENV` | `testing` | the framework's CSRF check is skipped |
| `BCRYPT_ROUNDS` | `4` | fast hashes |
| `BROADCAST_CONNECTION` | `null` | Reverb is not needed |
| `CACHE_DRIVER` | `array` | Redis is not needed, limit counters live in memory |
| `SESSION_DRIVER` | `array` | same |
| `DB_DATABASE` | `social_test` | a separate PostgreSQL database |
| `ELASTICSEARCH_MESSAGES_INDEX` | `messages_test` | a separate index |
| `LOG_CHANNEL` | `null` | Logstash is not needed |
| `MAIL_DRIVER` | `array` | |
| `QUEUE_CONNECTION` | `sync` | jobs run immediately, RabbitMQ is not needed |

The database host, login and password and the Elasticsearch address come from `.env` or the container environment. SQLite is not used.

## 4. Base class

`tests/TestCase.php` (abstract) + the trait `tests/CreatesApplication.php`. In `setUp()`:

```php
parent::setUp();
$this->ensureWorkingDataIsNotUsed();
Storage::fake(config()->string('filesystems.default'));
```

The default disk is always a fake, there is no need to repeat `Storage::fake` in a test. There are no other shared helpers or traits: repetitions are extracted into private methods of the specific class (`registerData()` in `AuthTest`, `assertOtherProfile()` in `Api\ProfileTest`, `message()` and `refresh()` in `MessageIndexTest`).

### Authentication

- `$this->actingAs($this->user)`, the guard is not specified, there are no tokens (sessions). Usually in `setUp()`.
- Switching the user: call `$this->actingAs($this->partner)` again.
- A guest after `actingAs` in `setUp()`: `$this->app->make('auth')->forgetGuards();`.
- `MessagesTest` and `DialogsTest` use the old technique `$this->userActing = $this->actingAs(...)`. It is the same `$this` object, so after `actingAs($this->partner)` requests through `$this->userActing` also go as the partner. Do not use it in new tests.
- The user is passed as the same object, so `ProfileTest` checks `$this->user->first_name` without `refresh()`. To prove a write to the database, `$this->user->refresh()` is needed (as in `ProfileValidationTest`).

### CSRF

`CsrfTest` enables the check by replacing `VerifyCsrfToken` with an anonymous subclass with `runningUnitTests(): false` through `$this->app->instance(...)`. The other tests do not need a token.

## 5. Data

Factories (`database/factories`):

| Factory | Specifics |
|---|---|
| `UserFactory` | password `000000`, default avatar, `visibility_mode` random 0–2, `deleted_at` in 10 % of cases. The `withAvatar()` state downloads a picture from the network, do not use it in tests |
| `DialogFactory` | `definition()` requires at least two users in the database, even if `owner_id`/`partner_id` are passed, otherwise `Exception`. `partner_dialog_id` = null |
| `MessageFactory` | `definition()` requires at least one user (`firstOrFail`). It does not set `dialog_id`: it must be passed. `deleted_at` in 20 % of cases |

- Creation order: users → dialogs → messages. Deletion is the reverse.
- A dialog is stored as two rows, one per participant. A full pair: create both, then set `partner_dialog_id` crosswise and `save()` (see `setUp()` in `MessagesTest`).
- If a test depends on visibility, set `visibility_mode` explicitly with the constant `Visibility::VISIBILITY_VISIBLE|PRIVATE|INVISIBLE`.
- Fixed emails are chosen to be unique, like `test_api_338823@example.com`, `test_unique_338824@example.com`. The database is not cleaned between runs, so leftovers of a failed test can break the next run.
- Seeders are not used in PHPUnit. There is no directory with fixture files.

Cleanup:
- `tearDown()`: first your own `forceDelete()`, then `parent::tearDown()` last.
- In bulk: `Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();` (`Api\DialogTest`) — preferred, it also catches rows created by the API itself.
- Data created inside a method: `try { ... } finally { ... }` (two tests in `MessagesTest`). Some old tests delete at the end of the method without `finally`: on failure the rows remain.

## 6. External services

| Service | How it works in tests |
|---|---|
| PostgreSQL | real, database `social_test` |
| Elasticsearch | real, index `messages_test`; `MessageIndexTest` creates its own index `message_index_test` and deletes it in `tearDown()` |
| RabbitMQ | the `sync` queue: `MessageAddToIndex` and `MessagesDeleteFromIndex` run immediately and write to Elasticsearch |
| Redis | `array` drivers |
| Reverb | broadcast `null`; the event is checked through `Event::fake([MessageSent::class])` + `Event::assertDispatched` |
| Logstash | channel `null`; `LoggerTest` starts a local `stream_socket_server` on a random port |
| Files | `Storage::fake` in `TestCase`, `UploadedFile::fake()->image(...)` |

Fakes in use: `Event::fake`, `Storage::fake`, `UploadedFile::fake`. `Queue::fake`, `Bus::fake`, `Http::fake`, `Mail::fake` do not occur.

Nuances:
- `POST /api/messages/send` and a successful `messages/delete` require a live Elasticsearch, because jobs go through `sync`.
- A document is not visible to search right away. `MessageIndexTest` calls `indices()->refresh()`; `MessagesTest::testSearch` does `sleep(1)`. In new tests call `$this->app->make(MessageIndex::class)->refresh()`.
- `Event::fake` always lists the events, rather than faking all of them at once.
- `UploadedFile::fake()` determines the type by name, not by content. To check the content, a real temporary file is needed (`ProfileValidationTest::testSvgAvatarIsRejected`).
- `MessagesTest::setUp()` swallows `NoNodeAvailableException`: without Elasticsearch, tests that read from the database may pass, the search ones will fail.

## 7. Style

- `declare(strict_types=1);`, namespace `Tests\...` by path, class `XxxTest extends TestCase` without `final`.
- Names: `testLoginOfDeletedUser`, `testForeignDialog`, `testNotFound`. Return `: void`.
- `public function setUp(): void` and `tearDown()` are public in tests (in the base class `setUp` is protected).
- Properties `private User $user;`, constants are typed: `private const string EMAIL = '...'`.
- Comments are in English, only about the reason: `// the framework skips the check in tests`.
- Arrange/act/assert are not marked with comments. Shared parts go in `setUp()`, the method holds a short chain.
- Data providers: the attribute `#[DataProvider('wrongDates')]`, a `public static` method, named data sets, phpdoc `@return array<string, array{...}>`. For 2–4 simple cases a `foreach` inside the test is used.
- **`@depends` in a docblock occurs 13 times and apparently has no effect**: metadata in comments was removed in PHPUnit 12 (general knowledge, not checked against `vendor/`). Do not add new dependencies; if they are needed — `#[Depends]`.
- `assertSame` in new tests, `assertEquals` in old ones. Prefer `assertSame`.

Reference example (`Api\DialogTest`):

```php
$this->get("/api/dialogs/{$this->dialog->id}")
    ->assertOk()
    ->assertJsonPath('data.id', $this->dialog->id)
    ->assertJsonPath('data.partner.avatar', '/images/hidden.gif');
```

Typical checks:

| Case | Assert |
|---|---|
| success | `assertOk`, `assertCreated`, `assertNoContent` |
| body | `assertJsonPath` (the main one), `assertJsonStructure`, `assertJsonMissingPath`, `$response->json('data.*.id')` + `assertSame` |
| validation | `assertUnprocessable()->assertJsonValidationErrors(['field' => 'Text'])`; the full set: `assertJsonPath('errors', [...])` |
| guest | `assertUnauthorized()` |
| someone else's resource | `assertForbidden()` for `dialogs/{id}`, `messages/send`, `messages/delete`; `assertNotFound()` for `messages/chunk` |
| deleted profile | `assertForbidden()->assertJsonPath('code', 'account_deleted')` |
| limit | `assertTooManyRequests()->assertHeader('Retry-After')` |
| CSRF | `assertStatus(419)` |
| database | `assertSoftDeleted`, `assertNotSoftDeleted`, `assertModelExists`, `refresh()` + `assertSame` |
| session | `assertAuthenticatedAs`, `assertGuest`, `assertSessionMissing` |

Requests go through `get()`/`post()` **without** the `Accept` header: the API must return JSON errors anyway (`App\Exceptions\Handler::shouldReturnJson`). `postJson` is used once, when non-string types matter.

Tests are subject to PHP-CS-Fixer, PHPStan level 9 (Larastan, phpstan-mockery) and phpcs (cyclomatic complexity 10, nesting 5).

## 8. Coverage

Based on names, routes and reading the tests; there are no percentages. `phpunit.xml` has `<source>` with `./app`, but a coverage report is not configured; CI has `coverage: none`, `make test` sets `XDEBUG_MODE=off`.

Every route in `routes/api.php` is called by at least one test.

| Area | State |
|---|---|
| Controllers, FormRequest, Resources, Repositories, Services | through HTTP tests, there are no separate unit tests |
| `Helpers/User/Visibility`, `DateOfBirth`, `Utils/Email`, `Utils/Logstash/Logger` | unit tests |
| `Services/Elasticsearch/MessageIndex` | a separate integration test |
| `Rules/*CurrentPassword` | through `ProfileTest::testChangePasswordValidationError` |
| `Http/Middleware/DenyDeleted`, `VerifyCsrfToken` | `ErrorsTest`, `Api\ProfileTest`, `CsrfTest` |
| `Jobs/*` | indirectly through `sync`; `failed()`, retries and uniqueness are not checked |
| `Console/.../CreateIndex` | through `MessagesTest::testSearchPageIsFullAfterIndexIsCreatedWithDeletedMessages` |
| `Console/.../E2e/Reset` | only the refusal, the success path is not checked |

Gaps:
- **`app/Broadcasting/DialogChannel.php`**: authorization of the private channel (`/broadcasting/auth`) is not checked by any PHP test. The most notable gap, since it is access control.
- `dialogs/delete` and `dialogs/restore` with someone else's id: the controller responds with 403 (`DialogsController`), there is no test.
- `messages/send`: which fields failed validation (`dialogId`, `text`) is not checked; `CsrfTest` sees only the 422 status on an empty body.
- `Randomize`, `PicsumImage`, `E2eSeeder`: there are no tests.
- Behaviour when Elasticsearch is unavailable: there is no test.

Weak spots of the existing tests:
- `DateOfBirthTest::testGetDateFail`: the second call `getDate(29, 2, 2021)` is not executed, the first one throws the exception.
- `ProfileTest::testChangePassword`, `testEditSaveAvatar`, `testSettingsSave` do not check the response status.
- `RegisterTest` duplicates part of `AuthTest`.

## 9. Running

PHP exists only in the `app` container; `db` and `elasticsearch` must be running.

```bash
make test-db-install   # once and after new migrations: database social_test, migrate, elasticsearch:createIndex
make test              # the whole suite
make check             # lint (cs-check, phpcs, phpstan) + test + openapi-check
```

There is no separate make target for a filter. The commands are derived from the `make test` recipe:

```bash
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter testForeignDialog
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --testsuite Unit
```

A test does not run migrations itself. A "no such column/table" error after a new migration → `make test-db-install`.

### CI

`.github/workflows/ci.yml`, push to any branch and `workflow_dispatch`; there is no `pull_request` trigger. Job `tests` (15 minutes, without docker-compose):
1. services: `postgres:19` (database `social_test`) and `elasticsearch:9.6.0`; RabbitMQ and Redis are not started;
2. `.github/actions/setup`: PHP 8.5, `composer install`;
3. `cp .env.example .env && php artisan key:generate --force`;
4. `php artisan migrate --force`, `php artisan elasticsearch:createIndex`;
5. `vendor/bin/phpunit`;
6. comparison of `docs/openapi.json` with `scramble:export` (in this job, because a migrated database is needed).

Job `lint` is separate: `composer validate`, php-cs-fixer, phpcs, phpstan. Playwright is not run in this CI.

## 10. e2e

The Playwright scenarios live in `../social-frontend`, only the test stand is here.

| Command | Action |
|---|---|
| `make e2e-up` | creates the `social_e2e` database, starts `app-e2e` (profile `e2e` of the same `docker-compose.yml`, `--no-build`), then `e2e-reset` |
| `make e2e-reset` | `php artisan e2e:reset` in `app-e2e` |
| `make e2e-down` | removes the `app-e2e` container; the database remains |

- The `app-e2e` environment: `APP_ENV=e2e`, database `social_e2e`, index `messages_e2e`, Redis 10/11/12, queue `sync`, address `https://e2e.social.local`.
- `App\Console\Commands\E2e\Reset`: checks `REQUIRED_CONFIG`, deletes uploaded avatars, clears the cache, `migrate:fresh`, shifts ids to 1 000 000, runs `E2eSeeder`, recreates the index.
- `database/seeders/E2eSeeder.php` is deterministic: users `{name}@e2e.test`, the password is in `E2eSeeder::PASSWORD`. Names and texts are repeated in `social-frontend/e2e/fixtures.ts`: change them only together.
- When `REQUIRED_CONFIG` changes, update `E2eResetTest` (`ALLOWED`, `wrongConfigs`). The command is destructive, do not run it outside `app-e2e`.

## 11. Checklist: a new test

1. Location: endpoint → `tests/Feature/Api/XxxTest.php`; pure logic → `tests/Unit/...` following the structure of `app/`; Elasticsearch → `tests/Feature`.
2. `declare(strict_types=1);`, `extends Tests\TestCase`, methods `testXxx(): void`.
3. `setUp()`: first `parent::setUp()`, then users with `'deleted_at' => null`, dialogs, messages, `actingAs`.
4. Explicitly set all fields the result depends on: `deleted_at`, `visibility_mode`, `created_at`/`updated_at` when checking order.
5. `tearDown()`: `forceDelete()` of everything created, including what the API itself created; `parent::tearDown()` last. Do not add `RefreshDatabase`.
6. Delete data created inside a method in `finally`.
7. For an endpoint check: success, 401 for a guest, 403/404 for someone else's resource, 404, 422, a deleted profile.
8. Check both the response and the database state (`refresh()`, `assertSoftDeleted`).
9. Events: `Event::fake([Specific::class])`. Search: `MessageIndex::refresh()`, not `sleep`.
10. Do not access the network (`withAvatar()`), the working database or the `messages` index.
11. New migration → `make test-db-install`. The API changed → `make openapi`.
12. Run the file, then `make check`.

## 12. Not verified

- Whether the suite passes now: the tests were not run.
- The effect of `@depends` in PHPUnit 13.5.5 (see section 7).
- Assumption: a parallel run (paratest) is unsafe, because the database, indexes and fixed emails are shared. It is not in `composer.json`.
