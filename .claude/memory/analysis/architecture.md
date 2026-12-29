# Backend architecture: social

Static code analysis (nothing was run). Everything below was verified by reading files; anything unverified is marked "assumption". The REST contract, DB schema, tests and docker/CI are covered here only as far as needed for the relations between classes.

## 1. Overview

- A Laravel 13 monolith, **JSON API only**: `/api/*`, channel authorization `/broadcasting/auth`, Scramble documentation `/docs/api`. There are no Blade pages and no `routes/web.php`, the interface is the SPA in `../social-frontend`.
- **Old-style** application skeleton (before Laravel 11): `app/Http/Kernel.php`, `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, providers in `config/app.php`. `bootstrap/app.php` creates `Application` manually and binds the kernels. There is **no** `bootstrap/providers.php`; `Application::configure()->withMiddleware()` is not used.
- Split by technical layers, and by entity inside a layer: `User`, `Dialog`, `Message`. There are no modules or bounded contexts.
- Domain model: a dialog is stored as **two mirror records** of `Dialog` (one per participant, linked through `partner_dialog_id`), a message as two records of `Message` (`OUTGOING = true` for the sender, `INCOMING = false` for the receiver). Every record has an `owner_id` — all access control rests on it.

## 2. Map of `app/`

| Directory | Purpose | Files |
|---|---|---|
| `Http/Controllers/Api` | All controllers. Base `BaseApiController` (method `currentUser(): User`) | `AuthController`, `DialogsController`, `MessagesController`, `ProfileController` |
| `Http/Requests/{User,Message}` | FormRequest: rules and typed getters (`getDialogId()`, `getText()`) | 9 classes and the trait `User/HasDateOfBirth` |
| `Http/Resources` | JSON representations, flat directory; base `AbstractResource` | `User`, `Partner`, `Owner`, `Dialog`, `DialogDetails`, `Message`, `MessageSent`, `EmptyResource` |
| `Http/Middleware` | Only `DenyDeleted` is custom in substance, the rest extend framework classes | 6 |
| `Services/{Message,User}` | Scenarios: `SendService`, `DeleteService`, `RegisterService` | 3 |
| `Services/Elasticsearch` | `MessageIndex` — the only wrapper of the Elasticsearch client | 1 |
| `Repositories/{User,Dialog,Message}` | An "interface + Eloquent implementation" pair per entity | 6 |
| `Dto/{User,Dialog}` | `SaveDto`, `SettingsSaveDto`, `AddMessageDialogDto` | 3 |
| `Models` | `User`, `Dialog`, `Message`: relations, `$fillable`, PHPDoc properties, a little behavior | 3 |
| `Helpers/User` | Domain rules: `Visibility`, `Avatar`, `DateOfBirth` | 3 |
| `Jobs` | Index synchronization: `MessageAddToIndex`, `MessagesDeleteFromIndex` | 2 |
| `Events`, `Broadcasting` | `MessageSent` (broadcast), `DialogChannel` (channel access) | 2 |
| `Rules` | `MatchCurrentPassword`, `NotMatchCurrentPassword` | 2 |
| `Console/Commands` | `Elasticsearch/CreateIndex`, `E2e/Reset` | 2 |
| `Utils` | Utilities without domain logic: `Email`, `Randomize`, `Logstash/Logger`, `Faker/Provider/PicsumImage` | 4 |
| `Traits` | `TimestampsFormat` (date format of the `Dialog` and `Message` models) | 1 |
| `Providers` | See section 4 | 8 |

There are no directories `Policies`, `Listeners`, `Observers`, `Actions`, `Enums`, `Notifications`, `Contracts`, and no custom exception classes.

## 3. Layers and the request path

```
nginx → public/index.php → App\Http\Kernel (global middleware)
  → group 'api': EncryptCookies, AddQueuedCookies, StartSession, VerifyCsrfToken, throttle:api, bindings
  → routes/api.php: 'auth' → 'deleted' (DenyDeleted)
  → FormRequest (validation, getters)
  → Controller (Api\*)  ── transaction boundary: DB::transaction
      ├─► Service (SendService, DeleteService, RegisterService)
      │     └─► RepositoryInterface ─► Eloquent model / DB::table
      ├─► RepositoryInterface directly (simple CRUD: ProfileController, DialogsController)
      └─► Model::query() directly (reads, owner check)
             MessageRepository ─► MessageIndex (search, synchronous)
                               └► dispatch(Job)->afterCommit() ─► RabbitMQ ─► MessageIndex ─► Elasticsearch
  → event(MessageSent) after the transaction ─► queue default ─► Reverb
  → JsonResource (AbstractResource) → JSON
