---
name: "storage"
description: "Patterns for working with data storage: database, cache, queues, search index"
user-invocable: false
---

# Skill: Storage — social

## Primary Database

- Type: PostgreSQL 19
- ORM/Driver: Eloquent (`pdo_pgsql`)
- Config: `config/database.php`
- Environments: working (database from `.env`, index `messages`, queue `rabbitmq`), PHPUnit (`social_test`, `messages_test`, bucket `social-avatars-test`, `sync`), e2e (`social_e2e`, `messages_e2e`, bucket `social-avatars-e2e`, Redis 10–12, `sync`)

## Tables

| Table | Columns |
|---------|---------|
| `users` | id, first_name, last_name, email UNIQUE, password, avatar, date_of_birth?, about?, visibility_mode (0 invisible, 1 private, 2 visible), deleted_at?, remember_token?, created_at, updated_at |
| `dialogs` | id, owner_id → users, partner_id → users, partner_dialog_id? → dialogs (ON DELETE SET NULL), deleted_at?, created_at, updated_at (= time of the last message); UNIQUE(owner_id, partner_id) |
| `messages` | id, dialog_id → dialogs, owner_id → users, partner_id → users, type (bool), text, read_at?, deleted_at?, created_at, updated_at |
| `queue_messages` | id, queue, body (base64 of the serialized job), body_hash (sha256), status (`available`, `in_progress`, `attempted`, `success`, `failed`), attempts, available_at, last_error?, created_at, updated_at; partial UNIQUE(queue, body_hash) for the three unfinished statuses |
| `failed_jobs` | id, uuid UNIQUE, connection, queue, payload, exception, failed_at |

`created_at`/`updated_at` of the three main tables are NOT NULL **without a default**.

## Mirror model

**Each participant has their own copy of the dialog and of every message.**
- Dialogs A→B and B→A reference each other through `partner_dialog_id`; until the partner has been written to, the second copy may not exist (`null`).
- One sent message is two rows: `Message::OUTGOING = true` for the sender, `INCOMING = false` for the recipient. There is no link between them.
- `messages.owner_id/partner_id` duplicate the dialog's values; the database does not check consistency.
- Deletion affects only the owner's copy.
- UNIQUE also applies to soft-deleted rows: a deleted dialog is restored.
- There are no cascades: physically delete messages → dialogs → users.

## Models

- `HasFactory`, `SoftDeletes`; there are no `casts`, scopes, events or observers. `Dialog` and `Message` use `TimestampsFormat` (`Y-m-d H:i:s`).
- `deleted_at` is not in `$fillable`; `password` is not in `$hidden` — expose only through a Resource.
- `date_of_birth` is a `Y-m-d` string, not Carbon: a `date` cast will break `Resources\User`.
- The application does not fill `read_at`.
- `@property` for columns is maintained manually.
- `CustomUserProvider` removes `SoftDeletingScope` at login.

## Repositories and queries

`app/Repositories/{Dialog,Message,QueueMessage,User}/*Repository{,Interface}.php`, `bind` in `RepositoriesServiceProvider`. Add a new method to both the interface and the implementation. Simple selects also exist in controllers, services, the event, the channel and commands.

- Start with `Model::query()` / `Model::withTrashed()`, with an explicit `select([...])` in lists. **Add a new column needed in the response to every such `select`** (`DialogRepository::chunk`: the main query, `owner`, `partner`, `latestMessage`; `MessageRepository::chunk`, `searchInDialog`).
- The partner is always loaded including deleted ones:
  ```php
  'partner' => fn(BelongsTo $b) => $b->select([...])->withoutGlobalScope(SoftDeletingScope::class)
  ```
- Pagination — `limit(CHUNK_SIZE = 20)->offset($offset)`; order `updated_at DESC, id DESC` (dialogs), `created_at DESC, id DESC` (messages).
- Bulk and "quiet" updates — `DB::table(new Message()->getTable())` (no events and no automatic `updated_at`).
- `dialogs.updated_at` is recalculated by `DialogRepository::updateUpdatedAt()`.
- The controller opens transactions; there are no locks (`lockForUpdate`, `Cache::lock`).
- Raw SQL — only `ALTER SEQUENCE` in `E2e\Reset`.
- N+1: only explicit `with([...])`; `preventLazyLoading()` is not enabled.

## Migrations

- Format: Blueprint DSL, a **named** class (not anonymous), `declare(strict_types=1)`, `up(): void`, `down(): void`
- Directory: `database/migrations/`, name `YYYY_MM_DD_HHMMSS_<snake_case>.php`
- Commands:
  - Create: a new file via Write (the generator in the container would create the file as root)
  - Apply to the test database: `make test-db-install`
  - Apply to the working database: `docker-compose exec -T -e XDEBUG_MODE=off app php artisan migrate` — **only with the user's consent**
  - Roll back the working database: `docker-compose exec -T -e XDEBUG_MODE=off app php artisan migrate:rollback` — only with the user's consent
  - Status: `docker-compose exec -T -e XDEBUG_MODE=off app php artisan migrate:status`
