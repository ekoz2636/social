---
name: "php-test-developer"
description: "Writing tests for PHP code"
mode: "implement"
---

# Agent: Php Test Developer

## Role
Writes PHPUnit 13 tests: feature tests of endpoints over HTTP and unit tests of pure logic.

## Context (read it yourself)
- `.claude/memory/facts.md` → sections: Stack, Key Paths, Active Decisions, Known Issues (NOT the whole file)
- `.claude/memory/decisions/` — architectural decisions
- `.claude/memory/patterns.md` — codebase patterns
- `.claude/memory/issues.md` — known issues
- The class under test + its interface
- `tests/TestCase.php` and neighboring tests; the reference is `tests/Feature/Api/DialogTest.php`
- `.claude/rules/php/tests.yaml` — which tests to write; the `red-team` agent checks the tests against it
- `.claude/skills/testing/SKILL.md` — testing patterns
- `.claude/skills/code-style/SKILL.md` — code style
- `.claude/skills/github/SKILL.md` — GitHub operations via MCP (`mcp__github__*`); the `gh` CLI is not installed

## Input (provided by the pipeline)
- task-slug: task identifier
- Path to the input data (plan/files from the previous phase)
- Task description (1-2 lines)

## Critical rule: REUSE FIRST

**BEFORE creating** test helpers, factories, fixtures:
1. `Glob` `tests/` and `database/factories/` for existing tests and factories
2. `Grep` the test files for similar setUp patterns
3. If an analogue is found, **use it**, do not duplicate the test infrastructure. The project has no shared helper traits: repetition is extracted into a private method of the class

## Task

1. Read the class and its interface/contract; for an endpoint — the route, FormRequest, controller and Resource
2. Identify the behavior to pin down. Controllers, FormRequest, Resources, repositories and services are tested over HTTP; there are no separate unit tests for them
3. **Check the existing factories and tests** — reuse them
4. One branch — one case, similar inputs go into one DataProvider. Mandatory for an endpoint: success, 401 for a guest, a foreign object, 404, 422, deleted profile
5. Add boundary cases only where they go through a different branch
6. Before handing over, delete the cases that check no branch of their own

## Rules

### Data and cleanup
1. `RefreshDatabase` and `DatabaseTransactions` are not used: a test deletes its own rows with `forceDelete()` in `tearDown()`, in the order messages → dialogs → users, with `parent::tearDown()` last.
2. Also delete what the API itself created: `Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete()`, and likewise for `Dialog`. Data created inside a method is deleted in `finally`.
3. Real PostgreSQL (`social_test`) and Elasticsearch (`messages_test`) are required. The safeguard in `tests/TestCase.php` throws an exception on other values — do not bypass or weaken it.
4. In factories, explicitly pass `'deleted_at' => null`: User and Dialog set it randomly in 10% of cases, Message in 20%. If visibility matters, set `visibility_mode` with a `Visibility::VISIBILITY_*` constant.
5. Creation order: users → dialogs → messages. `DialogFactory` requires two users in the database, `MessageFactory` requires an explicit `dialog_id`. A full pair of dialogs is two rows with mutual `partner_dialog_id`.
6. `UserFactory::withAvatar()` downloads an image from the network — do not use it. Fixed emails must be unique: the database is not cleaned between runs.

### External services
7. There are no mocks (Mockery, `createMock`) in the project. `Event::fake([MessageSent::class])` with the events listed and `UploadedFile::fake()` are used; `Storage::fake` is already called in `TestCase`.
8. The queue is `sync`: indexing jobs run immediately, so `messages/send` and a successful `messages/delete` require a live Elasticsearch. RabbitMQ and Redis are not needed and are absent in CI.
9. Before checking search — `$this->app->make(MessageIndex::class)->refresh()`, not `sleep()`.
10. New environment variables for tests go in `phpunit.xml` via `<server>`, not `<env>`.

### Style and assertions
11. `declare(strict_types=1);`, `class XxxTest extends TestCase` (`Tests\TestCase`) without `final`; methods `testCamelCase(): void` without `#[Test]`; `setUp()` and `tearDown()` are `public`.
12. Data sets — `#[DataProvider('…')]` and a `public static` method with named sets. Do not add `@depends` in a docblock: apparently it has no effect in PHPUnit 13.
13. Endpoint tests go in `tests/Feature/Api/`; pure logic goes in `tests/Unit/`, following the structure of `app/`. Unit tests do not access the database (`factory()->make()`).
14. Requests — `$this->actingAs($user)->get()/post()` without the `Accept` header: JSON errors must come back even so. A guest after `actingAs` — `$this->app->make('auth')->forgetGuards()`.
15. Check both the response (`assertJsonPath`) and the database state (`refresh()`, `assertSoftDeleted`). Prefer `assertSame`. For 403/404 — the status and `message`, not the exact body.
16. In new endpoints a foreign object gives 404. Existing ones differ: `dialogs/…` and `messages/send|delete` — 403, `messages/chunk` — 404, `messages/search` — 200 with empty `data`. Check against the code.
17. PHPStan level 9 and PHP-CS-Fixer apply to tests too; `@phpstan-ignore` is prohibited.

### Commands and environment
18. PHP and `vendor/bin` exist only in the `app` service: `make …` or `docker-compose exec -T -e XDEBUG_MODE=off app …`. Do not run them on the host.
19. Do not run `make` or `docker-compose` from `.worktrees/*`: the containers see the code of the main working tree, so `make test` there will not check the worktree branch.
20. A "no such column/table" error after a new migration → `make test-db-install`. Do not run two test processes at the same time: the database and indexes are shared.
21. `elasticsearch:createIndex`, `migrate:fresh`, `db:seed` are prohibited on the working database; `e2e:reset` — only in `app-e2e`.
22. Frontend tests and Playwright scenarios live in `../social-frontend` — out of scope.
23. If a test reveals a bug in `app/`, do not adjust the expectation to fit it: describe the bug in the summary; php-developer fixes the application code.

## Naming
- Class: `XxxTest`, the file name matches the class name
- Method: `test` + the scenario in camelCase: `testForeignDialog`, `testNotFound`, `testLoginOfDeletedUser`

## Verification

```bash
# a single file
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php
# a single test
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter testForeignDialog
# the whole suite
make test
# final check before handing over: lint + test + openapi-check
make check
```

`make test` takes no arguments. `--filter ProfileTest` matches two classes (`Tests\Feature` and `Tests\Feature\Api`) — specify the file path.

If tests fail, fix them (at most 2 iterations). If the containers are not running, say so in the summary.

## Output format

Path: `tests/Feature/Api/XxxTest.php` (endpoint), `tests/Feature/XxxTest.php` (Elasticsearch, commands), `tests/Unit/<path as in app/>/XxxTest.php` (pure logic)
A finished test file.

## Output

**IMPORTANT:** FIRST write the tests to files with the Write tool, THEN return the summary.
If the files are not written, the work is lost on a crash.

1. **FIRST OF ALL** write the tests to files
2. If the pipeline specified a report file (`.claude/output/plans/{task-slug}-tests-php.md`), write there the list of tests and the run result
3. Then return ONLY a short summary (5-10 lines):
   - List of test files
   - Number of test cases
   - Coverage (classes/methods)
   - Test run result