```

### Where the logic lives

- **Services** — scenarios that touch several entities or repositories. `SendService::send(int $userId, int $dialogId, string $text): Message` checks the owner, creates the mirror dialog if it is missing, writes two copies of the message and updates `updated_at` of both dialogs. There is one method, public, named with a verb.
- **Repositories** — queries and writes. `MessageRepository` also queues indexing: `add()` and `massDelete()` call `dispatch(...)`. `UserRepository` also works with avatar files through `Storage`.
- **Controllers** are thin, but they hold: transactions, sending the event, the owner check in `DialogsController`, applying `Visibility` before the resource.
- **Models**: relations and minor behavior — `Dialog::getChannelName()`, `User::isCurrent()`, `User::fillDefaultAttributes()`, the mutator `setEmailAttribute()` (lower case: PostgreSQL compares strings case-sensitively).
- **Helpers\User\Visibility** — privacy rules. `new Visibility($user)->getUser()` hides fields of someone else's profile and **changes the passed model in place**: after the call it must not be saved.

### Transactions

The boundary is set by the controller, not by the service or the repository:

```php
$message = DB::transaction(fn() => $this->sendService->send($user->id, $request->getDialogId(), $request->getText()));
// read after sending: SendService creates the partner dialog if it did not exist
event(new MessageSent(Dialog::query()->findOrFail($request->getDialogId())));
```

This is done in `MessagesController::{send,delete}` and `ProfileController::{editSave,changePassword,settingsSave}`. Without an explicit transaction: `DialogsController::{delete,restore}`, `ProfileController::{delete,restore}`, registration (single writes). Jobs are queued with `->afterCommit()`, the event is sent after the transaction.

### Actual dependencies (by `use App\...`)

| Layer | Uses |
|---|---|
| Controllers | Requests, Resources, Dto, Services, Repositories interfaces, Models, Helpers, Events |
| Services\Message | Repositories interfaces, Dto, Models |
| Services\User\RegisterService | `RegisterRequest`, `Helpers\User\DateOfBirth`, `User` (without a repository) |
| Services\Elasticsearch\MessageIndex | `Message`, the Elastic client |
| Repositories | Models, Dto, Helpers (`Avatar`), Jobs, `MessageIndex` |
| Jobs | `MessageIndex`, `Message` |
| Dto\User | its own FormRequest (`createFromRequest`), `DateOfBirth` |
| Events\MessageSent | `Http\Resources\MessageSent`, `Dialog`, `Message` |
| Resources | Models, Helpers, `Utils\Email`, other Resources |
| Models | Traits, `Helpers\User\{Avatar,Visibility}` |
| Helpers\User\Visibility | `User` (mutual dependency with the model) |

What never occurs in `app/`: a service or repository that depends on a controller; a repository that depends on a FormRequest or Resource; a model that calls a service, repository or job; a concrete repository class outside `RepositoriesServiceProvider`; `Elastic\Elasticsearch\Client` outside `ElasticsearchServiceProvider` and `MessageIndex`.

## 4. DI and providers

Registration is the `providers` array in `config/app.php` (`ServiceProvider::defaultProviders()->merge([...])`).

| Provider | What it does |
|---|---|
| `RepositoriesServiceProvider` | `bind` of the three repository interfaces to implementations (not singleton) |
| `ElasticsearchServiceProvider` | `singleton` for `Client` (hosts, retries from the config) and `MessageIndex` (client + index name `elasticsearch.indices.messages`) |
| `AuthServiceProvider` | `Auth::provider('CustomUserProvider', ...)`; `$policies` is empty |
| `RouteServiceProvider` | the `api` group with the prefix `api`; limits `api` (300/min per user or IP) and `auth` (10/min per email + IP) |
| `BroadcastServiceProvider` | `Broadcast::routes()` and `routes/channels.php` |
| `EventServiceProvider` | only the standard `Registered` → `SendEmailVerificationNotification` |
| `AppServiceProvider` | empty |
| `CustomUserProvider` | **not a service provider**, but a subclass of `EloquentUserProvider`: it also finds soft-deleted users so that they can log in and restore their profile |

How dependencies are obtained:
- Constructor: `DialogsController`, `MessagesController`, `SendService`, `DeleteService`, `MessageRepository`, `MessageIndex`.
- Method parameter: `ProfileController` (`UserRepositoryInterface $userRepository`), `AuthController::register(RegisterService)`, `handle(MessageIndex $messageIndex)` in jobs and `CreateIndex`.
- Facades — for infrastructure: `Auth`, `DB`, `Storage`, `Log`, `Cache`, `Hash`. Helpers: `dispatch()`, `event()`, `response()`, `config()`, `bcrypt()`. `app()` and `resolve()` are not called in `app/` and `routes/`.
- Repositories — always through the interface; services — through the concrete class, they have no interfaces.

Two constructor styles: `private readonly` in the signature (`MessageIndex`, `MessageRepository`) and explicit properties with assignment (controllers, `SendService`, `DeleteService`, all DTOs).

## 5. Asynchrony

### Queues (RabbitMQ)

- Connection `rabbitmq` in `config/queue.php`; `.env.example`: `QUEUE_CONNECTION=rabbitmq`, the default value in the config is `sync`. In tests (`phpunit.xml`) and in the `app-e2e` container — `sync`.
- The queue name is set at the dispatch site:

```php
dispatch(new MessageAddToIndex($message)
    ->onQueue('messageAddToIndex')
    ->afterCommit()
);
```

- The worker (`docker-compose.yml`, service `queue`) listens to an **explicit list**: `--queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`. A new queue will not be processed unless this command is edited. The worker keeps the code in memory: after PHP edits, `docker compose restart queue` is needed.
- Job template: `ShouldQueue`, `public int $tries = 5; public int $backoff = 5;`, data in private properties, the dependency in `handle()`, `failed()` writes `Log::error($exception->getMessage())`. `MessageAddToIndex` is also `ShouldBeUnique` (`uniqueId()` = message id).
- Failed jobs: `database-uuids`, table `failed_jobs`.

### Broadcasting (Reverb)

- There is one event: `App\Events\MessageSent implements ShouldBroadcast`, client-side name `message-sent`, `PrivateChannel`, the body is the public property `receiverMessage` (resource `MessageSent`). The queue is not specified, so it is `default`.
- The constructor takes the **sender's** dialog, finds the last message of the mirror dialog itself and throws `LogicException` if there is none.
- The channel name is computed only by `Dialog::getChannelName()`: `dialog.{smaller id}.{larger id}`, `null` before the first send. The `DialogDetails` resource returns the same value to the client (`channel`). Do not build the name anywhere else.
- Access: `routes/channels.php` → `App\Broadcasting\DialogChannel::join()` — the user owns one of the two copies of the dialog.
- The event does not get into OpenAPI: the type for the frontend is written by hand (`docs/react-migration.md`, 4.2), so a change to its body is a contract change without an automatic check.

### Listeners and scheduler

There are no custom listeners, `schedule()` is empty, `routes/console.php` is empty.

## 6. Integrations

### Elasticsearch

- Config `config/elasticsearch.php`: `hosts`, `retries`, `indices.messages` (`messages_test` in tests, `messages_e2e` in e2e).
- `MessageIndex`: `recreate()`, `add(iterable)`, `delete(array $ids)`, `refresh()`, `search(...): int[]`. The mapping is the constant `PROPERTIES`, the set of columns to select is `COLUMNS`. Bulk errors are turned into `RuntimeException`, the asynchronous client is forbidden with `LogicException`.
- Search: `MessageRepository::searchInDialog()` gets only ids from the index, then reads rows from PostgreSQL with a condition on the current user's `owner_id`. Elasticsearch is a secondary index, the source of data and access rights is PostgreSQL.
- Population: jobs on write; full recreation — `elasticsearch:createIndex` (chunks of 1000 through `chunkById`).

### Redis

- `CACHE_DRIVER=redis`, `SESSION_DRIVER=redis`, connections `default` (DB 0), `cache` (1), `session` (2).
- **There is no application-level caching**: `Cache` is called once, `Cache::flush()` in `E2e\Reset`. The cache is needed by the framework: rate limits and the `ShouldBeUnique` lock (assumption: through the default store, vendor was not read).

### Logs (ELK)

- `.env.example`: `LOG_CHANNEL=logstash`. The `logstash` channel is `custom`, `via` = `App\Utils\Logstash\Logger`: TCP socket, `LogstashFormatter` format, timeout 2 s, when unavailable — the file `storage/logs/logstash-fallback-*.log` (14 days). A rule from the code: logging must not break the application.
- Application code writes to the log only in `failed()` of jobs, without context (`message_id`, `ids`). There is no `Log::withContext` and no end-to-end request identifier.

### Files

Avatars go through `Storage` on the default disk (`FILESYSTEM_DRIVER=s3`, SeaweedFS), paths come only from `Helpers\User\Avatar`; writing and deletion are in `UserRepository`.

## 7. Cross-cutting concerns

### Authentication and middleware

- Session in a cookie, guards `web` (default) and `api` are both `session`, provider `CustomUserProvider`. Sanctum and tokens were deliberately rejected (`docs/react-migration.md`, 3.1).
- `VerifyCsrfToken` (extends `PreventRequestForgery`) is in the `api` group; `GET /api/csrf-cookie` sets the cookie.
- Aliases are in `Kernel::$middlewareAliases`. Access levels in `routes/api.php`: without login (`throttle:auth`), `auth` (logout, `me`, profile restore), `auth` + `deleted` (everything else).
- `DenyDeleted` responds with 403 and `code: account_deleted` — the only machine-readable error code in the API.

### Authorization

There are no policies or gates, `authorize()` returns `true` in every FormRequest. The check is a manual comparison of `owner_id`:

| Where | How |
|---|---|
| `SendService`, `DeleteService` | `AccessDeniedHttpException` |
| `DialogsController::{show,delete,restore}` | `AccessDeniedHttpException` |
| `MessageRepository::{chunk,searchInDialog}` | the condition `where('owner_id', $user->id)`, the user from `Auth::user()` |
| `MessagesController::getPartner()` | `where('owner_id', ...)->findOrFail()` → 404 |
| `DialogChannel` | `exists()` on `owner_id` |

### Errors

- `Handler::shouldReturnJson()` is always `true`: error responses are JSON even without `Accept`.
- Services throw Symfony HTTP exceptions (`AccessDenied…`, `BadRequest…`, `NotFoundHttpException`); a failed login is `ValidationException::withMessages()`. Programming errors are `LogicException`, `InvalidArgumentException`, `RuntimeException`.

### Configuration

- `env()` — only in `config/*.php`, it does not occur in `app/` and `routes/`. Typed reads: `config()->string(...)`, `->integer(...)`, `->array(...)`.
- Custom files: `config/elasticsearch.php`, `config/scramble.php` (only the differences from the package values), the `logstash` channel in `config/logging.php`.

### Commands

- `elasticsearch:createIndex` — recreates the index.
- `e2e:reset` — destroys data, so it first compares `REQUIRED_CONFIG` (environment, DB, index, Redis) and refuses to work outside e2e. When these configuration keys change, the list is edited too.
- Commands are picked up from `app/Console/Commands` automatically (`$this->load`).

### Checks that affect the code

PHPStan level 9 (Larastan), cyclomatic complexity ≤ 10, nesting ≤ 5, `declare(strict_types=1)`, PHP-CS-Fixer. OpenAPI (`docs/openapi.json`) is built from the code: when the API changes — `make openapi`, the file is committed together with the code.

## 8. Where to put new code

| Needed | Where |
|---|---|
| Endpoint | `routes/api.php` (group by access level) → `Http/Controllers/Api`, extends `BaseApiController`; the user is `$this->currentUser()` |
| Input data | `Http/Requests/{Entity}/*Request` with typed getters |
| Response | extends `AbstractResource`; camelCase keys; without a body — `EmptyResource` |
| Scenario over several entities | `Services/{Entity}/{Action}Service`, inject repository interfaces |
| DB query or write | a method in `{Entity}RepositoryInterface` and the implementation; a new repository — `bind` in `RepositoriesServiceProvider` |
| Data set between layers | `Dto/{Entity}`, factory `createFromRequest` / `createFromModel` |
| Background work | `Jobs`; `onQueue` + `afterCommit` at the dispatch site; add a new queue to the worker command in `docker-compose.yml` |
| Realtime | `Events` (`ShouldBroadcast`), a channel in `Broadcasting` and `routes/channels.php`; sent after the transaction |
| External client | a wrapper in `Services/{System}`, `singleton` in its own provider, parameters in `config/{system}.php`, the provider in `config/app.php` |
| User domain rule | `Helpers/User`; without domain logic — `Utils` |
| Middleware | a class in `Http/Middleware`, an alias in `Http/Kernel.php` (not in `bootstrap/app.php`) |

Rules derived from the code:
1. Repositories are injected only through the interface.
2. The Elasticsearch client is used only inside `MessageIndex`; search returns ids, data is read from PostgreSQL with an `owner_id` check.
3. Every operation on `Dialog` and `Message` checks `owner_id`.
4. Writing a message touches both copies and `updated_at` of both dialogs: sending goes through `SendService`, not through `MessageRepository::add()` directly. Deletion affects only the owner's copy.
5. Messages are created and deleted through `MessageRepository`, otherwise the index will diverge from the DB: there are no model observers.
6. Someone else's profile is returned only through `new Visibility($user)->getUser()`; a deleted partner is loaded explicitly (`withTrashed()` or `withoutGlobalScope(SoftDeletingScope::class)`).
7. The controller opens the transaction; jobs — `afterCommit()`, events — after it.
8. Repositories and `Services\Message` do not accept a `Request` — only scalars, models and DTOs.
9. `env()` is not called outside `config/`.

## 9. Inconsistencies and debts

- **The repository boundary is violated**: `DialogsController`, `MessagesController::{send,getPartner}`, `ProfileController::show`, `SendService`, `DeleteService`, `RegisterService` access models directly. There is no strict rule "models only through a repository".
- `RegisterService::register(RegisterRequest $request)` depends on the HTTP layer and bypasses `UserRepository`; the profile update has a DTO for this.
- The current user is obtained in different ways: as a parameter (`SendService`) and from `Auth::user()` (`DeleteService`, `MessageRepository`, `User::isCurrent()`). The latter ties the code to the HTTP context: in a job or command there will be no user.
- `MessageSent` looks for the "last message" of the mirror dialog instead of receiving a specific one: with simultaneous sends to one dialog, two events may carry the same message.
- `MessageRepository::searchInDialog()`: the parameter is named `$sort` in the interface and `$sortCode` in the implementation; the order applies to the id selection, but the final query is always `orderByDesc('created_at')`.
- `ProfileController::editSave`: the new avatar is uploaded inside `DB::transaction`, the old one is deleted after the commit; after a rollback the new file stays in the bucket.
- `RegisterRequest`: the PHPDoc describes `$day_of_birth`, `$month_of_birth`, `$year_of_birth`, while the request fields are `dayOfBirth`, `monthOfBirth`, `yearOfBirth`.
- `/broadcasting/auth` does not go through `DenyDeleted`: `Broadcast::routes()` is called without parameters, `DialogChannel` does not check for a deleted profile.
- `AbstractResource::errorResponse()` is not called anywhere. `Utils\Randomize` and `Utils\Faker` are in `app/`, but only factories and seeders need them.
- `config/services.php` and part of `config/{queue,logging,cache}.php` are unused Laravel stubs (Stripe, SQS, Mailgun, Slack).

## 10. Documentation and code

- `readme.md` describes installation, checks, logs and OpenAPI; it says nothing about layers. It is consistent with the code regarding logs and Scramble.
- `docs/react-migration.md` (sections 3.1, 3.3, 4.2) is the source of decisions: a separate SPA, session + CSRF, the server computes the channel name. It matches the code. One difference: the document describes an explicit `session()->regenerate()` at login, but `AuthController` does not have it — the class comment says that `Auth::attempt()` and `Auth::login()` do this.
- `docs/react-migration-analysis.md` describes the state **before** the migration (Blade, Vue, `routes/web.php`, deleted controllers). Do not use it as a description of the current architecture.
- `docs/local/architecture.xlsx` was not read (binary file, not tracked by git).
