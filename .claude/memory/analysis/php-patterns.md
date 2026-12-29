# PHP — Code patterns

Source: static reading of `app/`, `config/`, `database/`, `routes/`, `tests/` and the quality configs; nothing was run. The mark "assumption" = not verified by running. Where the code has two styles, it is noted which one looks newer and which one to follow; such recommendations are the analyst's conclusion, not a written project rule.

## Naming

### Classes and files by role
PSR-4: `App\` → `app/`, `Database\Factories\`, `Database\Seeders\`, `Tests\`. One class per file.

| Role | Where | Name | Examples |
|---|---|---|---|
| Controller | `app/Http/Controllers/Api/` | plural or singular + `Controller`, extends `BaseApiController` | `MessagesController`, `DialogsController`, `ProfileController`, `AuthController` |
| FormRequest | `app/Http/Requests/{Message,User}/` | action + `Request`; the domain is in the namespace, not in the name | `Message\SendRequest`, `User\EditSaveRequest` |
| Resource | `app/Http/Resources/` (flat) | **no suffix** `Resource` | `Dialog`, `DialogDetails`, `Message`, `Owner`, `Partner`, `User`; exceptions — `AbstractResource`, `EmptyResource` |
| Service | `app/Services/{Domain}/` | action + `Service` | `Message\SendService`, `Message\DeleteService`, `User\RegisterService`; exception — `Elasticsearch\MessageIndex` |
| Repository | `app/Repositories/{Domain}/` | `XRepository` + `XRepositoryInterface` next to it | `Message\MessageRepository` |
| DTO | `app/Dto/{Domain}/` | `Dto` suffix (not `DTO`) | `User\SaveDto`, `Dialog\AddMessageDialogDto` |
| Job | `app/Jobs/` | no `Job` suffix | `MessageAddToIndex`, `MessagesDeleteFromIndex` |
| Event | `app/Events/` | a fact in the past tense, no suffix | `MessageSent` |
| Channel | `app/Broadcasting/` | `XChannel` | `DialogChannel` |
| Rule | `app/Rules/` | condition, no suffix | `MatchCurrentPassword` |
| Command | `app/Console/Commands/{Group}/` | verb, no `Command` suffix | `Elasticsearch\CreateIndex` (`elasticsearch:createIndex`), `E2e\Reset` (`e2e:reset`) |
| Helper | `app/Helpers/User/` | noun | `Avatar`, `DateOfBirth` (static), `Visibility` (object + static) |
| Trait | `app/Traits/` or next to its consumers | no `Trait` suffix | `TimestampsFormat`, `Http\Requests\User\HasDateOfBirth` |
| Provider | `app/Providers/` | `XServiceProvider` | `RepositoriesServiceProvider`, `ElasticsearchServiceProvider` |

Interfaces take the `Interface` suffix (not the `I` prefix).

### Methods, variables, constants
- Methods and variables — `camelCase`. Controller actions are short verbs, not the Laravel REST set: `chunk`, `show`, `delete`, `restore`, `send`, `search`, `editSave`, `settingsSave`, `changePassword`, `me`.
- A paged selection is called `chunk` (`chunk(int $dialogId, int $offset = 0)`), its size is `private const CHUNK_SIZE = 20`.
- Getters — `getX()`, predicates — `isCurrent()`. DTO factory methods — `createFromRequest`, `createFromModel`, `createFromPartnerDto`.
- Constants — `UPPER_SNAKE_CASE`.
- DB attributes and `$fillable` — `snake_case`; JSON keys and request fields — `camelCase` (`dialogId`, `createdAt`). Exception: `new_password`, `new_password_confirmation` in `ChangePasswordRequest`.
- Tests — `testCamelCase` (all 100 methods), class `XTest`.

## Typing and strictness

- `declare(strict_types=1);` is present in **all** PHP files of `app/`, `config/`, `database/`, `routes/`, `tests/`, `bootstrap/app.php`; the `declare_strict_types` rule requires it.
- Parameters, properties and returns are typed natively; nullable — `?int`; unions with spaces: `Elasticsearch | Promise`, `string | false`.
- Only these remain without a return type: constructors, the inherited Laravel skeleton (`boot()`, `register()` in some providers, `Handler::render()`), overrides of vendor methods (`toArray($request)`, `newModelQuery($model = null)`) and `PicsumImage`. New code does declare the type (`ElasticsearchServiceProvider::register(): void`).
- Strict comparisons only: there is no loose `==`/`!=` and no `empty()` in `app/`. Null check — `=== null` / `!== null`, empty array — `=== []` or `\count(...) === 0`.
- `final` is not used: the only case is `app/Utils/Faker/Provider/PicsumImage.php`. There is no `readonly class`.
- `readonly` + constructor promotion — only in `MessageIndex` and `MessageRepository`; the other classes use the old style: declared private properties + assignment in the constructor (`SendService`, `DeleteService`, controllers, all DTOs).
- **There are no enums in the project.** Value sets are constants: `Visibility::VISIBILITY_*` (int 0/1/2), `Message::INCOMING = false` / `Message::OUTGOING = true`.
- Typed constants (`private const int`, `const array`, `const string`) — in `Logger`, `E2e\Reset`, `E2eSeeder`, `tests/TestCase.php`; old constants have no type. In new code — with a type.
- PHP 8.4/8.5 features are in use: `new X()->method()` without parentheses (`new UserResource($user)->response()`), first-class callable `intval(...)`, `throw` as an expression (`?? throw new ...`), `0o666`, named arguments.

### DTO
Immutable by convention: private properties, getters, no setters, a named constructor `createFrom*`:
```php
// app/Dto/User/SettingsSaveDto.php
public static function createFromRequest(SettingsSaveRequest $request): self
{
    return new self($request->getEmail(), $request->integer('visibilityMode'));
}
```
Value objects are not singled out separately.

### PHPStan (`phpstan.neon`)
- `level: 9`, extensions Larastan and `phpstan-mockery`. Paths: `app`, `bootstrap/app.php`, `config`, `database`, `routes`, `tests` (tests are at level 9 too).
- **No baseline, no `ignoreErrors`**, and not a single `@phpstan-ignore` in the code. An error is fixed with a type, not suppressed.
- Level 9 does not allow working with `mixed`, hence these techniques:

| Situation | How it is done | Where |
|---|---|---|
| config | `config()->string('...')`, `->integer()`, `->array()` instead of `config('...')` | `ElasticsearchServiceProvider`, `Logger`, `tests/TestCase.php` |
| request input | `$this->integer('offset')`, `$this->string('text')->toString()` | `SearchRequest`, `EditSaveRequest` |
| unknown input | `\is_string($email)` before use | `RegisterRequest::prepareForValidation()` |
| current user | `/** @var User $user */ $user = Auth::user();` | `BaseApiController::currentUser()`, `DeleteService`, `MessageRepository` |
| file | `$avatar instanceof UploadedFile ? $avatar : null` | `EditSaveRequest::getAvatar()` |

### PHPDoc — where it is mandatory in practice
- Models: `@property` for all columns and relations (`app/Models/*.php`).
- Relations: `@return BelongsTo<User, $this>`, `HasMany<Message, $this>`.
- Factories: `/** @use HasFactory<DialogFactory> */` above `use HasFactory;` and `@extends Factory<Message>` on the factory class.
- Collections: `@return Collection<int, Message>` — both in the interface and in the implementation.
- Arrays: `@param int[] $ids`, `@return array<string, mixed>` (on `rules()` and `toArray()`), shapes `array{email: string, password: string}`.
- External API responses — `@var` with a shape on the variable:
```php
/** @var array{hits: array{hits: list<array{_id: string}>}} $response */
$response = $this->toArray($this->client->search([...]));
```
- `/** @var int|null */` **inside the arrays** of `rules()` and `toArray()` — a type hint (assumption: for Scramble); do not remove it as a "redundant" comment.
- PHPDoc that repeats the native type is not written: `no_superfluous_phpdoc_tags` will remove it.

Comments are in English and explain "why", not "what": `// read after sending: SendService creates the partner dialog if it did not exist`.