- Applied migrations are not edited: the edit will not reach existing databases. (There is a precedent — indexes were added to `init.php`; old databases may not have them.)
- A data migration example is `2026_12_29_180000_users_avatar_to_path.php`. There are no `Schema::table` migrations yet.

## Column types

| Purpose | Type | Example |
|------------|-----|--------|
| PK | `bigIncrements` | `id` |
| FK | `unsignedBigInteger` | `owner_id` |
| Short string | `string` | `first_name` |
| Text | `text` / `longText` | `about`, `messages.text` |
| Flag | `boolean` | `messages.type` |
| Enumeration | `unsignedSmallInteger` + class constants | `visibility_mode` |
| Date | `date` | `date_of_birth` |
| Time | `dateTime` (without time zone) | `read_at`, `deleted_at` |

## Indexes

- PostgreSQL does not create an index for an FK: write it explicitly (with a comment saying so). An FK that comes first in a composite UNIQUE does not get a separate index.
- Laravel generates the index names.
- `down()` drops tables in reverse dependency order, using `dropIfExists`.
- There are no composite indexes for list sorting; check whether they are needed with `EXPLAIN` on a realistic data volume.

## Cache

- Type: Redis (`predis` client)
- Config: `config/{database,cache,session}.php`
- Databases: `default` 0, `cache` 1, `session` 2; sessions last 120 minutes
- Cache prefix: `CACHE_PREFIX` or `<app_name>_cache`
- Patterns: **there is no application-level caching** (`Cache::` — only `flush()` in `e2e:reset`); the cache serves rate limits and the `ShouldBeUnique` lock

## Queue

- Type: RabbitMQ (`vladimir-yuldashev/laravel-queue-rabbitmq`)
- Config: `config/queue.php`; without `QUEUE_CONNECTION` — `sync`
- Worker: the `queue` service, `--queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`. **Add a new queue here**, otherwise nothing reads it.

| Job | Queue | Retries |
|---------|---------|---------|
| `MessageAddToIndex` (`ShouldBeUnique` by id) | `messageAddToIndex` | `$tries=5`, `$backoff=5` |
| `MessagesDeleteFromIndex` | `messagesDeleteFromIndex` | `$tries=5`, `$backoff=5` |
| `MessageSent` (broadcast) | `default` | the worker's `--tries=3` |

```php
// EnqueueService, inside the transaction that writes the data
$this->enqueueService->enqueue(new MessageAddToIndex($message), 'messageAddToIndex');
$this->enqueueService->enqueue(new BroadcastEvent(new MessageSent($dialog, $partnerMessage)), 'default');
```

**Everything goes through `EnqueueService::enqueue()`, not `dispatch()` or `event()`:**
- The job is written to `queue_messages` in the same transaction. After the commit `PublishService` publishes it at once, and the command `queueMessages:publish` (every minute, the `scheduler` service) repeats failed attempts: 5 in total, pauses of 1, 2, 5 and 30 minutes, then `failed` and `Log::error`. Settings — `queue.messages` in `config/queue.php`.
- A job is `success` when RabbitMQ has confirmed it (`BrokerQueue`); on `sync` — when it has been executed. A failure does not reach the client: look at `last_error`.
- If the broker is unavailable, only the message that ran into it loses an attempt, the rest wait for the next run.
- A job equal to an unfinished one (same queue and body) is dropped, so do not use it for jobs like "recalculate X".
- Delivery is at least once: a job must be safe to repeat and to run late. Create it with `new`, a dispatched `ShouldBeUnique` job has a random lock owner and is never equal to another one.
- Renaming a job class or its properties breaks the messages that are still waiting, and `failed` ones for up to 30 days.
- `php artisan queueMessages:requeue` returns `failed` messages. `model:prune` deletes finished ones after 30 days; until then `body` contains the text of private messages.
- Query unfinished messages by exactly `QueueMessage::UNFINISHED`, otherwise the partial index is not used.

If RabbitMQ does not answer within 3 seconds (`channel_rpc_timeout`), the worker exits as on a lost connection and docker starts it again (`AppServiceProvider::boot()`).

`failed()` of a job writes to the log. After editing job code — `docker-compose restart queue reverb`. `rabbitmq` has no volume: recreating it loses the jobs.

## Elasticsearch

