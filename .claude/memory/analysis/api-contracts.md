# API-контракты — проект social

Статический анализ кода, ничего не запускалось. Пометки: «тест: X» — поведение закреплено тестом; «фреймворк» — поведение Laravel/Scramble по умолчанию, vendor не читался; «предположение» — не проверено.

## 1. Откуда берутся маршруты

- Каркас старого стиля: `bootstrap/app.php` только связывает `App\Http\Kernel`, `App\Console\Kernel`, `App\Exceptions\Handler`. `withRouting/withMiddleware/withExceptions` **нет**, `bootstrap/providers.php` **нет** (провайдеры — в `config/app.php`).
- `app/Providers/RouteServiceProvider.php::mapApiRoutes()` подключает `routes/api.php`: префикс `api`, middleware-группа `api`. `routes/web.php` нет, страниц нет: неизвестный URL (в том числе `/`) — JSON 404 (тест: ErrorsTest).
- Middleware и алиасы регистрируются в `app/Http/Kernel.php`, лимиты — в `RouteServiceProvider::configureRateLimiting()`.
- `routes/channels.php` подключает `app/Providers/BroadcastServiceProvider.php`; `routes/console.php` пуст.
- nginx (`deploy/docker/nginx/snippets/spa.conf`) отдаёт Laravel только `/api`, `/broadcasting`, `/docs/api`, `/docs/api.json`; остальное — SPA и файлы. API-маршрут вне `/api` снаружи недоступен.
- Методы только GET (чтение) и POST (любое изменение). PUT/PATCH/DELETE не используются. Версионирования, имён маршрутов и route model binding нет.

## 2. Таблица эндпоинтов (19)

Все — с группой `api`. Контроллеры — `App\Http\Controllers\Api\*`.

Доступ (обозначения из `docs/react-migration.md`, 4.2): **Г** — гость; **В** — `auth`, включая пользователя с удалённым профилем; **А** — `auth` + `deleted`.

| Метод | Путь | Контроллер@метод | Доступ | Вход | Успех | Свои ошибки (по коду) |
|---|---|---|---|---|---|---|
| GET | `/api/csrf-cookie` | замыкание | Г | — | 204, cookie `XSRF-TOKEN` | — |
| POST | `/api/auth/login` | AuthController@login | Г + `throttle:auth` | `User\LoginRequest` | 200 `User` | 422, 429 |
| POST | `/api/auth/register` | AuthController@register | Г + `throttle:auth` | `User\RegisterRequest` | 201 `User` | 422, 429 |
| POST | `/api/auth/logout` | AuthController@logout | В | — | 204 | — |
| GET | `/api/me` | AuthController@me | В | — | 200 `User` | — |
| POST | `/api/profile/restore` | ProfileController@restore | В | — | 200 `User` | — |
| GET | `/api/profiles/{id}` | ProfileController@show | А | `id` в пути | 200 `User` + `isCurrentUser` | 404 |
| POST | `/api/profile/delete` | ProfileController@delete | А | — | 200 `User` | — |
| POST | `/api/profile/edit/save` | ProfileController@editSave | А | `User\EditSaveRequest`, multipart | 200 `User` | 422 |
| POST | `/api/profile/settings/save` | ProfileController@settingsSave | А | `User\SettingsSaveRequest` | 200 `User` | 422 |
| POST | `/api/profile/settings/change-password` | ProfileController@changePassword | А | `User\ChangePasswordRequest` | 200 `User` | 422 |
| GET | `/api/dialogs/chunk` | DialogsController@chunk | А | query `offset` | 200 `Dialog[]` + `owner: User` | — |
| GET | `/api/dialogs/{id}` | DialogsController@show | А | `id` в пути | 200 `DialogDetails` | 403 чужой, 404 нет или удалён |
| POST | `/api/dialogs/delete` | DialogsController@delete | А | `id` без валидации | 200 `EmptyResource` | 403 |
| POST | `/api/dialogs/restore` | DialogsController@restore | А | `id` без валидации | 200 `EmptyResource` | 403 |
| GET | `/api/messages/search` | MessagesController@search | А | `Message\SearchRequest` | 200 `Message[]` + `partner`, `owner` (если есть результаты) | 422 |
| GET | `/api/messages/chunk` | MessagesController@chunk | А | `Message\ChunkRequest` | 200 `Message[]` + `partner`, `owner` | 422, 404 чужой или нет |
| POST | `/api/messages/delete` | MessagesController@delete | А | `Message\DeleteRequest` | 200 `EmptyResource` | 422, 400, 403, 404 |
| POST | `/api/messages/send` | MessagesController@send | А | `Message\SendRequest` | 201 `Message` | 422, 403, 404 |

