# PHP — Паттерны кода

Источник: статическое чтение `app/`, `config/`, `database/`, `routes/`, `tests/` и конфигов качества; ничего не запускалось. Пометка «предположение» = не проверено запуском. Где в коде встречаются два стиля, указано, какой новее по виду и какой держать; такие рекомендации — вывод аналитика, а не записанное правило проекта.

## Naming

### Классы и файлы по ролям
PSR-4: `App\` → `app/`, `Database\Factories\`, `Database\Seeders\`, `Tests\`. Один класс на файл.

| Роль | Где | Имя | Примеры |
|---|---|---|---|
| Контроллер | `app/Http/Controllers/Api/` | мн. или ед. число + `Controller`, наследует `BaseApiController` | `MessagesController`, `DialogsController`, `ProfileController`, `AuthController` |
| FormRequest | `app/Http/Requests/{Message,User}/` | действие + `Request`; домен в namespace, не в имени | `Message\SendRequest`, `User\EditSaveRequest` |
| Resource | `app/Http/Resources/` (плоско) | **без суффикса** `Resource` | `Dialog`, `DialogDetails`, `Message`, `Owner`, `Partner`, `User`; исключения — `AbstractResource`, `EmptyResource` |
| Сервис | `app/Services/{Домен}/` | действие + `Service` | `Message\SendService`, `Message\DeleteService`, `User\RegisterService`; исключение — `Elasticsearch\MessageIndex` |
| Репозиторий | `app/Repositories/{Домен}/` | `XRepository` + `XRepositoryInterface` рядом | `Message\MessageRepository` |
| DTO | `app/Dto/{Домен}/` | суффикс `Dto` (не `DTO`) | `User\SaveDto`, `Dialog\AddMessageDialogDto` |
| Job | `app/Jobs/` | без суффикса `Job` | `MessageAddToIndex`, `MessagesDeleteFromIndex` |
| Event | `app/Events/` | факт в прошедшем времени, без суффикса | `MessageSent` |
| Channel | `app/Broadcasting/` | `XChannel` | `DialogChannel` |
| Rule | `app/Rules/` | условие, без суффикса | `MatchCurrentPassword` |
| Команда | `app/Console/Commands/{Группа}/` | глагол, без суффикса `Command` | `Elasticsearch\CreateIndex` (`elasticsearch:createIndex`), `E2e\Reset` (`e2e:reset`) |
| Хелпер | `app/Helpers/User/` | существительное | `Avatar`, `DateOfBirth` (static), `Visibility` (объект + static) |
| Трейт | `app/Traits/` или рядом с потребителями | без суффикса `Trait` | `TimestampsFormat`, `Http\Requests\User\HasDateOfBirth` |
| Provider | `app/Providers/` | `XServiceProvider` | `RepositoriesServiceProvider`, `ElasticsearchServiceProvider` |

Суффиксы у интерфейсов — `Interface` (не префикс `I`).

### Методы, переменные, константы
- Методы и переменные — `camelCase`. Действия контроллеров — короткие глаголы, не REST-набор Laravel: `chunk`, `show`, `delete`, `restore`, `send`, `search`, `editSave`, `settingsSave`, `changePassword`, `me`.
- Постраничная выборка называется `chunk` (`chunk(int $dialogId, int $offset = 0)`), размер — `private const CHUNK_SIZE = 20`.
- Геттеры — `getX()`, предикаты — `isCurrent()`. Фабричные методы DTO — `createFromRequest`, `createFromModel`, `createFromPartnerDto`.
- Константы — `UPPER_SNAKE_CASE`.
- Атрибуты БД и `$fillable` — `snake_case`; ключи JSON и поля запросов — `camelCase` (`dialogId`, `createdAt`). Исключение: `new_password`, `new_password_confirmation` в `ChangePasswordRequest`.
- Тесты — `testCamelCase` (все 100 методов), класс `XTest`.

## Типизация и строгость

- `declare(strict_types=1);` есть во **всех** PHP-файлах `app/`, `config/`, `database/`, `routes/`, `tests/`, `bootstrap/app.php`; правило `declare_strict_types` это требует.
- Параметры, свойства и возврат типизируются нативно; nullable — `?int`; union с пробелами: `Elasticsearch | Promise`, `string | false`.
- Без типа возврата остались только конструкторы, унаследованный скелет Laravel (`boot()`, `register()` в части провайдеров, `Handler::render()`), переопределения vendor-методов (`toArray($request)`, `newModelQuery($model = null)`) и `PicsumImage`. В новом коде тип ставят (`ElasticsearchServiceProvider::register(): void`).
- Сравнения только строгие: нестрогих `==`/`!=` и `empty()` в `app/` нет. Проверка на null — `=== null` / `!== null`, пустой массив — `=== []` или `\count(...) === 0`.
- `final` не используется: единственный случай — `app/Utils/Faker/Provider/PicsumImage.php`. `readonly class` нет.
- `readonly` + constructor promotion — только в `MessageIndex` и `MessageRepository`; в остальных классах старый стиль: объявленные приватные свойства + присваивание в конструкторе (`SendService`, `DeleteService`, контроллеры, все DTO).
- **Enum в проекте нет.** Наборы значений — константы: `Visibility::VISIBILITY_*` (int 0/1/2), `Message::INCOMING = false` / `Message::OUTGOING = true`.
- Типизированные константы (`private const int`, `const array`, `const string`) — в `Logger`, `E2e\Reset`, `E2eSeeder`, `tests/TestCase.php`; старые константы без типа. В новом коде — с типом.
- Возможности PHP 8.4/8.5 в ходу: `new X()->method()` без скобок (`new UserResource($user)->response()`), first-class callable `intval(...)`, `throw` как выражение (`?? throw new ...`), `0o666`, именованные аргументы.

### DTO
Неизменяемы по соглашению: приватные свойства, геттеры, без сеттеров, именованный конструктор `createFrom*`:
```php
// app/Dto/User/SettingsSaveDto.php
public static function createFromRequest(SettingsSaveRequest $request): self
{
    return new self($request->getEmail(), $request->integer('visibilityMode'));
}
```
Value objects отдельно не выделяют.

### PHPStan (`phpstan.neon`)
- `level: 9`, расширения Larastan и `phpstan-mockery`. Пути: `app`, `bootstrap/app.php`, `config`, `database`, `routes`, `tests` (тесты тоже на уровне 9).
- **Нет baseline, нет `ignoreErrors`**, и в коде нет ни одного `@phpstan-ignore`. Ошибку исправляют типом, а не подавляют.
- Уровень 9 не даёт работать с `mixed`, отсюда приёмы:

| Ситуация | Как делают | Где |
|---|---|---|
| конфиг | `config()->string('...')`, `->integer()`, `->array()` вместо `config('...')` | `ElasticsearchServiceProvider`, `Logger`, `tests/TestCase.php` |
| ввод запроса | `$this->integer('offset')`, `$this->string('text')->toString()` | `SearchRequest`, `EditSaveRequest` |
| неизвестный ввод | `\is_string($email)` перед использованием | `RegisterRequest::prepareForValidation()` |
| текущий пользователь | `/** @var User $user */ $user = Auth::user();` | `BaseApiController::currentUser()`, `DeleteService`, `MessageRepository` |
| файл | `$avatar instanceof UploadedFile ? $avatar : null` | `EditSaveRequest::getAvatar()` |

### PHPDoc — где обязателен по факту
- Модели: `@property` на все колонки и связи (`app/Models/*.php`).
- Связи: `@return BelongsTo<User, $this>`, `HasMany<Message, $this>`.
- Фабрики: `/** @use HasFactory<DialogFactory> */` над `use HasFactory;` и `@extends Factory<Message>` у класса фабрики.
- Коллекции: `@return Collection<int, Message>` — и в интерфейсе, и в реализации.
- Массивы: `@param int[] $ids`, `@return array<string, mixed>` (у `rules()` и `toArray()`), shapes `array{email: string, password: string}`.
- Ответы внешних API — `@var` со shape на переменной:
```php
/** @var array{hits: array{hits: list<array{_id: string}>}} $response */
$response = $this->toArray($this->client->search([...]));
```
- `/** @var int|null */` **внутри массивов** `rules()` и `toArray()` — подсказка типа (предположение: для Scramble); не удалять как «лишний» комментарий.
- PHPDoc, повторяющий нативный тип, не пишут: `no_superfluous_phpdoc_tags` его удалит.

Комментарии — на английском, объясняют «почему», а не «что»: `// read after sending: SendService creates the partner dialog if it did not exist`.