## Error Handling

- **There are no custom exception classes**: `app/Exceptions/` contains only `Handler`.
- Business refusals visible to the client are Symfony HTTP exceptions thrown directly from the controller **or service**, with an English message:
```php
// app/Services/Message/SendService.php
if ($userId !== $dialog->owner_id) {
    throw new AccessDeniedHttpException('You are not allowed to send messages here');
}
```
  In use: `AccessDeniedHttpException` (403), `NotFoundHttpException` (404), `BadRequestHttpException` (400).
- Missing record — `findOrFail()` / `firstOrFail()`.
- Login error — `ValidationException::withMessages(['email' => 'Incorrect login or password.'])` (`AuthController`).
- Violated invariants and infrastructure failures — SPL with a leading `\`: `\LogicException` (`Events/MessageSent`), `\InvalidArgumentException` (`AddMessageDialogDto`, `DateOfBirth`), `\RuntimeException` (`MessageIndex::bulk()`, `UserRepository::uploadAvatar()`).
- There is no `try/catch` in `app/` at all: exceptions bubble up to the handler.
- The handler is `app/Exceptions/Handler.php`, bound as a singleton in `bootstrap/app.php`. This is the **old application structure** (`new Application(...)`, `Http\Kernel`, `Console\Kernel`), not `Application::configure()->withExceptions()`.
- Errors are always JSON, even without `Accept`: `Handler::shouldReturnJson()` returns `true`.

Response formats (checked against `tests/Feature/Api/ErrorsTest.php` and `DenyDeleted`):

| Case | Body |
|---|---|
| guest, 401 | `{"message": "Unauthenticated."}` |
| deleted profile, 403 | `{"message": "The account is deleted.", "code": "account_deleted"}` (middleware `deleted`) |
| validation, 422 | `message` + `errors` by field (Laravel standard) |
| 404 | `message` is present |

- Success: `AbstractResource` adds `status: success`. It also has `errorResponse()`, but it is never called — errors are not returned through resources.
- Jobs: `$tries = 5`, `$backoff = 5`, the method `failed(\Throwable $exception)` writes `Log::error($exception->getMessage())`.
- An unavailable Logstash does not bring the application down: `FallbackGroupHandler` writes to a file (`app/Utils/Logstash/Logger.php`).

## Imports

- Order: classes, then functions, then constants (`ordered_imports`); one `use` per line.
- Application and vendor classes are imported. Global classes — **without `use`, with `\`**: `\RuntimeException`, `\Throwable`, `\DateTime`. `global_namespace_import` is off, so the fixer does not even out the style; exceptions — `use Throwable` in `Handler`, `use Closure` in `DenyDeleted`, `PicsumImage`.
- `app/Http/Kernel.php` and `bootstrap/app.php` write full names inline (Laravel skeleton).
- Aliases are needed when a model and a resource conflict: `App\Models\User as UserModel` inside resources, `App\Http\Resources\User as UserResource` in controllers, `DialogResource`, `MessageResource`, `MessageSentResource`.
- `use function` — only in `PicsumImage`. In the rest of the code some functions are called with `\`: `\count`, `\is_string`, `\array_map`, `\sprintf`, `\mb_strtolower`. The `native_function_invocation` rule requires `\` for `@compiler_optimized`; `strict: false` does not remove the extra ones. That is why the style is mixed (`\implode` in `EditSaveRequest`, `implode` in `Email`; `\basename` in `UserRepository`, `basename` in `E2e\Reset`) — `make cs-check` has the final say.
- Carbon is imported in two ways: `Illuminate\Support\Carbon` in models and resources, `Carbon\Carbon` in repositories, services, helpers. There is no single rule; follow the neighbouring files.
- Global facade aliases without `use` — only in `routes/` (`Route::`, `Broadcast::`). In classes the facade is imported.

### Facades vs DI
- Through DI: repositories (by interface), services, `MessageIndex`, the Elasticsearch client.
- Through facades: `Auth`, `DB`, `Storage`, `Hash`, `Log`, `Cache`, `Schema`, `RateLimiter`.
- Through helpers: `config()`, `response()`, `event()`, `dispatch()`, `bcrypt()`, `storage_path()`. `env()` is not called in `app/` — only in `config/`.

## Patterns

**Request flow:** route → `FormRequest` → controller → service and/or repository → `Resource`. Routes — `routes/api.php`, `[Controller::class, 'method']`, groups `throttle:auth`, `auth`, `['auth', 'deleted']`. Changes — only `POST` (`dialogs/delete`), reads — `GET`.

**Thin controller, transaction outside.** `DB::transaction` is opened by the controller, not by the service or repository:
```php
// app/Http/Controllers/Api/MessagesController.php
$message = DB::transaction(fn() => $this->sendService->send($user->id, $request->getDialogId(), $request->getText()));
event(new MessageSent(Dialog::query()->findOrFail($request->getDialogId())));

