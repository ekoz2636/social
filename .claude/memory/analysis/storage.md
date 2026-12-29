# Data storage: social

Static code analysis as of 2026-12-28. No connection was made to the live DB, Redis, RabbitMQ or Elasticsearch: the actual schema of the working database has not been verified.
Marks: "assumption" — a conclusion not confirmed by the code; "framework" — known Laravel behaviour, `vendor/` sources were not read.

## 1. Map

| Storage | Purpose | Where in the code |
|---|---|---|
| PostgreSQL 19 | main data: `users`, `dialogs`, `messages`, `failed_jobs` | `database/migrations/`, `app/Models/`, `app/Repositories/` |
| Redis (predis) | cache and throttle counters (DB 1), sessions (DB 2) | `config/{database,cache,session}.php` |
| RabbitMQ | queues `default`, `messageAddToIndex`, `messagesDeleteFromIndex` | `config/queue.php`, `app/Jobs/` |
| Elasticsearch 9.6 | search over message text, stores only an indexed copy | `app/Services/Elasticsearch/MessageIndex.php`, `config/elasticsearch.php` |
| S3 (SeaweedFS), disk `s3` | avatars `images/avatars/*`; `users.avatar` holds a path, the URL is built by `Avatar::getUrl()` | `app/Repositories/User/UserRepository.php`, `app/Helpers/User/Avatar.php` |

Environments (their data does not overlap):

| Environment | DB | ES index | Redis DB (default/cache/session) | Queue |
|---|---|---|---|---|
| working (`.env.example`) | `homestead` | `messages` | 0 / 1 / 2 | `rabbitmq` |
| PHPUnit (`phpunit.xml`) | `social_test` | `messages_test` | cache and sessions in `array` | `sync` |
| e2e (`app-e2e` in `docker-compose.yml`) | `social_e2e` | `messages_e2e` | 10 / 11 / 12 | `sync` |

## 2. PostgreSQL schema

There are two migrations: `2021_02_11_043643_init.php` (users, dialogs, messages) and `2021_08_25_042248_create_failed_jobs_table.php`.
`dateTime` = `timestamp(0) without time zone` (framework). `created_at`/`updated_at` in the three main tables are **NOT NULL without a default** (declared explicitly, not through `timestamps()`): an insert that bypasses Eloquent must set them itself.

### users
| Column | Type in the migration | NULL | Note |
|---|---|---|---|
| id | bigIncrements | no | PK |
| first_name, last_name | string (255) | no | |
| email | string (255) | no | UNIQUE; case-sensitive, lower case is ensured by the model mutator |
| password | string | no | bcrypt, hashed by the calling code |
| avatar | string | no | no default, see `User::fillDefaultAttributes()` |
| date_of_birth | date | yes | |
| about | text | yes | |
| visibility_mode | unsignedSmallInteger | no | 0 invisible, 1 private, 2 visible (`App\Helpers\User\Visibility`) |
| deleted_at | dateTime | yes | soft delete |
| remember_token | rememberToken (100) | yes | |
| created_at, updated_at | dateTime | no | |

### dialogs
| Column | Type | NULL | FK / index |
|---|---|---|---|
| id | bigIncrements | no | PK |
| owner_id | unsignedBigInteger | no | FK users.id, on delete not set; covered by UNIQUE |
| partner_id | unsignedBigInteger | no | FK users.id, on delete not set; INDEX |
| partner_dialog_id | unsignedBigInteger | yes | FK dialogs.id **ON DELETE SET NULL**; INDEX |
| deleted_at | dateTime | yes | soft delete |
| created_at, updated_at | dateTime | no | `updated_at` = time of the last message, the list is sorted by it |

UNIQUE(`owner_id`, `partner_id`) also applies to soft-deleted rows: a deleted dialog must be restored, not created again.

### messages
| Column | Type | NULL | FK / index |
|---|---|---|---|
| id | bigIncrements | no | PK |
| dialog_id | unsignedBigInteger | no | FK dialogs.id, on delete not set; INDEX |
| owner_id | unsignedBigInteger | no | FK users.id, on delete not set; INDEX |
| partner_id | unsignedBigInteger | no | FK users.id, on delete not set; INDEX |
| type | boolean | no | `Message::INCOMING=false`, `Message::OUTGOING=true` |
| text | longText (in PostgreSQL `text`) | no | |
| read_at | dateTime | yes | the application writes only `null`, see section 9 |
| deleted_at | dateTime | yes | soft delete |
| created_at, updated_at | dateTime | no | |