## Error Handling

- **Своих классов исключений нет**: в `app/Exceptions/` только `Handler`.
- Бизнес-отказы, видимые клиенту, — HTTP-исключения Symfony прямо из контроллера **или сервиса**, с английским сообщением:
```php
// app/Services/Message/SendService.php
if ($userId !== $dialog->owner_id) {
    throw new AccessDeniedHttpException('You are not allowed to send messages here');
}
```
  Используются `AccessDeniedHttpException` (403), `NotFoundHttpException` (404), `BadRequestHttpException` (400).
- Отсутствие записи — `findOrFail()` / `firstOrFail()`.
- Ошибка логина — `ValidationException::withMessages(['email' => 'Incorrect login or password.'])` (`AuthController`).
- Нарушенные инварианты и сбои инфраструктуры — SPL с ведущим `\`: `\LogicException` (`Events/MessageSent`), `\InvalidArgumentException` (`AddMessageDialogDto`, `DateOfBirth`), `\RuntimeException` (`MessageIndex::bulk()`, `UserRepository::uploadAvatar()`).
- `try/catch` в `app/` нет совсем: исключения всплывают до обработчика.
- Обработчик — `app/Exceptions/Handler.php`, привязан синглтоном в `bootstrap/app.php`. Это **старая структура приложения** (`new Application(...)`, `Http\Kernel`, `Console\Kernel`), а не `Application::configure()->withExceptions()`.
- Ошибки всегда JSON, даже без `Accept`: `Handler::shouldReturnJson()` возвращает `true`.

Форматы ответов (проверены по `tests/Feature/Api/ErrorsTest.php` и `DenyDeleted`):

| Случай | Тело |
|---|---|
| гость, 401 | `{"message": "Unauthenticated."}` |
| удалённый профиль, 403 | `{"message": "The account is deleted.", "code": "account_deleted"}` (middleware `deleted`) |
| валидация, 422 | `message` + `errors` по полям (стандарт Laravel) |
| 404 | есть `message` |

- Успех: `AbstractResource` добавляет `status: success`. `errorResponse()` там есть, но нигде не вызывается — ошибки через ресурсы не отдают.
- Джобы: `$tries = 5`, `$backoff = 5`, метод `failed(\Throwable $exception)` пишет `Log::error($exception->getMessage())`.
- Недоступный Logstash не роняет приложение: `FallbackGroupHandler` пишет в файл (`app/Utils/Logstash/Logger.php`).

## Imports

- Порядок: классы, затем функции, затем константы (`ordered_imports`); по одному `use` на строку.
- Классы приложения и vendor импортируются. Глобальные классы — **без `use`, с `\`**: `\RuntimeException`, `\Throwable`, `\DateTime`. `global_namespace_import` выключен, поэтому fixer стиль не выравнивает; исключения — `use Throwable` в `Handler`, `use Closure` в `DenyDeleted`, `PicsumImage`.
- `app/Http/Kernel.php` и `bootstrap/app.php` пишут полные имена inline (скелет Laravel).
- Алиасы нужны при конфликте модели и ресурса: `App\Models\User as UserModel` внутри ресурсов, `App\Http\Resources\User as UserResource` в контроллерах, `DialogResource`, `MessageResource`, `MessageSentResource`.
- `use function` — только в `PicsumImage`. В остальном коде часть функций вызывается с `\`: `\count`, `\is_string`, `\array_map`, `\sprintf`, `\mb_strtolower`. Правило `native_function_invocation` требует `\` для `@compiler_optimized`; `strict: false` не убирает лишние. Поэтому стиль смешан (`\implode` в `EditSaveRequest`, `implode` в `Email`; `\basename` в `UserRepository`, `basename` в `E2e\Reset`) — окончательно решает `make cs-check`.
- Carbon импортируют двумя способами: `Illuminate\Support\Carbon` в моделях и ресурсах, `Carbon\Carbon` в репозиториях, сервисах, хелперах. Единого правила нет; следовать соседним файлам.
- Глобальные алиасы фасадов без `use` — только в `routes/` (`Route::`, `Broadcast::`). В классах фасад импортируют.

### Фасады против DI
- Через DI: репозитории (по интерфейсу), сервисы, `MessageIndex`, клиент Elasticsearch.
- Через фасады: `Auth`, `DB`, `Storage`, `Hash`, `Log`, `Cache`, `Schema`, `RateLimiter`.
- Через хелперы: `config()`, `response()`, `event()`, `dispatch()`, `bcrypt()`, `storage_path()`. `env()` в `app/` не вызывают — только в `config/`.

## Паттерны

**Поток запроса:** маршрут → `FormRequest` → контроллер → сервис и/или репозиторий → `Resource`. Маршруты — `routes/api.php`, `[Controller::class, 'method']`, группы `throttle:auth`, `auth`, `['auth', 'deleted']`. Изменения — только `POST` (`dialogs/delete`), чтение — `GET`.

**Тонкий контроллер, транзакция снаружи.** `DB::transaction` открывает контроллер, а не сервис или репозиторий:
```php
// app/Http/Controllers/Api/MessagesController.php
$message = DB::transaction(fn() => $this->sendService->send($user->id, $request->getDialogId(), $request->getText()));
event(new MessageSent(Dialog::query()->findOrFail($request->getDialogId())));