Общие для групп: 401 (В, А), 403 `account_deleted` (А), 419 (все POST), 429 (все, лимит `api`).

`{id}` ограничен `->where('id', '[0-9]{1,18}')`, чтобы значение помещалось в bigint; `abc` и слишком длинный id дают 404 (тест: ProfileTest, DialogTest). Для новых числовых параметров пути повторять это ограничение.

Вне `routes/api.php`:
- `/broadcasting/auth` — `Broadcast::routes()` без аргументов, то есть группа `web` (фреймворк); в openapi.json не входит.
- `/docs/api`, `/docs/api.json` — Scramble UI, по `docs/react-migration.md` только в окружении `local`.

Эндпоинтов создания диалога и поиска пользователей нет.

## 3. Аутентификация, сессии, CSRF

- Guard по умолчанию `web`, драйвер `session` (`config/auth.php`). Guard `api` тоже `session` и в маршрутах не используется. Sanctum, Passport и токенов нет.
- Сессия: Redis (`config/session.php`), 120 минут, cookie `<slug APP_NAME>_session`, `http_only`, `same_site=lax`; `secure` по умолчанию false (`SESSION_SECURE_COOKIE`).
- Группа `api` **не stateless**: `EncryptCookies` → `AddQueuedCookiesToResponse` → `StartSession` → `VerifyCsrfToken` → `throttle:api` → `bindings`.
- `app/Providers/CustomUserProvider.php` снимает `SoftDeletingScope`: удалённый пользователь может войти и остаётся вошедшим (тест: AuthTest).
- `app/Http/Middleware/DenyDeleted.php` (алиас `deleted`) отвечает 403 `{"message":"The account is deleted.","code":"account_deleted"}`. Он полагается на `Auth::user()`, поэтому ставится только после `auth`.
- Логин: `Auth::attempt($request->getCredentials())`, email в нижнем регистре. Неверная пара — `ValidationException` с ключом `email`, то есть **422, не 401**.
- Регистрация: `RegisterService::register()` → `Auth::login()` → 201.
- `Auth::attempt/login` сами обновляют id сессии и CSRF-токен (комментарий в AuthController; тест: AuthTest). Логаут: `Auth::logout()`, `invalidate()`, `regenerateToken()`.
- Текущий пользователь в контроллере — `$this->currentUser()` из `BaseApiController`, только за `auth`.

CSRF (`app/Http/Middleware/VerifyCsrfToken.php`, наследник `PreventRequestForgery`; тест: CsrfTest):
- клиент зовёт `GET /api/csrf-cookie`, читает `XSRF-TOKEN` (не HttpOnly) и шлёт заголовок `X-XSRF-TOKEN`;
- `Sec-Fetch-Site: same-origin` проходит без токена; `same-site` и `cross-site` без токена — 419;
- исключений (`$except`) нет, GET не проверяется;
- CSRF стоит раньше `auth`: гостевой POST без токена получит 419, а не 401 (следует из порядка в Kernel, тестом не закреплено);
- в обычных тестах фреймворк проверку пропускает, `CsrfTest` включает её подменой `runningUnitTests()`.

Лимиты: `api` — 300/мин на id пользователя или IP; `auth` — 10/мин на пару email + IP. На login/register действуют оба. 429 приходит с `Retry-After`.

