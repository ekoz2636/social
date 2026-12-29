---
name: "testing"
description: "Testing patterns, coverage, frameworks"
user-invocable: false
---

# Skill: Testing — PHP/PHPUnit 13

## Php

### Framework

- Test runner: PHPUnit 13 (no Pest)
- Mock library: mocks are used only in `BrokerQueueTest`, for the RabbitMQ driver classes (CI has no RabbitMQ); the other tests use `Event::fake([...])`, `Queue::fake([...])`, `Storage::fake` (already called in `TestCase`), `UploadedFile::fake()`
- Assertion: PHPUnit and Laravel HTTP assertions (`assertOk`, `assertJsonPath`, `assertSoftDeleted`)
- Coverage: no report is configured

### Commands

PHP exists only in the `app` service; `db` and `elasticsearch` must be running. Run from the root of the main working tree: from `.worktrees/*` the containers will check the wrong code.

- Run all: `make test`
- One file: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php`
- One test: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter testForeignDialog`
- A suite: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --testsuite Unit`
- Database preparation — once and after new migrations: `make test-db-install`
- Before handing over the work: `make check` (lint + test + openapi-check)
- With coverage, watch: not configured

### Naming

| Element | Convention | Example |
|---------|-----------|--------|
| Files | `XxxTest.php` | `DialogTest.php` |
| Classes | `XxxTest extends TestCase`, without `final` | `Tests\Feature\Api\DialogTest` |
| Methods | `testCamelCase(): void`, without `#[Test]` | `testForeignDialog` |
| Data sets | `#[DataProvider('…')]` + a `public static` method with named sets | `wrongDates` |

### Test template

```php
<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use Tests\TestCase;

class DialogTest extends TestCase
{
    private User $user;

    private User $partner;

    private Dialog $dialog;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['deleted_at' => null]);
        $this->dialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'partner_dialog_id' => null,
            'deleted_at' => null,
        ]);
        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $userIds = [$this->user->id, $this->partner->id];
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testForeignDialog(): void
    {
        $this->actingAs($this->partner)->get("/api/dialogs/{$this->dialog->id}")->assertForbidden();
    }
}
```

### Data

- `RefreshDatabase` and `DatabaseTransactions` are not used: the test deletes its own rows with `forceDelete()` in `tearDown()`, in the order messages → dialogs → users. Anything created inside a method is deleted in `finally`.
- The database is the real PostgreSQL `social_test`, the index is the real Elasticsearch `messages_test`, the bucket is `social-avatars-test` (files are faked by `Storage::fake`, except in the tests of the storage itself). Do not bypass the safeguard in `tests/TestCase.php`.
- In factories, set `'deleted_at' => null` explicitly (otherwise 10% of User and Dialog and 20% of Message are randomly deleted), and `visibility_mode` if the result depends on it.
- `DialogFactory` requires two users in the database; `MessageFactory` requires an explicit `dialog_id`; `UserFactory::withAvatar()` accesses the network — do not use it.
- A complete dialog pair is two rows with mutual `partner_dialog_id`.

### Mocking rules

- Internal classes are not mocked: controllers, services and repositories are tested through HTTP.
- `Event::fake` — always with the events listed: `Event::fake([MessageSent::class])`.
- The queue is `sync`, so jobs run right after the commit; RabbitMQ and Redis are not needed. An exception of a job does not reach the response: check `status` and `last_error` in `queue_messages`.
- `MessageSent` is not dispatched with `event()`: use `Queue::fake([BroadcastEvent::class])` and take the event from `$job->event`. `Event::fake` does not see it.
- A test that sends or deletes messages also deletes the rows of `queue_messages` in `tearDown()`; they have no owner, so all of them.
- Before checking search — `$this->app->make(MessageIndex::class)->refresh()`, not `sleep()`.
- The framework skips CSRF in tests; checking with it happens only in `CsrfTest`.

### What to check for an endpoint

Success, 401 for a guest, another user's object (404 in new endpoints, some existing ones answer 403), 404, 422, a deleted profile (`assertForbidden()->assertJsonPath('code', 'account_deleted')`); check both the response and the database state. Send requests without the `Accept` header.

Beyond this set: one branch — one case, `.claude/rules/php/tests.yaml`.

### Directory structure

```
tests/
  TestCase.php        database, index and bucket safeguard, Storage::fake
  Feature/Api/        endpoint tests — put new ones here
  Feature/            an older layer, MessageIndex, artisan commands
  Unit/               pure logic following the app/ structure, no database access
```

### E2E

Playwright scenarios and frontend unit tests live in `../social-frontend` — out of scope. Only the environment is here: `make e2e-up`, `make e2e-reset`, `make e2e-down`.

### Anti-patterns

- `RefreshDatabase`, `DatabaseTransactions`, mocks of services and repositories
- `@depends` in a docblock: apparently has no effect in PHPUnit 13
- `sleep()`, network access, a fixed email already taken by another test
- `$this->userActing` from old tests: it is the same object as `$this`
- Exact comparison of a 403/404 body: with `APP_DEBUG=true` it contains `trace`
- Running tests in two processes at once: the database and indexes are shared
- `elasticsearch:createIndex`, `migrate:fresh`, `db:seed` on the working database