return new MessageResource($message)->response()->setStatusCode(JsonResponse::HTTP_CREATED);
```
Событие отправляется после транзакции. Пользователь — `$this->currentUser()` из `BaseApiController` (только за middleware `auth`).

**Внедрение зависимостей.** Конструктор, если зависимость нужна нескольким методам (`MessagesController`, `DialogsController`); аргумент метода — в `ProfileController`, `AuthController::register()`, `handle()` джоб и команд.

**FormRequest.** `authorize()` всегда `true` (права проверяют контроллер и сервис), `rules()` — массив правил; строковый формат `'required|string'` остался только в `EditSaveRequest`. Данные отдают типизированные геттеры:
```php
// app/Http/Requests/Message/SearchRequest.php
public function getText(): string
{
    return $this->string('text')->toString();
}
```
Старый вариант — `$this->post('text')` в `SendRequest`. Общая логика — трейт `HasDateOfBirth` с `withValidator()`; нормализация email — `prepareForValidation()`.

**Без FormRequest** — `DialogsController::chunk/delete/restore`: `Request` + атрибут Scramble `#[BodyParameter('id', required: true, type: 'int')]`.

**Resource.** Наследует `AbstractResource`; `toArray($request)` с `/** @var DialogModel $dialog */ $dialog = $this->resource;` и явным массивом camelCase-ключей. Соседние данные — через `->additional(['partner' => ..., 'owner' => ...])`. Пустой успешный ответ — `new EmptyResource($request)`. Чужой профиль перед выдачей проходит через `new Visibility($user)->getUser()` — **обязательный шаг приватности**.