Авторизация объектов: Policy и Gate не используются (`$policies` пуст), `FormRequest::authorize()` везде `true`. Владение проверяется вручную:
- сравнение `owner_id` с id пользователя и `throw new AccessDeniedHttpException('You are not allowed to …')` в контроллере (`DialogsController`) или сервисе (`SendService`, `DeleteService`);
- либо фильтр по `owner_id` в запросе (`MessageRepository::chunk/searchInDialog`).

## 4. Валидация входа

- FormRequest лежат в `app/Http/Requests/{Message,User}/`, имя — `<Действие>Request` без имени домена: 9 классов и трейт `User\HasDateOfBirth`.
- Два эндпоинта валидации не имеют: `dialogs/delete` и `dialogs/restore` берут `(int) $request->post('id')`. Нет `id` → 0 → владелец null → **403, а не 422**; несуществующий диалог — тоже 403. `dialogs/chunk` читает `$request->integer('offset')`.
- Каноническая форма: `authorize(): bool`, `rules(): array` с PHPDoc `@return array<string, mixed>`, затем типизированные геттеры (`getDialogId(): int`, `getText(): string`). Контроллер берёт данные геттерами, `validated()` не используется.
- Правила пишутся массивами; только `EditSaveRequest` — строками через `|`. Для нового кода — массивы.
- Имена полей — camelCase (`dialogId`, `firstName`). Исключения: `password_confirmation`, `new_password`, `new_password_confirmation`.

| Класс | Правила |
|---|---|
| Message\ChunkRequest | `dialogId` required integer; `offset` integer |
| Message\SearchRequest | `dialogId` required integer; `text` required string; `offset` integer 0..9980 (предел окна Elasticsearch) |
| Message\SendRequest | `dialogId` required integer; `text` required string (без max) |
| Message\DeleteRequest | `ids` required array; `ids.*` required integer |
| User\LoginRequest | `email`, `password` required string |
| User\RegisterRequest | `email` required email unique; `password` required string confirmed (**без min**); `firstName` 2..255; `lastName` ≤255; части даты nullable |
| User\EditSaveRequest | имена как выше; `about` nullable string; `avatar` nullable image, mimes jpeg/png/jpg/gif, ≤2048 КБ |
| User\SettingsSaveRequest | `visibilityMode` required, 0/1/2; `email` nullable email unique кроме себя (пустой = не менять) |
| User\ChangePasswordRequest | `password` + `MatchCurrentPassword`; `new_password` min:6 + `NotMatchCurrentPassword`; `new_password_confirmation` same:new_password |

- Нормализация email в нижний регистр — `prepareForValidation()` (Register, SettingsSave) или геттер (Login).
- Дата рождения — три поля; проверка в `HasDateOfBirth::withValidator()`, ошибка под ключом **`date`**, которого нет среди полей запроса. Пустое поле = даты нет.
- `app/Rules/*` реализуют старый контракт `Illuminate\Contracts\Validation\Rule` (`passes/message`).
- Глобально работают `TrimStrings` и `ConvertEmptyStringsToNull`. От обрезки исключены только `password` и `password_confirmation`. Поэтому `new_password` обрезается, а `password` при входе — нет: пароль с пробелами по краям, заданный через change-password, при входе не совпадёт (вывод из кода, теста нет).
- `new_password_confirmation` не required: по схеме поле необязательное; пропуск поля проходит проверку (фреймворк).

## 5. Формат успешных ответов

- Ресурсы — `app/Http/Resources/`, без суффикса `Resource` и без подкаталогов, наследуют `AbstractResource` (→ `JsonResource`). В контроллере при конфликте с моделью — алиас: `use App\Http\Resources\User as UserResource`.
- `toArray($request): array` получает модель через `/** @var XModel $x */ $x = $this->resource;` и отдаёт camelCase-ключи. Модели напрямую не возвращаются.
- Обёртка `data` стандартная. `AbstractResource` в конструкторе добавляет `"status": "success"` рядом с `data`.
- `status` есть **не всегда**: `->additional([...])` заменяет массив целиком (фреймворк), а `X::collection()` создаёт коллекцию без него. Его нет в `profiles/{id}`, `dialogs/chunk`, `messages/chunk`, `messages/search` и во вложенных ресурсах. В схеме поля нет вовсе, SPA его не читает. Полагаться на `status` нельзя.
- `errorResponse()` нигде не вызывается; ошибки идут через исключения.