return new MessageResource($message)->response()->setStatusCode(JsonResponse::HTTP_CREATED);
```
The event is dispatched after the transaction. The user is `$this->currentUser()` from `BaseApiController` (only behind the `auth` middleware).

**Dependency injection.** The constructor, if several methods need the dependency (`MessagesController`, `DialogsController`); a method argument — in `ProfileController`, `AuthController::register()`, `handle()` of jobs and commands.

**FormRequest.** `authorize()` is always `true` (permissions are checked by the controller and service), `rules()` is an array of rules; the string format `'required|string'` remains only in `EditSaveRequest`. Data is returned by typed getters:
```php
// app/Http/Requests/Message/SearchRequest.php
public function getText(): string
{
    return $this->string('text')->toString();
}
```
The old variant is `$this->post('text')` in `SendRequest`. Shared logic — the `HasDateOfBirth` trait with `withValidator()`; email normalization — `prepareForValidation()`.

**Without FormRequest** — `DialogsController::chunk/delete/restore`: `Request` + the Scramble attribute `#[BodyParameter('id', required: true, type: 'int')]`.

**Resource.** Extends `AbstractResource`; `toArray($request)` with `/** @var DialogModel $dialog */ $dialog = $this->resource;` and an explicit array of camelCase keys. Adjacent data — through `->additional(['partner' => ..., 'owner' => ...])`. An empty successful response — `new EmptyResource($request)`. Another user's profile passes through `new Visibility($user)->getUser()` before being returned — a **mandatory privacy step**.