### failed_jobs
`id` PK; `uuid` string UNIQUE; `connection`, `queue` text; `payload`, `exception` longText; `failed_at` timestamp default current. There is no model.

### Relations and denormalization
```
users 1──* dialogs.owner_id        users 1──* messages.owner_id
users 1──* dialogs.partner_id      users 1──* messages.partner_id
dialogs 1──* messages.dialog_id
dialogs 0..1──0..1 dialogs.partner_dialog_id   (mutual references of the two copies)
```
The main invariant: **each participant has their own copy of the dialog and their own copy of every message.**
- Dialog A→B (`owner=A, partner=B`) and dialog B→A reference each other through `partner_dialog_id`. Until the partner has been written to, the second copy may not exist (`partner_dialog_id = null`).
- One sent message is two `messages` rows: OUTGOING in the sender's dialog, INCOMING in the recipient's dialog. There is **no** reference between these rows.
- `messages.owner_id/partner_id` duplicate values from `dialogs`; the DB does not check their consistency.
- Deleting a dialog or message affects only the owner's copy.

There are no cascades, so physical deletion goes in the order messages → dialogs → users (this is how `tearDown()` in `tests/Feature/MessagesTest.php` works).

## 3. Eloquent models

All three are in `app/Models/`, table names are standard (`$table` is not set), all have `HasFactory` and `SoftDeletes`. **None has `casts`, local/global scopes, events, observers.** `$timestamps = true` is set explicitly in Dialog and Message.

| Model | fillable | Relations | Other |
|---|---|---|---|
| `User` | first_name, last_name, email, avatar, date_of_birth, about, visibility_mode, password | `dialogs()` HasMany(owner_id), `messages()` HasMany(owner_id) | hidden: only `remember_token`; mutator `setEmailAttribute` (`mb_strtolower`); `fillDefaultAttributes()`, `isCurrent()`; `Notifiable`; implements `Authenticatable`, extends `Model` |
| `Dialog` | owner_id, partner_id, partner_dialog_id, created_at, updated_at | `owner()`, `partner()` BelongsTo User; `messages()` HasMany; `latestMessage()` HasOne with `orderByDesc(created_at, id)` | `TimestampsFormat`; `getChannelName()` → `dialog.{min}.{max}` or null |
| `Message` | dialog_id, owner_id, partner_id, text, type, created_at, updated_at, read_at | `owner()`, `partner()` BelongsTo User; `dialog()` BelongsTo | `TimestampsFormat`; constants INCOMING/OUTGOING |

- `app/Traits/TimestampsFormat.php` (Dialog, Message; **not** User) sets the format `Y-m-d H:i:s` and overrides `fromDateTime()`.
- There is no relation for `partner_dialog_id`: the second copy is fetched by id.
- Authentication: `config/auth.php` → `App\Providers\CustomUserProvider` removes `SoftDeletingScope`, so a deleted user can log in; from there the `deleted` middleware restricts them.

### Match with the migrations
- All migration columns are described in `@property`, except `users.remember_token`. The PHPDoc is maintained by hand (PHPStan level 9 + Larastan).
- `deleted_at` is not in fillable on any model. `new Dialog(['deleted_at' => …])` in ordinary code will silently lose the value. In `DialogsTableSeeder` it works only because `db:seed` and factories run unguarded (framework).
- `date_of_birth` in the model is `string|null` in the format `Y-m-d`, not Carbon: `App\Http\Resources\User` parses it through `Carbon::createFromFormat`. Adding a `date` cast will break this code.
- `read_at` is described as `Carbon|null`, but there is no cast: a non-empty value will come as a string.
- `password` is not in `$hidden`; the model is exposed only through `app/Http/Resources/`.

## 4. Where and how queries are written

The main place is the repositories with interfaces `app/Repositories/{Dialog,Message,User}/*Repository{,Interface}.php`, bound in `app/Providers/RepositoriesServiceProvider.php` (`bind`). A new method is added to both the interface and the implementation.

The boundary is not strict. Simple selections also exist outside the repositories:
- controllers: `DialogsController` (owner check, `show`), `MessagesController::getPartner`, `ProfileController::show`;
- services: `SendService`, `DeleteService` (owner check), `RegisterService` (`$user->save()`);
- `app/Events/MessageSent.php`, `app/Broadcasting/DialogChannel.php`, artisan commands.