```jsonc
// один ресурс
{ "data": { "id": 1, "firstName": "…" }, "status": "success" }
// коллекция с соседними объектами: ->additional(['partner' => new Partner(…), 'owner' => new Owner(…)])
{ "data": [ … ], "partner": { … }, "owner": { … } }
// EmptyResource (удаление, восстановление)
{ "data": [], "status": "success" }
```

| Ресурс | Поля |
|---|---|
| User | id, firstName, lastName, dayOfBirth, monthOfBirth, yearOfBirth, about, avatar, email, visibilityMode, deletedAt |
| Partner | id, firstName, lastName, avatar, visibilityMode |
| Owner | id, firstName, lastName, avatar |
| Dialog | id, partner, message (Message или null), deletedAt, updatedAt |
| DialogDetails | id, partner, channel (string или null) |
| Message | id, type (true — исходящее), text, readAt, createdAt, updatedAt |
| MessageSent | id, dialogId, ownerId, text, createdAt — только для события, не для HTTP |

- Пагинация: `offset` в query, порция 20 (`CHUNK_SIZE` в репозиториях). `meta`, `links`, `total` и `paginate()` нет; размер порции клиенту не сообщается. Сортировка стабильная: дата и `id` по убыванию.
- `email` всегда замаскирован (`Email::obfuscateEmail`), даже в `/me` и для самого владельца.
- **Приватность:** чужого пользователя отдавать только через `new Visibility($user)->getUser()` (`app/Helpers/User/Visibility.php`), который скрывает поля по `visibility_mode` и для удалённых. Метод меняет атрибуты модели в памяти — после него модель нельзя сохранять.
- Удалённый собеседник загружается с `withoutGlobalScope(SoftDeletingScope::class)` или `withTrashed()`.
- Коды: 200; 201 через `->response()->setStatusCode(JsonResponse::HTTP_CREATED)` (register, send); 204 через `response()->noContent()` (logout, csrf-cookie).
- Возвращаемый тип: `JsonResource`; `JsonResponse` для 201; `Response` для 204.

## 6. Формат ошибок

`app/Exceptions/Handler.php` меняет одно: `shouldReturnJson()` всегда `true` — JSON даже без `Accept`. Своего конверта ошибок нет, `render/report` вызывают родителя.

| Код | Источник | Тело |
|---|---|---|
| 400 | `BadRequestHttpException` (сообщения из разных диалогов, `DeleteService`) | `{message}` |
| 401 | `auth` | ровно `{"message":"Unauthenticated."}` |
| 403 | `AccessDeniedHttpException` | `{message}` |
| 403 | `DenyDeleted` | `{message, code: "account_deleted"}` — единственный `code` в API |
| 404 | `findOrFail`, `NotFoundHttpException`, нет маршрута | `{message}` |
| 419 | CSRF | `{message}` |
| 422 | FormRequest, `ValidationException::withMessages` | `{message, errors: {поле: [тексты]}}` |
| 429 | throttle | `{message}` + `Retry-After` |

- При `APP_DEBUG=true` к не-422/401 ошибкам добавляются `exception`, `file`, `line`, `trace` (фреймворк): в тестах для 403/404 проверять статус и `message`, а не точное тело.
- Тексты английские. Доменных классов исключений нет, бросаются Symfony `HttpException` — в том числе из сервисов.
- Чужой объект обрабатывается по-разному: `dialogs/{id}`, `dialogs/delete|restore`, `messages/send|delete` — 403; `messages/chunk` — 404; `messages/search` — 200 с пустым `data`. Для нового эндпоинта выбор фиксировать явно.

## 7. Scramble и docs/openapi.json