**Repository.** Interface + implementation, `bind` in `RepositoriesServiceProvider`. Queries — `Model::query()->select([...])->with([...])` with explicit columns, `orderByDesc('created_at')->orderByDesc('id')`. Deleted partners are loaded through `withoutGlobalScope(SoftDeletingScope::class)`. A mass update bypassing Eloquent events — `DB::table(new Message()->getTable())`. Controllers and services do simple reads (`findOrFail`) directly through the model: the repository is not the only access point.

**Service.** One public action method (`send`, `delete`, `register`), no interface. `RegisterService` takes a FormRequest, `SendService` and `DeleteService` take scalars and arrays.

**Jobs and queue.** Dispatched by the repository, with a named queue and after commit:
```php
// app/Repositories/Message/MessageRepository.php
dispatch(new MessageAddToIndex($message)
    ->onQueue('messageAddToIndex')
    ->afterCommit()
);
```
`MessageAddToIndex` is `ShouldBeUnique` with `uniqueId()`; dependencies arrive in `handle(MessageIndex $messageIndex)`.

**Events.** `MessageSent implements ShouldBroadcast`: `PrivateChannel`, `broadcastAs(): 'message-sent'`, the payload is a Resource. There are no custom listeners.

**Models.** `$fillable`, `SoftDeletes`, `HasFactory`, the `TimestampsFormat` trait (`Dialog`, `Message`). `User` extends `Model` + `Authenticatable`, not the base Laravel `User`. Mutator — `setEmailAttribute()` (email in lower case). There is no `$casts`.

**Configs.** Values come from `config/*.php`; a custom integration gets a separate file and provider (`config/elasticsearch.php` + `ElasticsearchServiceProvider`). Providers are registered in `config/app.php` (there is no `bootstrap/providers.php`).

**Migrations.** Named classes (`Init`, `CreateFailedJobsTable`), with `up(): void` / `down(): void`.

**Tests.** Extend `Tests\TestCase`, which checks that the DB is `social_test`, the index is `messages_test` and the bucket is `social-avatars-test`, and calls `Storage::fake()`. `RefreshDatabase`/`DatabaseTransactions` are not used: records are created with factories in `setUp()` and deleted with `forceDelete()` in `tearDown()`. Data providers — `#[DataProvider('...')]`. There are no Mockery mocks; `Event::fake()`, `UploadedFile::fake()` occur.

## Formatting