**Репозиторий.** Интерфейс + реализация, `bind` в `RepositoriesServiceProvider`. Запросы — `Model::query()->select([...])->with([...])` с явными колонками, `orderByDesc('created_at')->orderByDesc('id')`. Удалённые партнёры подгружаются через `withoutGlobalScope(SoftDeletingScope::class)`. Массовое обновление в обход событий Eloquent — `DB::table(new Message()->getTable())`. Простые чтения (`findOrFail`) контроллеры и сервисы делают прямо через модель: репозиторий не единственная точка доступа.

**Сервис.** Один публичный метод-действие (`send`, `delete`, `register`), без интерфейса. `RegisterService` принимает FormRequest, `SendService` и `DeleteService` — скаляры и массивы.

**Джобы и очередь.** Ставит репозиторий, с именованной очередью и после коммита:
```php
// app/Repositories/Message/MessageRepository.php
dispatch(new MessageAddToIndex($message)
    ->onQueue('messageAddToIndex')
    ->afterCommit()
);
```
`MessageAddToIndex` — `ShouldBeUnique` с `uniqueId()`; зависимости приходят в `handle(MessageIndex $messageIndex)`.

**События.** `MessageSent implements ShouldBroadcast`: `PrivateChannel`, `broadcastAs(): 'message-sent'`, полезная нагрузка — Resource. Своих слушателей нет.

**Модели.** `$fillable`, `SoftDeletes`, `HasFactory`, трейт `TimestampsFormat` (`Dialog`, `Message`). `User` наследует `Model` + `Authenticatable`, а не базовый `User` Laravel. Мутатор — `setEmailAttribute()` (email в нижнем регистре). `$casts` нет.

**Конфиги.** Значения из `config/*.php`; для своей интеграции — отдельный файл и провайдер (`config/elasticsearch.php` + `ElasticsearchServiceProvider`). Провайдеры регистрируются в `config/app.php` (`bootstrap/providers.php` нет).

**Миграции.** Именованные классы (`Init`, `CreateFailedJobsTable`), есть `up(): void` / `down(): void`.

**Тесты.** Наследуют `Tests\TestCase`, который проверяет, что БД — `social_test`, индекс — `messages_test`, и делает `Storage::fake()`. `RefreshDatabase`/`DatabaseTransactions` не используются: записи создают фабриками в `setUp()` и удаляют `forceDelete()` в `tearDown()`. Провайдеры данных — `#[DataProvider('...')]`. Моков Mockery нет, встречаются `Event::fake()`, `UploadedFile::fake()`.

## Форматирование