- Пакет `dedoc/scramble ^0.13.55` в `require-dev`. `config/scramble.php` задаёт только отличия: `export_path`, версию, заголовок, `dev_tools.enabled=false`. Кастомных расширений и вызовов `Scramble::…` в `app/` нет.
- `make openapi` — `scramble:export --fail-on-unknown`; `make openapi-check` — экспорт во временный файл и `diff`; входит в `make check`. В CI проверка идёт в `ci.yml` после миграций.
- **Нужна мигрированная БД**: типы атрибутов моделей Scramble читает из схемы (комментарий в `ci.yml`).
- Файл руками не править, менять в одном коммите с кодом. Пути в нём без `/api` (сервер — `https://social.local/api`), `operationId` = `<контроллер>.<метод>`, тег — имя контроллера.

Что чем описывается:

| Часть схемы | Источник в коде |
|---|---|
| Тело или query | `rules()` в FormRequest; для GET — query-параметры |
| Тип, не выводимый из правила | PHPDoc над ключом: `/** @var int\|null */`, `/** @var 0\|1\|2 */` |
| multipart | правило `image` (EditSaveRequest) |
| Параметр без FormRequest | `$request->integer('offset')`; для тела — `#[BodyParameter('id', required: true, type: 'int')]` |
| Схема ответа | `toArray()` + `/** @var Model $x */` + `@property` в модели |
| Тип поля, который не вывелся | `/** @var int\|null */` над ключом (`Resources/User.php`) |
| Описание поля | обычный `//` над ключом (`DialogDetails.channel`) |
| Соседние с `data` поля | `->additional([...])` прямо в методе контроллера |
| 201, 204 | `setStatusCode(JsonResponse::HTTP_CREATED)`, `noContent()` |
| Описание операции | PHPDoc над маршрутом-замыканием (`csrf-cookie`) |

Имя схемы — короткое имя класса (`DeleteRequest`, `User`). Второй класс с таким же коротким именем в другом каталоге даст коллизию или переименование (предположение) — называть уникально, например `DialogDeleteRequest`.

### Сверка routes ↔ openapi.json

Набор «метод + путь» совпадает полностью: 19 из 19. Расхождения — в кодах и полях:

| Где | Код возвращает | В схеме нет |
|---|---|---|
| все эндпоинты А | 403 `account_deleted` | этого тела и поля `code` (нигде) |
| все POST | 419 | 419 (нигде) |
| все | 429 (лимит `api`) | указан только у login и register |
| `profiles/{id}` | 404 | 404 |
| `messages/chunk` | 404 | 404 |
| `messages/send` | 403 | 403 |
| `messages/delete` | 400, 403, 404 | всех трёх |
| одиночные ресурсы | `status: "success"` | поля `status` |
| вся спецификация | cookie-сессия + CSRF | `security` и `securitySchemes` |

Закономерность: в схему попали исключения, брошенные прямо в методе контроллера (`AccessDeniedHttpException`, `Dialog::query()->findOrFail()`); брошенные в сервисах, приватных методах и через `withTrashed()->findOrFail()` — нет. `make openapi-check` этого не ловит: он сравнивает файл с выводом Scramble, а не с поведением. По `docs/react-migration.md` это принято осознанно: в схеме обязательны тела успешных ответов и 422, остальные ошибки SPA различает по статусу.

## 8. Realtime (Laravel Reverb)

