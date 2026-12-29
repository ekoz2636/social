---
name: "architecture"
description: "Architectural patterns and project structure"
user-invocable: false
---

# Skill: Architecture — social

## Stack

- Language: PHP 8.5
- Framework: Laravel 13 (old-style skeleton)
- Database: PostgreSQL 19, Eloquent
- Cache and sessions: Redis
- Queues: RabbitMQ; realtime: Laravel Reverb; search: Elasticsearch; avatar files: SeaweedFS (S3 API); logs: ELK

JSON API only: `/api/*`, `/broadcasting/auth`, Scramble `/docs/api`. There is no Blade and no `routes/web.php`; the SPA is a separate repository, `../social-frontend`, and the boundary is `docs/openapi.json`.

## Application skeleton

Pre-Laravel 11 style: `app/Http/Kernel.php` (middleware and aliases), `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, providers in `config/app.php`, routes and rate limits in `RouteServiceProvider`. `bootstrap/app.php` creates `Application` manually. There is no `bootstrap/providers.php`. **Do not suggest `Application::configure()->withMiddleware()/withRouting()/withExceptions()`.**

## Module structure

Split by technical layer, and within a layer by entity (`User`, `Dialog`, `Message`). There are no modules or bounded contexts.

```
app/
  Http/Controllers/Api    controllers, base BaseApiController::currentUser()
  Http/Requests/{User,Message}  FormRequests with typed getters
  Http/Resources          flat directory, base AbstractResource
  Http/Middleware         the only one with custom logic is DenyDeleted
  Services/{Message,User} SendService, DeleteService, RegisterService
  Services/QueueMessage   EnqueueService, PublishService, BrokerQueue — messages for RabbitMQ
  Services/Elasticsearch  MessageIndex — the only wrapper around the ES client
  Repositories/{User,Dialog,Message,QueueMessage}  interface + Eloquent implementation
  Dto/{User,Dialog}       SaveDto, SettingsSaveDto, AddMessageDialogDto
  Models                  User, Dialog, Message, QueueMessage
  Helpers/User            Visibility, Avatar, DateOfBirth
  Jobs                    MessageAddToIndex, MessagesDeleteFromIndex
  Events, Broadcasting    MessageSent, DialogChannel
  Rules                   MatchCurrentPassword, NotMatchCurrentPassword
  Console/Commands        Avatars/Upload, Elasticsearch/CreateIndex, E2e/Reset, QueueMessages/{Publish,Requeue}
  Utils                   Email, Randomize, Logstash/Logger, Faker
  Traits                  TimestampsFormat
  Providers
```

There are no `Policies`, `Listeners`, `Observers`, `Actions`, `Enums`, `Notifications`, `Contracts`, or custom exception classes.

## Dependency chain

```
nginx → public/index.php → Http\Kernel
  → api group: EncryptCookies, AddQueuedCookies, StartSession, VerifyCsrfToken, throttle:api, bindings
  → routes/api.php: auth → deleted (DenyDeleted)
  → FormRequest
  → Controller            transaction boundary: DB::transaction
      ├─► Service ─► RepositoryInterface ─► model / DB::table
      ├─► RepositoryInterface directly (simple CRUD)
      └─► Model::query() directly (reads, owner check)
             MessageRepository ─► MessageIndex (search, synchronous)
                               └► EnqueueService (job)
      └─► EnqueueService (MessageSent), in the same transaction
             EnqueueService ─► queue_messages ─► after the commit PublishService ─► RabbitMQ ─► worker ─► MessageIndex, Reverb
                                               └► again by the scheduler: queueMessages:publish, every minute
  → Resource → JSON