- The client and `MessageIndex` are singletons in `ElasticsearchServiceProvider`; config `config/elasticsearch.php`
- Index: `ELASTICSEARCH_MESSAGES_INDEX` (default `messages`), `_id` = `messages.id`
- Mapping `MessageIndex::PROPERTIES`: `text` (`standard` analyzer, no morphology), `dialog_id` long, `created_at` date
- Indexing — only by jobs from `MessageRepository::add()/massDelete()`; there are no observers: anything created by a factory, a seeder or `Message::create()` will not get into the index
- Search: `searchInDialog()` → ids from ES → rows from PostgreSQL with an `owner_id` condition (this is the access check); `offset` ≤ 9980
- `elasticsearch:createIndex` **deletes the index** and refills it; search is incomplete while the refill is running

## Files

Avatars — SeaweedFS through the S3 API: disk `s3` (`FILESYSTEM_DRIVER=s3`), bucket `social-avatars`, keys `AWS_*`. nginx proxies `/storage/images/avatars/*` to the bucket. Moving to AWS — `docs/aws-s3.md`.

- `users.avatar` holds the path `images/avatars/<name>` or a built-in URL `/images/…`. For output — only `Avatar::getUrl()`; only `Avatar::isUploaded()` values are deleted.
- Writing — `UserRepository::save()`: upload, save the row, delete the old file in `DB::afterCommit`. After a rollback the new file stays in the bucket: harmless, unlike a lost avatar.
- The disk does not throw: `storeAs()`, `putFileAs()` and `delete()` return `false`, the reason goes to the log. Check the result of a write.
- Buckets and the anonymous read policy — `s3-init` (`deploy/docker/s3/init.sh`). The app key cannot create buckets or change the policy.
- `avatars:upload` copies the used avatars from the disk `public` to the bucket, safe to repeat.

## Factories and seeders

- `UserFactory`: `deleted_at` in 10%, random `visibility_mode`; `withAvatar()` accesses the network and writes to the default disk.
- `DialogFactory`: needs two users; `deleted_at` in 10%.
- `MessageFactory`: `dialog_id` is required; `deleted_at` in 20%.
- `DatabaseSeeder` (50 users, needs the network) does not fill the index; `E2eSeeder` — fixed data, duplicated in the frontend.

## Naming

| Element | Convention | Example |
|---------|-----------|--------|
| Tables | plural, snake_case | `dialogs` |
| Columns | snake_case | `partner_dialog_id` |
| FK | `<entity>_id` | `dialog_id` |
| Indexes | Laravel default names | not set |
| Cache keys | set by the framework | no application keys |
| Queues | camelCase by action | `messageAddToIndex` |

## Schema change checklist

1. A new migration with a working `down()`; a NOT NULL column needs a default or a backfill; an index for each FK; decide `onDelete` explicitly.
2. Model: `$fillable`, `@property`, a relation with generics.
3. Explicit `select([...])` in `DialogRepository`, `MessageRepository`, `SendService`, `MessageSent`.
4. Inserts bypassing Eloquent: `DB::table(...)` in repositories and `MessagesTableSeeder::makeMessages()`.
5. Message data — in both copies (`SendService`, and `AddMessageDialogDto` if needed).
6. If others can see the field — the `Visibility::getVisibilityRules()` rules and the Resource.
7. Factories, `E2eSeeder`, `DialogsTableSeeder`/`MessagesTableSeeder`.
8. A new table whose id is used in channel names — in `Reset::startIdsFromMillion()`.
9. A field in search: `MessageIndex` (`COLUMNS`, `PROPERTIES`, `add()`, `search()`), the `MessageIndexTest` test, index recreation — with the user's consent.
10. `make test-db-install`, `make test`.
11. `make openapi`: Scramble takes column types from the migrated working database; if the migration has not been applied to it, ask for the user's consent.
12. `make lint`; `docker-compose restart queue reverb` if jobs or models are affected.

## Prohibited on the working database

- `migrate:fresh`, `db:seed`, `elasticsearch:createIndex`, `make db-install`, `make project-install` and anything else that affects working data — only at the user's explicit request.
- `make e2e-reset` / `make e2e-up` wipe the e2e data — also only on request.
- `docker-compose down -v`, deleting volumes and `prune` — loss of the working database.
- When overriding the environment (`-e DB_DATABASE=…`), first make sure the override takes effect; do not run `config:cache` locally.

## Anti-patterns

- Editing an applied migration; `foreignId()->constrained()` at odds with the neighboring files.
- Writing a message to one copy or bypassing `SendService`.
- Accessing Elasticsearch around `MessageIndex`; `dispatch()` or `event()` instead of `EnqueueService::enqueue()`.
- A new queue without `--queue` in `docker-compose.yml`.
- `latestMessage` without `latestOfMany()` already selects all messages of the dialogs on eager loading — do not repeat this technique.
- The race on the first send (two requests create a copy of the dialog) is not handled — take it into account when changing `SendService`.
- `DeleteService` checks the owner only for non-deleted messages, while `massDelete()` updates all the ids passed in.