- Один канал: `routes/channels.php` → `dialog.{dialogId}.{partnerDialogId}`, класс `app/Broadcasting/DialogChannel.php`. `join()` пускает, если пользователь владеет одной из двух неудалённых копий диалога.
- Имя канала считает только `Dialog::getChannelName()`: `dialog.<меньший id>.<больший id>`, `null`, пока у собеседника нет копии (создаётся при первой отправке). Клиент получает его из `GET /api/dialogs/{id}` → `data.channel`, без префикса `private-`; сам id не сортирует.
- Одно событие: `app/Events/MessageSent.php` (`ShouldBroadcast`, `PrivateChannel`), имя `message-sent`. На клиенте Echo слушать как `.message-sent` (предположение: стандартное правило Echo для `broadcastAs`).
- Данные: `{"receiverMessage": {id, dialogId, ownerId, text, createdAt}}` — копия сообщения **получателя** (`dialogId` и `ownerId` его). `data` и `status` внутри нет (`resolve()` в DialogTest).
- Отправляется из `MessagesController@send` через `event(...)` после `DB::transaction`. `toOthers()` не используется: событие видят обе стороны.
- Доставка через очередь: `ShouldBroadcast` → RabbitMQ `default` → сервис `queue` → Reverb. После правки события — `docker compose restart queue reverb`.
- Авторизация `/broadcasting/auth` идёт через группу `web` (сессия + CSRF), **без `auth` и `deleted`**: пользователь с удалённым профилем не отсекается этим middleware.
- В openapi.json событий нет. Тип `MessageSentEvent` во фронтенде пишется вручную: изменение `Resources/MessageSent.php` ломает клиента незаметно для `openapi-check`.
- Транслируется только новое сообщение; удаление и прочтение — нет.
- В тестах `BROADCAST_CONNECTION=null`; событие проверяют `Event::fake([MessageSent::class])` и `broadcastOn()->name`. Теста на `DialogChannel` и `/broadcasting/auth` в `tests/` не найдено.

## 9. Чек-лист: новый эндпоинт

1. **Доступ и путь.** Г, В или А; GET для чтения, POST для изменения; путь в стиле соседей (`dialogs/chunk`, `messages/send`).
2. **Маршрут** в `routes/api.php` в нужной группе, `[XController::class, 'method']`. Для А — группа `['auth', 'deleted']`. Числовой `{id}` — `->where('id', '[0-9]{1,18}')`. Перебираемое действие гостя — `throttle:auth` или свой `RateLimiter::for`.
3. **FormRequest** в `app/Http/Requests/<Домен>/`: правила массивом, camelCase, типизированные геттеры, `@var` там, где тип не следует из правила. Не повторять `(int) $request->post('id')` из DialogsController. Новые поля-пароли добавить в `TrimStrings::$except`.
4. **Контроллер** наследует `BaseApiController`: `$this->currentUser()`, данные через геттеры, запись — в `DB::transaction`, логика — в сервисе или репозитории.
5. **Владение объектом** проверить явно (`AccessDeniedHttpException` или фильтр по `owner_id`); `authorize()` этого не делает.
6. **Ресурс** — наследник `AbstractResource`, `/** @var Model $x */`, camelCase. Чужие пользователи — через `Visibility`. Нет данных в ответе — `EmptyResource`.
7. **Ответ:** 200 — ресурс; 201 — `->response()->setStatusCode(JsonResponse::HTTP_CREATED)`; 204 — `noContent()`. Соседние объекты — `->additional([...])` в самом методе контроллера.
8. **Список:** `offset` + `CHUNK_SIZE` 20, вторая сортировка по `id`, для `offset` правило `min:0`.
9. **Realtime** (если нужно): событие `ShouldBroadcast` + `broadcastAs()`, канал в `routes/channels.php` с классом в `app/Broadcasting/`, отправка после транзакции.
10. **Тест** в `tests/Feature/Api/<Имя>Test.php` (наследник `Tests\TestCase`, `actingAs`, своя очистка в `tearDown`): успех со структурой `data`, 401, 403 для удалённого профиля, чужой объект, 404, 422.
11. **Схема:** `make openapi`, просмотреть diff: путь, тело, код успеха, поля ответа, нет лишних `string`. Ошибки из сервисов в схему сами не попадут — перечислить их в описании задачи.
12. **Проверка:** `make check` (lint + test + openapi-check). `docs/openapi.json` — в том же коммите.
13. **Фронтенд** — отдельный репозиторий: после изменения схемы там выполняют `make api-sync`. Удаление или переименование поля, смена типа или кода — ломающее изменение, предупредить явно.
