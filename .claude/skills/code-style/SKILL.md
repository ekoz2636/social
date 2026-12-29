---
name: "code-style"
description: "Code style, naming, formatting"
user-invocable: false
---

# Skill: Code Style — PHP/Laravel 13

## Php

PHP 8.5, Laravel 13. Formatting — PHP-CS-Fixer (`@Symfony`, `@PER-CS2x0`, `@PHP8x5Migration`), types — PHPStan level 9 (Larastan), metrics — phpcs.

### Naming

| Element | Convention | Example |
|---------|-----------|--------|
| Controller | `XController` in `app/Http/Controllers/Api/`, extends `BaseApiController` | `MessagesController` |
| FormRequest | action + `Request`, the domain goes in the namespace | `Message\SendRequest` |
| Resource | **no suffix**, flat directory | `Dialog`, `DialogDetails`, `Partner` |
| Service | action + `Service` | `Message\SendService` |
| Repository | `XRepository` + `XRepositoryInterface` side by side | `Message\MessageRepository` |
| DTO | `Dto` suffix, `createFrom…` factories | `User\SaveDto::createFromRequest()` |
| Job | no `Job` suffix | `MessageAddToIndex` |
| Event | a fact in the past tense | `MessageSent` |
| Command | a verb, no `Command` suffix | `Elasticsearch\CreateIndex` |
| Methods, variables | camelCase; getters `getX()`, predicates `isX()` | `getDialogId()`, `isCurrent()` |
| Controller actions | a short verb, not the Laravel REST set | `chunk`, `show`, `send`, `restore` |
| Constants | `UPPER_SNAKE_CASE`, typed in new code | `private const int CHUNK_SIZE = 20;` |
| Database columns | snake_case | `partner_dialog_id` |
| JSON and request fields | camelCase | `dialogId`, `createdAt` |
| Files | PSR-4, one class per file | `app/Services/Message/SendService.php` |

- Request and Resource class names are unique across the project: the short name becomes the schema name in OpenAPI.
- When a model and a resource conflict, use an alias: `App\Models\User as UserModel`, `App\Http\Resources\User as UserResource`.

### Typing

- Mode: `declare(strict_types=1);` in every PHP file.
- Native types on parameters, properties and returns; nullable — `?int`, union — with spaces: `string | false`.
- Strict comparisons only; null — `=== null`, empty array — `=== []`. `empty()` and yoda conditions are not used.
- PHPStan without a baseline, `ignoreErrors` or `@phpstan-ignore`: fix the error with a type.

| Situation | How it is written |
|---|---|
| config | `config()->string('…')`, `->integer()`, `->array()` |
| request input | `$this->integer('offset')`, `$this->string('text')->toString()` |
| current user | `$this->currentUser()` in a controller; otherwise `/** @var User $user */ $user = Auth::user();` |
| model relation | `@return BelongsTo<User, $this>` |
| collection | `@return Collection<int, Message>` — in both the interface and the implementation |
| array | `@return array<string, mixed>`, shapes `array{email: string}` |

- `/** @var int|null */` inside the `rules()` and `toArray()` arrays is a type hint for OpenAPI, do not remove it.
- Do not write PHPDoc that repeats the native type. Models have `@property` for all columns and relations.

### File structure

```php
<?php

declare(strict_types=1);

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

class ChunkRequest extends FormRequest
{
    // constants → properties → constructor → public methods → private methods
}
```

- Imports: classes, functions, constants; one `use` per line. Global classes — without `use`, with `\`: `\RuntimeException`.
- Comments are in English and explain the "why".
- Cyclomatic complexity of a method is at most 10, nesting at most 5.

### DI / Dependency injection

- Pattern: inject through the constructor if several methods need the dependency; through a method argument if only one does (`handle()` of jobs and commands, `ProfileController`).
- Repositories — only by interface, `bind` in `RepositoriesServiceProvider`; services — by concrete class.
- Providers are registered in `config/app.php`. `app()` and `resolve()` are not called in `app/`.
- Facades are for infrastructure: `Auth`, `DB`, `Storage`, `Log`, `Hash`, `Cache`.

### Where the project has two styles

Constructors (promotion + `readonly` or explicit properties), model access (a repository or direct `Model::query()`), the current user (as a parameter or via `Auth::user()`), `Carbon\Carbon` or `Illuminate\Support\Carbon`: both variants occur in the project; in new code follow the neighboring files of the module, and do not rewrite existing code unless asked.

### Errors

- There are no custom exception classes and no `try/catch` in `app/` (the only exception is `PublishService::publish()`, see the architecture skill): exceptions reach `app/Exceptions/Handler.php`, and the response is always JSON.
- Refusing a client — a Symfony exception from the controller or service: `AccessDeniedHttpException`, `NotFoundHttpException`, `BadRequestHttpException`, with the message in English. Missing record — `findOrFail()`; in new code another user's object is also 404, not 403.
- A violated invariant or an infrastructure failure — `\LogicException`, `\InvalidArgumentException`, `\RuntimeException`.
- Job: `public int $tries = 5; public int $backoff = 5;`, `failed(\Throwable $exception)` writes `Log::error(…)`.

### Anti-patterns

- `Application::configure()->withMiddleware()/withRouting()/withExceptions()`, `bootstrap/providers.php`: this is an old-style skeleton — `Http/Kernel.php`, `Console/Kernel.php`, `Exceptions/Handler.php`.
- Policies/gates and permissions in `authorize()`: ownership is checked manually by `owner_id`.
- Returning a model from a controller bypassing a Resource; another user's profile without `Visibility`.
- `env()` outside `config/`; `dispatch()` or `event()` for RabbitMQ instead of `EnqueueService::enqueue()`.
- Writing a message bypassing `SendService`, or to only one of the two copies.
- Introducing enums, `readonly class` or `$casts` along the way.

### Examples

Correct (`MessagesController::send`, `SearchRequest`):
```php
$sent = DB::transaction(function () use ($user, $request): SentMessagesDto {
    $sent = $this->sendService->send($user->id, $request->getDialogId(), $request->getText());

    // read after sending: SendService creates the partner dialog if it did not exist
    $event = new MessageSent(Dialog::query()->findOrFail($request->getDialogId()), $sent->getPartnerMessage());
    $this->enqueueService->enqueue(new BroadcastEvent($event), 'default');

    return $sent;
});

return new MessageResource($sent->getMessage())->response()->setStatusCode(JsonResponse::HTTP_CREATED);
```
```php
public function getText(): string
{
    return $this->string('text')->toString();
}
```

Incorrect:
```php
// no FormRequest, owner_id check or second copy; event bypasses queue_messages; the model is exposed
return DB::transaction(function () use ($request) {
    $message = Message::create($request->all());
    event(new MessageSent($message->dialog));

    return $message;
});
```

### Commands

PHP and `vendor/bin` exist only in the `app` service; run from the root of the main working tree, not from `.worktrees/*`.

- All linters: `make lint` (`make cs-check`, `make phpcs`, `make phpstan`); to show all errors at once — `make -k lint`
- Fix style: `make cs-fix` (the whole repository) or `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/php-cs-fixer fix app/Services/Message/SendService.php`
- Before handing over the work: `make check`