```

### Where the logic lives
- **Services** — scenarios spanning several entities; one public method named with a verb, no interface. `SendService::send(int $userId, int $dialogId, string $text): Message` checks the owner, creates the mirror dialog if it is missing, writes two copies of the message and updates `updated_at` of both dialogs.
- **Repositories** — queries and writes. `MessageRepository::add()/massDelete()` enqueue the indexing jobs; `UserRepository` also handles avatar files: the old one is deleted after the commit.
- **Controllers** are thin, but they hold the transactions, enqueuing of the event, the owner check in `DialogsController`, and the application of `Visibility`.
- **Models** — relations and small behavior: `Dialog::getChannelName()`, `User::isCurrent()`, `User::fillDefaultAttributes()`, `setEmailAttribute()`.
- **`Visibility`** — privacy: `new Visibility($user)->getUser()` hides fields of another user's profile and **mutates the model in place** — do not save it after the call.

### Transactions

```php
$sent = DB::transaction(function () use ($user, $request): SentMessagesDto {
    $sent = $this->sendService->send($user->id, $request->getDialogId(), $request->getText());
    // read after sending: SendService creates the partner dialog if it did not exist
    $event = new MessageSent(Dialog::query()->findOrFail($request->getDialogId()), $sent->getPartnerMessage());
    $this->enqueueService->enqueue(new BroadcastEvent($event), 'default');

    return $sent;
});
```

Jobs and the event are saved together with the data and published after the commit (details — the storage skill). `PublishService::publish()` has the only `try/catch` of `app/`: the data is already committed, so a broker failure must not become a 500. Scramble does not see what is thrown inside the closure: add `@throws` to the action, otherwise the response disappears from OpenAPI.

With a transaction: `MessagesController::{send,delete}`, `ProfileController::{editSave,changePassword,settingsSave}`. Without one (single writes): `DialogsController::{delete,restore}`, `ProfileController::{delete,restore}`, registration.

## DI Bindings

Providers are the `providers` array in `config/app.php`.

| Provider | What it does |
|-----------|------------|
| `RepositoriesServiceProvider` | `bind` of the four repository interfaces |
| `ElasticsearchServiceProvider` | `singleton` of the ES client and `MessageIndex` (index name from config) |
| `AuthServiceProvider` | `Auth::provider('CustomUserProvider', …)`; `$policies` is empty |
| `RouteServiceProvider` | the `api` group; rate limits: `api` 300/min and `auth` 10/min |
| `BroadcastServiceProvider` | `Broadcast::routes()`, `routes/channels.php` |
| `EventServiceProvider` | only the standard `Registered` |
| `AppServiceProvider` | `singleton` of `BrokerQueue` (remembers the channel in the confirm mode) and `EnqueueService` (collects the messages of a transaction) |

`CustomUserProvider` is not a service provider but an `EloquentUserProvider` that also finds soft-deleted users.

- Repositories — only by interface; services — by concrete class.
- Inject a dependency through the constructor or a method argument (`ProfileController`, `AuthController::register()`, `handle()` of jobs and commands).
- Facades are for infrastructure (`Auth`, `DB`, `Storage`, `Log`, `Cache`, `Hash`); `app()` and `resolve()` are not called in `app/`.
- `env()` — only in `config/`; typed reads via `config()->string(...)`.

## Routes / Endpoints

Access: G — guest, U — `auth` (including a deleted profile), A — `auth` + `deleted`.

| Method | Path | Handler | Middleware |
|-------|------|---------|-----------|
| GET | `/api/csrf-cookie` | closure | G |
| POST | `/api/auth/login` | AuthController@login | G, `throttle:auth` |
| POST | `/api/auth/register` | AuthController@register | G, `throttle:auth` |
| POST | `/api/auth/logout` | AuthController@logout | U |
| GET | `/api/me` | AuthController@me | U |
| POST | `/api/profile/restore` | ProfileController@restore | U |
| GET | `/api/profiles/{id}` | ProfileController@show | A |
| POST | `/api/profile/delete` | ProfileController@delete | A |
| POST | `/api/profile/edit/save` | ProfileController@editSave | A |
| POST | `/api/profile/settings/save` | ProfileController@settingsSave | A |
| POST | `/api/profile/settings/change-password` | ProfileController@changePassword | A |
| GET | `/api/dialogs/chunk` | DialogsController@chunk | A |
| GET | `/api/dialogs/{id}` | DialogsController@show | A |
| POST | `/api/dialogs/delete` | DialogsController@delete | A |
| POST | `/api/dialogs/restore` | DialogsController@restore | A |
| GET | `/api/messages/search` | MessagesController@search | A |
| GET | `/api/messages/chunk` | MessagesController@chunk | A |
| POST | `/api/messages/delete` | MessagesController@delete | A |
| POST | `/api/messages/send` | MessagesController@send | A |

A numeric `{id}` is `->where('id', '[0-9]{1,18}')`. Only GET and POST. For a route outside `/api` and `/broadcasting`, nginx will serve the SPA.

## Key abstractions

- Mirror model: two `Dialog` records (linked by `partner_dialog_id`) and two `Message` records (`OUTGOING = true` for the sender, `INCOMING = false` for the recipient); access control is by `owner_id`.
- `AbstractResource` — extends `JsonResource`, adds `status: success` (not present in every response).
- `MessageIndex` — `recreate()`, `add()`, `delete()`, `refresh()`, `search(): int[]`.
- The channel `dialog.<smaller id>.<larger id>` is computed only by `Dialog::getChannelName()`; access — `DialogChannel::join()`; the event is `message-sent` (its body is not in OpenAPI).

## Patterns: where to put new code

| What you need | Where |
|-------|------|
| Endpoint | `routes/api.php` (group by access) → `Http/Controllers/Api`, extending `BaseApiController` |
| Input data | `Http/Requests/<Entity>/*Request` with typed getters |
| Response | extends `AbstractResource`, camelCase; no body — `EmptyResource` |
| Scenario spanning several entities | `Services/<Entity>/<Action>Service` |
| Database query/write | a method in `<Entity>RepositoryInterface` and its implementation; for a new repository — `bind` |
| Data between layers | `Dto/<Entity>`, `createFromRequest` / `createFromModel` |
| Background work | `Jobs`; `EnqueueService::enqueue($job, 'queue')` inside the transaction; add a new queue to `docker-compose.yml` |
| Scheduled work | `Console/Commands` + `Console/Kernel::schedule()`, run by the `scheduler` service |
| Realtime | `Events` (`ShouldBroadcast`), `Broadcasting` + `routes/channels.php`; `enqueue(new BroadcastEvent($event), 'default')` inside the transaction |
| External client | `Services/<System>`, `singleton` in its own provider, `config/<system>.php` |
| Rule about a user | `Helpers/User`; without domain logic — `Utils` |
| Middleware | `Http/Middleware`, alias in `Http/Kernel.php` |

## Dependency rules

1. Inject repositories only through the interface.
2. The Elasticsearch client is used only inside `MessageIndex`; search returns ids, and the data is read from PostgreSQL with an `owner_id` check.
3. Every operation on `Dialog` and `Message` checks `owner_id` manually (`authorize()` is `true` everywhere). In new code another user's object gives 404, the same as a missing one.
4. Send through `SendService`, not `MessageRepository::add()` directly; delete only the owner's copy.
5. Create and delete messages through `MessageRepository`, otherwise the index will diverge from the database.
6. Another user's profile goes through `Visibility`; load a deleted partner explicitly (`withTrashed()` / `withoutGlobalScope(SoftDeletingScope::class)`).
7. The controller opens the transaction; jobs and events are enqueued inside it with `EnqueueService`, not with `dispatch()` or `event()`.
8. Repositories and `Services\Message` do not accept a `Request`. New methods of services and repositories accept ids, scalars and DTOs, not models.
9. A service or repository does not depend on a controller; a repository does not depend on a FormRequest or Resource; a model does not call a service, repository or job.

Where the project has two styles (constructors, direct `Model::query()` or a repository, the user as a parameter or via `Auth::user()`, the two Carbons), follow the neighboring files of the module in new code.

## Anti-patterns and debts (do not copy)

- The repository boundary is not strict: `DialogsController`, `MessagesController`, `ProfileController::show` and, in places, services access models directly.
- `RegisterService::register(RegisterRequest)` depends on the HTTP layer and bypasses `UserRepository`.
- `Auth::user()` in `DeleteService`, `MessageRepository`, `User::isCurrent()` — there will be no user in a job or command.
- `MessageSent` takes the "last message" of the mirror dialog: with concurrent sends, two events may carry the same one.
- `searchInDialog()`: the parameter is `$sort` in the interface, `$sortCode` in the implementation; the result is always `orderByDesc('created_at')`.
- `ProfileController::editSave` uploads the avatar inside the transaction: after a rollback the new file stays in the bucket.
- `/broadcasting/auth` does not go through `DenyDeleted`, and `DialogChannel` does not check for a deleted profile.
- `AbstractResource::errorResponse()` is unused.
- `docs/react-migration-analysis.md` describes the state before the migration.