`.php-cs-fixer.php` (the whole repository except `vendor`, `storage`, `bootstrap/cache`, `.worktrees`; plus `artisan`; risky rules allowed). Sets: `@Symfony`, `@PER-CS2x0`, `@PHP8x5Migration`. Overrides:

| Rule | Meaning in practice |
|---|---|
| `yoda_style` | `false` for all kinds: write `$x === null` |
| `concat_space` | one space: `'a' . $b` |
| `declare_strict_types` | mandatory |
| `types_spaces` | `single`: `string \| false` |
| `use_arrow_functions` | a closure with a single `return` → `fn` |
| `ordered_imports` | class, function, const |
| `global_namespace_import` | off |
| `fully_qualified_strict_types` | off |
| `native_function_invocation` | `\` for `@compiler_optimized`, `strict: false` |
| `modernize_strpos`, `modernize_types_casting`, `is_null`, `logical_operators` | `str_contains`, `(int)`, `=== null`, `&&`/`\|\|` |
| `self_accessor` | `self` instead of the class's own name |
| `combine_consecutive_issets`, `combine_nested_dirname`, `no_useless_sprintf`, `no_homoglyph_names`, `array_indentation` | on |
| `fopen_flags` | `b_mode: true` |
| `no_superfluous_phpdoc_tags` | `mixed` may be kept, redundant `@param` are removed, `{@inheritDoc}` is left alone |
| `phpdoc_no_alias_tag` | `@type` → `@var`, `@link` → `@see` |
| `method_argument_space` | `on_multiline: ignore` |
| `phpdoc_align`, `phpdoc_summary`, `phpdoc_to_comment`, `protected_to_private`, `single_line_throw`, `increment_style`, `heredoc_indentation`, `single_line_comment_spacing`, `no_multiline_whitespace_around_double_arrow`, `nullable_type_declaration_for_default_null_value` | off |

Also visible in the code: `fn(` and `fn() =>` without a space after `fn`; an empty body is `{}` on the same line; each trait is a separate `use`; a trailing comma is always present in multiline arrays, but not always in multiline calls.

`phpcs.xml` (`app`, `database`, `routes`, `tests`) — metrics only, does not check formatting:
- cyclomatic complexity of a method: warning above **10**, error above **20**;
- nesting: warning above **5**, error above **10**.

Commands (in the `app` container): `make cs-fix`, `make cs-check`, `make phpcs`, `make phpstan`, `make lint` (all three), `make test`, `make check` (lint + tests + `openapi-check`). CI runs the same checks. When a route, request or resource changes, `docs/openapi.json` must be updated through `make openapi`: CI compares the file with the export (`--fail-on-unknown`).

## Anti-patterns / what is not done in the project

- PHPStan is not suppressed: no baseline, no `ignoreErrors`, no `@phpstan-ignore`.
- No loose comparisons, `empty()` or yoda conditions are written.
- No custom exception classes are created and no exceptions are caught in `app/`.
- Policies/Gates (`$policies` is empty) and `authorize()` in requests are not used for permissions: the owner is checked manually (`$dialog->owner_id !== $user->id` → 403).
- A model is not returned directly — only through a Resource; pages are not rendered (there is no `routes/web.php`, the API is JSON only).
- Enums, `readonly class`, `casts` and the new `Application::configure()` structure are not used; they should not be introduced in passing, that is a separate decision.
- `env()` is not read outside `config/`.
- Indexing jobs are not dispatched without `afterCommit()`.
- Tests are not run on working data: `TestCase` throws `\RuntimeException`.

### Irregularities not to copy
- `Dto/User/SaveDto.php` (`getDateOfBirth()`) and `EventServiceProvider::boot()` — extra blank lines.
- `UserRepository` calls `getFirstname()`, while the DTO method is `getFirstName()`: it works only because PHP is case-insensitive here.
- `RegisterRequest` documents `@property $day_of_birth`, although the fields are named `dayOfBirth`.
- `MessageRepositoryInterface::searchInDialog(... $sort)` versus `$sortCode` in the implementation.
- `@depends` in docblocks (13 places in `tests/`): PHPUnit 13 presumably does not read metadata from docblocks; for new tests use attributes, like `#[DataProvider]`.
- `setUp()`/`tearDown()` in tests are declared `public`, while in the base `TestCase` `setUp()` is `protected`.