### Recurring techniques
- Start with `Model::query()` or `Model::withTrashed()`; explicit `select([...])` in lists. **A new column needed in the response must be added to every such `select`** (DialogRepository::chunk — the main query, `owner`, `partner`, `latestMessage`; MessageRepository::chunk and searchInDialog).
- The partner is always loaded including deleted ones: `'partner' => fn(BelongsTo $b) => $b->select([...'deleted_at'])->withoutGlobalScope(SoftDeletingScope::class)`. Without this, `partner` will be null for a dialog with a deleted partner.
- `owner` is loaded without removing the scope: the owner is the current user.
- Pagination is `limit(CHUNK_SIZE = 20)->offset($offset)`, not `paginate()`. The order is stable thanks to a second sort by `id`: dialogs `updated_at DESC, id DESC`, messages `created_at DESC, id DESC`.
- Mass and "quiet" updates — `DB::table(new Model()->getTable())`: they do not change `updated_at` automatically and do not fire events. Used in `DialogRepository::create/updateUpdatedAt`, `MessageRepository::massDelete`. `massDelete` sets `deleted_at` itself and does not touch `updated_at`.
- After messages are sent or deleted, `dialogs.updated_at` is recalculated by `DialogRepository::updateUpdatedAt()` (without a date — from `latestMessage`, otherwise the dialog's `created_at`).

### Transactions
- Opened in the controller, not in the service or repository: `MessagesController::send/delete`, `ProfileController::editSave/changePassword/settingsSave`.
- The `MessageSent` event is dispatched after the transaction; the ES jobs — inside it, but with `->afterCommit()`.
- There are no locks (`lockForUpdate`, `sharedLock`, `Cache::lock`) in the code.
- Without a transaction: `profile/delete`, `profile/restore`, `dialogs/delete`, `dialogs/restore`, registration (one record each).

### Raw SQL
The only place is `app/Console/Commands/E2e/Reset.php`: `ALTER SEQUENCE {table}_id_seq RESTART WITH 1000000` for `users`, `dialogs`, `messages`. `DB::raw`, `whereRaw`, `selectRaw` are not used.

### N+1
The only protection is an explicit `with([...])` in the repositories. `Model::preventLazyLoading()` is not enabled (`AppServiceProvider` is empty), so nothing will reveal an extra query.

## 5. Migration conventions

- File name: `YYYY_MM_DD_HHMMSS_<snake_case>.php`; `declare(strict_types=1)`; a **named class** (`class CreateFailedJobsTable extends Migration`), not an anonymous one; `up(): void` and `down(): void`.
- Tables — plural, snake_case. FK: `unsignedBigInteger` + a separate `foreign()->references()->on()`, not `foreignId()->constrained()`.
- Index names are not set (Laravel generates them). An index for each FK is written explicitly, with a comment that PostgreSQL does not create it itself; an FK that comes first in a composite UNIQUE does not get a separate index.
- `down()` drops tables in reverse dependency order, through `dropIfExists`.
- There are no data migrations and no migrations that change existing tables (`Schema::table`) — the project has no example for them.
- **Precedent of editing an applied migration:** commit `386cabc` (2026-12-25) added five indexes directly to `init.php` (`dialogs.partner_id`, `dialogs.partner_dialog_id`, `messages.dialog_id/owner_id/partner_id`). A database where `init` was run earlier may lack these indexes (not verified). New changes need a new migration: an edit to the old one will not reach existing databases.

## 6. Factories and seeders

| File | What it creates | Pitfalls |
|---|---|---|
| `UserFactory` | a user, password `000000`, random `visibility_mode` 0–2 | `deleted_at` is filled with a 10% probability; the `withAvatar()` state downloads a picture (needs network) and puts it into `Storage` |
| `DialogFactory` | a dialog of two random existing users, `partner_dialog_id = null` | throws an exception if there are fewer than two users; `deleted_at` in 10% of cases; may violate UNIQUE(owner, partner) if the pair is not specified |
| `MessageFactory` | a message | **no `dialog_id`** — it must be passed; owner and partner are by default the same first user; `deleted_at` in 20% of cases |

That is why tests always pass `'deleted_at' => null`, `owner_id`, `partner_id`, `dialog_id` explicitly, and the mutual `partner_dialog_id` are set by hand after both copies are created.

Seeders:
- `DatabaseSeeder` → `UsersTableSeeder` (50 users `withAvatar`, needs network) → `DialogsTableSeeder` (pairs of dialogs in `DB::transaction`) → `MessagesTableSeeder` (0–100 messages per pair, inserted through `DB::table('messages')->insert`). They do not fill the ES index: `make db-install` runs `elasticsearch:createIndex` after them.
- `E2eSeeder` — fixed Playwright data; names and texts are duplicated in `social-frontend/e2e/fixtures.ts`. Run through `e2e:reset`, not from `DatabaseSeeder`.
- `e2e:reset` (`app/Console/Commands/E2e/Reset.php`) performs `Cache::flush`, `migrate:fresh`, a sequence shift, the seeder and index recreation. It refuses to run if the config does not match e2e (`REQUIRED_CONFIG`).

## 7. Redis and RabbitMQ

### Redis
- Client `predis`, connections `default` (DB `REDIS_DB`, 0), `cache` (`REDIS_CACHE_DB`, 1), `session` (`REDIS_SESSION_DB`, 2). There is no common key prefix (`redis.options.prefix`).
- Cache: store `redis` → connection `cache`, prefix `CACHE_PREFIX` or `{app_name}_cache`. Sessions: driver `redis`, connection `session`, 120 minutes.
- There is **no** application-level data caching: `Cache::` occurs only as `Cache::flush()` in `e2e:reset`. The cache serves the request limits (`RouteServiceProvider`: `api` 300/min, `auth` 10/min) and the `ShouldBeUnique` lock of the `MessageAddToIndex` job (framework). There is nothing to invalidate when the schema changes.

### RabbitMQ
- Driver `vladimir-yuldashev/laravel-queue-rabbitmq`, connection `rabbitmq` in `config/queue.php`, default queue `RABBITMQ_QUEUE=default`. If `QUEUE_CONNECTION` is not set, `sync` is used.
- The worker is the `queue` service: `queue:work --queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`. **A new queue must be added to this command**, otherwise nobody reads it. After PHP edits the worker must be restarted.
- The `rabbitmq` container has no volume: recreating it loses unfinished jobs.

| Job | Queue | Retries | Note |
|---|---|---|---|
| `App\Jobs\MessageAddToIndex` | `messageAddToIndex` | `$tries=5`, `$backoff=5` | `ShouldBeUnique` by message id; `failed()` writes to the log |
| `App\Jobs\MessagesDeleteFromIndex` | `messagesDeleteFromIndex` | `$tries=5`, `$backoff=5` | receives an array of ids; `failed()` writes to the log |
| `App\Events\MessageSent` (broadcast) | `default` | the worker's `--tries=3` | `ShouldBroadcast` |

- The job's `$tries` takes precedence over the worker's `--tries` (framework). The queue name and `afterCommit()` are set at the dispatch site (`MessageRepository`), not in the job class.
- Failed jobs: driver `database-uuids`, table `failed_jobs`.

## 8. Elasticsearch

- Client: the official `elasticsearch/elasticsearch`, a singleton in `app/Providers/ElasticsearchServiceProvider.php`; host `ELASTICSEARCH_HOST`, `retries = 1`.
- Index name: `config('elasticsearch.indices.messages')` ← `ELASTICSEARCH_MESSAGES_INDEX`, `messages` by default; passed to the `MessageIndex` constructor. There is no other access to the index in `app/`.
- Mapping (`MessageIndex::PROPERTIES`): `text` — `text` with the `standard` analyzer (no morphology, Russian word forms are not reduced); `dialog_id` — `long`; `created_at` — `date`. Shard settings and aliases are not set. The document `_id` = `messages.id`.

**Creation:** `php artisan elasticsearch:createIndex` → `MessageIndex::recreate()` **deletes the index** and creates an empty one, then loads non-deleted messages through `chunkById(1000)` with `select(MessageIndex::COLUMNS)` and calls `refresh()`. While loading is in progress, search is incomplete.

**Indexing:** only through jobs from `MessageRepository::add()` and `massDelete()`. There are no observers: messages created by a factory, a seeder or `Message::create()` do not get into the index. `_bulk` errors are turned into `RuntimeException`, and the job is retried.

**Search:** `MessageRepository::searchInDialog()` → `MessageIndex::search()`: `match` on `text` + a `dialog_id` filter, sorted by `created_at`, `_source: false`. Ids are returned, rows are read from PostgreSQL with the condition `owner_id = current user` (this is the access check). `offset` is limited to 9980 in `SearchRequest` because of the 10,000-result window.

Deleting a dialog does not change the index. The application has no editing of message text, so there is no document update either (but `add()` with the same id will overwrite it).

## 9. Findings and risks (from reading the code)

1. **`latestMessage` without `latestOfMany()`/`limit`.** With eager loading in `DialogRepository::chunk()` the query selects all messages of up to 20 dialogs, while one per dialog ends up in the model (framework). On long conversations this is expensive.
2. **No composite indexes for sorting:** the dialog list (`owner_id`, `updated_at`, `id`) and messages (`dialog_id`, `created_at`, `id`) rely on single-column indexes. Whether they are needed — check with `EXPLAIN` on a real volume.
3. **Race on the first send.** Two simultaneous first messages will both see `partner_dialog_id = null` and try to create the dialog copy; the second insert will hit UNIQUE(owner_id, partner_id). There is no lock and no error handling.
4. **The search sort parameter** is applied only in ES: `searchInDialog()` always returns rows in descending order. The parameter name differs: `$sort` in the interface, `$sortCode` in the implementation. The controller does not pass it.
5. **`DeleteService`** checks the owner only for non-deleted messages, while `massDelete()` updates all the passed ids. An already deleted message from someone else's dialog will pass the check along with one's own, and its `deleted_at` will be overwritten.
6. **`read_at` is not used:** the application never marks a message as read, only `MessagesTableSeeder` creates non-empty values.
7. **There are no `password_resets`, `jobs`, `sessions`, `cache` tables**, although they are named in `config/`. Password reset or a switch to the `database` driver will require a migration.

## 10. Checklist: how to change the schema

**Migration**
1. A new file in `database/migrations/` in the style of section 5; do not edit `init.php`. A working `down()`.
2. A NOT NULL column in an existing table needs a default or a backfill: the tables contain data.
3. An index for each new FK; decide on `onDelete` explicitly (currently it is not set almost anywhere).

**Code**
4. Model: `$fillable`, `@property`, if needed a relation with PHPDoc generics (`@return BelongsTo<User, $this>`).
5. Explicit `select([...])` in `DialogRepository`, `MessageRepository`, `SendService`, `MessageSent`.
6. Inserts and updates that bypass Eloquent: `DB::table(...)` in the repositories and `MessagesTableSeeder::makeMessages()`.
7. For message data — **both copies**: `SendService::send()` calls `add()` twice; extend `AddMessageDialogDto` if needed.
8. If the field is visible to other users — the `Visibility::getVisibilityRules()` rules; responses — in `app/Http/Resources/`.

**Factories and seeders**
9. `database/factories/*`, `E2eSeeder` (NOT NULL fields are mandatory), `DialogsTableSeeder`/`MessagesTableSeeder`.
10. A new table with a bigint id whose ids end up in Reverb channel names — add it to the list in `Reset::startIdsFromMillion()`.

**Elasticsearch** (if the field takes part in search)
11. Change consistently in `MessageIndex`: `COLUMNS` (the command's select), `PROPERTIES` (mapping), the document body in `add()`, the query in `search()`.
12. An existing index will not update itself: `elasticsearch:createIndex` is needed. On working data — only with the user's consent.
13. Extend `tests/Feature/MessageIndexTest.php` (it creates its own index `message_index_test`).

**Verification**
14. `make test-db-install` — applies new migrations to `social_test` and recreates `messages_test`; the readme requires running it after migrations are added.
15. `make test`. `RefreshDatabase` is not used in the project: a test itself deletes the rows it created (`forceDelete()` in `tearDown()`, order messages → dialogs → users) and the index documents.
16. `make openapi` and commit `docs/openapi.json`: Scramble takes column types **from the migrated DB**, CI compares the file. Locally this is the working database, so the migration must be applied to it.
17. `make lint`; restart `queue` if jobs or models are affected.

**Prohibited**
- On the working database, `migrate:fresh`, `db:seed`, `elasticsearch:createIndex` must not be run (`docs/react-migration.md`, section 1).
- When overriding the environment (`-e DB_DATABASE=…`), first make sure that the override takes effect. `tests/TestCase.php` stops the tests if the database is not `social_test` or the index is not `messages_test`.