`.php-cs-fixer.php` (весь репозиторий, кроме `vendor`, `storage`, `bootstrap/cache`, `.worktrees`; плюс `artisan`; risky разрешены). Наборы: `@Symfony`, `@PER-CS2x0`, `@PHP8x5Migration`. Переопределения:

| Правило | Значение на практике |
|---|---|
| `yoda_style` | `false` по всем видам: пишут `$x === null` |
| `concat_space` | один пробел: `'a' . $b` |
| `declare_strict_types` | обязательно |
| `types_spaces` | `single`: `string \| false` |
| `use_arrow_functions` | замыкание с одним `return` → `fn` |
| `ordered_imports` | class, function, const |
| `global_namespace_import` | выключено |
| `fully_qualified_strict_types` | выключено |
| `native_function_invocation` | `\` для `@compiler_optimized`, `strict: false` |
| `modernize_strpos`, `modernize_types_casting`, `is_null`, `logical_operators` | `str_contains`, `(int)`, `=== null`, `&&`/`\|\|` |
| `self_accessor` | `self` вместо имени своего класса |
| `combine_consecutive_issets`, `combine_nested_dirname`, `no_useless_sprintf`, `no_homoglyph_names`, `array_indentation` | включены |
| `fopen_flags` | `b_mode: true` |
| `no_superfluous_phpdoc_tags` | `mixed` можно оставить, лишние `@param` удаляются, `{@inheritDoc}` не трогается |
| `phpdoc_no_alias_tag` | `@type` → `@var`, `@link` → `@see` |
| `method_argument_space` | `on_multiline: ignore` |
| `phpdoc_align`, `phpdoc_summary`, `phpdoc_to_comment`, `protected_to_private`, `single_line_throw`, `increment_style`, `heredoc_indentation`, `single_line_comment_spacing`, `no_multiline_whitespace_around_double_arrow`, `nullable_type_declaration_for_default_null_value` | выключены |

В коде также видно: `fn(` и `fn() =>` без пробела после `fn`; пустое тело — `{}` на той же строке; каждый трейт отдельным `use`; висячая запятая в многострочных массивах есть всегда, в многострочных вызовах — не всегда.

`phpcs.xml` (`app`, `database`, `routes`, `tests`) — только метрики, форматирование не проверяет:
- цикломатическая сложность метода: предупреждение выше **10**, ошибка выше **20**;
- вложенность: предупреждение выше **5**, ошибка выше **10**.

Команды (в контейнере `app`): `make cs-fix`, `make cs-check`, `make phpcs`, `make phpstan`, `make lint` (все три), `make test`, `make check` (lint + тесты + `openapi-check`). CI гоняет те же проверки. При изменении маршрута, запроса или ресурса нужно обновить `docs/openapi.json` через `make openapi`: CI сравнивает файл с экспортом (`--fail-on-unknown`).

## Антипаттерны / чего в проекте не делают

- Не подавляют PHPStan: ни baseline, ни `ignoreErrors`, ни `@phpstan-ignore`.
- Не пишут нестрогих сравнений, `empty()`, yoda-условий.
- Не заводят своих классов исключений и не ловят исключения в `app/`.
- Не используют Policies/Gates (`$policies` пуст) и `authorize()` в запросах для прав: владельца сверяют вручную (`$dialog->owner_id !== $user->id` → 403).
- Не отдают модель напрямую — только через Resource; не рендерят страницы (`routes/web.php` нет, API только JSON).
- Не используют enum, `readonly class`, `casts`, новую структуру `Application::configure()`; вводить их попутно не стоит, это отдельное решение.
- Не читают `env()` вне `config/`.
- Не ставят джобы индексации без `afterCommit()`.
- Не запускают тесты на рабочих данных: `TestCase` бросает `\RuntimeException`.

### Неровности, которые не надо копировать
- `Dto/User/SaveDto.php` (`getDateOfBirth()`) и `EventServiceProvider::boot()` — лишние пустые строки.
- `UserRepository` вызывает `getFirstname()`, а метод DTO — `getFirstName()`: работает только из-за нечувствительности PHP к регистру.
- `RegisterRequest` описывает `@property $day_of_birth`, хотя поля называются `dayOfBirth`.
- `MessageRepositoryInterface::searchInDialog(... $sort)` против `$sortCode` в реализации.
- `@depends` в docblock (13 мест в `tests/`): PHPUnit 13, предположительно, не читает метаданные из docblock; для новых тестов — атрибуты, как `#[DataProvider]`.
- `setUp()`/`tearDown()` в тестах объявлены `public`, в базовом `TestCase` `setUp()` — `protected`.
