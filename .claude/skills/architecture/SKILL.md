---
name: "architecture"
description: "Архитектурные паттерны и структура проекта"
user-invocable: false
---

# Skill: Architecture — social

## Стек

- Язык: PHP 8.5
- Фреймворк: Laravel 13 (каркас старого образца)
- БД: PostgreSQL 19, Eloquent
- Кэш и сессии: Redis
- Очереди: RabbitMQ; realtime: Laravel Reverb; поиск: Elasticsearch; логи: ELK

Только JSON API: `/api/*`, `/broadcasting/auth`, Scramble `/docs/api`. Blade и `routes/web.php` нет; SPA — отдельный репозиторий `../social-frontend`, граница — `docs/openapi.json`.

## Каркас приложения

Образца до Laravel 11: `app/Http/Kernel.php` (middleware и алиасы), `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, провайдеры в `config/app.php`, маршруты и лимиты в `RouteServiceProvider`. `bootstrap/app.php` создаёт `Application` вручную. `bootstrap/providers.php` нет. **Не предлагать `Application::configure()->withMiddleware()/withRouting()/withExceptions()`.**

## Структура модулей

Деление по техническим слоям, внутри слоя — по сущности (`User`, `Dialog`, `Message`). Модулей и bounded contexts нет.

```
app/
  Http/Controllers/Api    контроллеры, базовый BaseApiController::currentUser()
  Http/Requests/{User,Message}  FormRequest с типизированными геттерами
  Http/Resources          плоский каталог, базовый AbstractResource
  Http/Middleware         своё по смыслу — только DenyDeleted
  Services/{Message,User} SendService, DeleteService, RegisterService
  Services/Elasticsearch  MessageIndex — единственная обёртка клиента ES
  Repositories/{User,Dialog,Message}  интерфейс + Eloquent-реализация
  Dto/{User,Dialog}       SaveDto, SettingsSaveDto, AddMessageDialogDto
  Models                  User, Dialog, Message
  Helpers/User            Visibility, Avatar, DateOfBirth
  Jobs                    MessageAddToIndex, MessagesDeleteFromIndex
  Events, Broadcasting    MessageSent, DialogChannel
  Rules                   MatchCurrentPassword, NotMatchCurrentPassword
  Console/Commands        Elasticsearch/CreateIndex, E2e/Reset
  Utils                   Email, Randomize, Logstash/Logger, Faker
  Traits                  TimestampsFormat
  Providers
```

Нет `Policies`, `Listeners`, `Observers`, `Actions`, `Enums`, `Notifications`, `Contracts`, своих классов исключений.

## Цепочка зависимостей

```
nginx → public/index.php → Http\Kernel
  → группа api: EncryptCookies, AddQueuedCookies, StartSession, VerifyCsrfToken, throttle:api, bindings
  → routes/api.php: auth → deleted (DenyDeleted)
  → FormRequest
  → Controller            граница транзакции: DB::transaction
      ├─► Service ─► RepositoryInterface ─► модель / DB::table
      ├─► RepositoryInterface напрямую (простой CRUD)
      └─► Model::query() напрямую (чтение, проверка владельца)
             MessageRepository ─► MessageIndex (поиск, синхронно)
                               └► dispatch(Job)->afterCommit() ─► RabbitMQ ─► MessageIndex
  → event(MessageSent) после транзакции ─► очередь default ─► Reverb
  → Resource → JSON
```

### Где живёт логика
- **Сервисы** — сценарии на несколько сущностей; один публичный метод-глагол, без интерфейса. `SendService::send(int $userId, int $dialogId, string $text): Message` проверяет владельца, при отсутствии создаёт зеркальный диалог, пишет две копии сообщения и обновляет `updated_at` обоих диалогов.
- **Репозитории** — запросы и запись. `MessageRepository::add()/massDelete()` ставят джобы индексации; `UserRepository` работает и с файлами аватаров.
- **Контроллеры** тонкие, но держат транзакции, отправку события, проверку владельца в `DialogsController`, применение `Visibility`.
- **Модели** — связи и мелкое поведение: `Dialog::getChannelName()`, `User::isCurrent()`, `User::fillDefaultAttributes()`, `setEmailAttribute()`.
- **`Visibility`** — приватность: `new Visibility($user)->getUser()` скрывает поля чужого профиля и **меняет модель на месте** — после вызова её не сохраняют.

### Транзакции

```php
$message = DB::transaction(fn() => $this->sendService->send($user->id, $request->getDialogId(), $request->getText()));
// read after sending: SendService creates the partner dialog if it did not exist
event(new MessageSent(Dialog::query()->findOrFail($request->getDialogId())));
```

С транзакцией: `MessagesController::{send,delete}`, `ProfileController::{editSave,changePassword,settingsSave}`. Без неё (одиночные записи): `DialogsController::{delete,restore}`, `ProfileController::{delete,restore}`, регистрация.

## DI Bindings

Провайдеры — массив `providers` в `config/app.php`.

| Провайдер | Что делает |
|-----------|------------|
| `RepositoriesServiceProvider` | `bind` трёх интерфейсов репозиториев |
| `ElasticsearchServiceProvider` | `singleton` клиента ES и `MessageIndex` (имя индекса из конфига) |
| `AuthServiceProvider` | `Auth::provider('CustomUserProvider', …)`; `$policies` пуст |
| `RouteServiceProvider` | группа `api`; лимиты `api` 300/мин и `auth` 10/мин |
| `BroadcastServiceProvider` | `Broadcast::routes()`, `routes/channels.php` |
| `EventServiceProvider` | только стандартное `Registered` |
| `AppServiceProvider` | пуст |

`CustomUserProvider` — не сервис-провайдер, а `EloquentUserProvider`, находящий и мягко удалённых.

- Репозитории — только по интерфейсу; сервисы — по конкретному классу.
- Зависимость через конструктор или аргумент метода (`ProfileController`, `AuthController::register()`, `handle()` джоб и команд).
- Фасады — для инфраструктуры (`Auth`, `DB`, `Storage`, `Log`, `Cache`, `Hash`); `app()` и `resolve()` в `app/` не вызываются.
- `env()` — только в `config/`; типизированное чтение `config()->string(...)`.

## Routes / Endpoints

Доступ: Г — гость, В — `auth` (включая удалённый профиль), А — `auth` + `deleted`.

| Метод | Путь | Handler | Middleware |
|-------|------|---------|-----------|
| GET | `/api/csrf-cookie` | замыкание | Г |
| POST | `/api/auth/login` | AuthController@login | Г, `throttle:auth` |
| POST | `/api/auth/register` | AuthController@register | Г, `throttle:auth` |
| POST | `/api/auth/logout` | AuthController@logout | В |
| GET | `/api/me` | AuthController@me | В |
| POST | `/api/profile/restore` | ProfileController@restore | В |
| GET | `/api/profiles/{id}` | ProfileController@show | А |
| POST | `/api/profile/delete` | ProfileController@delete | А |
| POST | `/api/profile/edit/save` | ProfileController@editSave | А |
| POST | `/api/profile/settings/save` | ProfileController@settingsSave | А |
| POST | `/api/profile/settings/change-password` | ProfileController@changePassword | А |
| GET | `/api/dialogs/chunk` | DialogsController@chunk | А |
| GET | `/api/dialogs/{id}` | DialogsController@show | А |
| POST | `/api/dialogs/delete` | DialogsController@delete | А |
| POST | `/api/dialogs/restore` | DialogsController@restore | А |
| GET | `/api/messages/search` | MessagesController@search | А |
| GET | `/api/messages/chunk` | MessagesController@chunk | А |
| POST | `/api/messages/delete` | MessagesController@delete | А |
| POST | `/api/messages/send` | MessagesController@send | А |

Числовой `{id}` — `->where('id', '[0-9]{1,18}')`. Только GET и POST. Маршрут вне `/api` и `/broadcasting` nginx отдаст SPA.

## Ключевые абстракции

- Зеркальная модель: две записи `Dialog` (связь `partner_dialog_id`) и две записи `Message` (`OUTGOING = true` у отправителя, `INCOMING = false` у получателя); контроль доступа — по `owner_id`.
- `AbstractResource` — наследник `JsonResource`, добавляет `status: success` (есть не во всех ответах).
- `MessageIndex` — `recreate()`, `add()`, `delete()`, `refresh()`, `search(): int[]`.
- Канал `dialog.<меньший id>.<больший id>` считает только `Dialog::getChannelName()`; доступ — `DialogChannel::join()`; событие `message-sent` (его тела в OpenAPI нет).

## Паттерны: куда класть новый код

| Нужно | Куда |
|-------|------|
| Эндпоинт | `routes/api.php` (группа по доступу) → `Http/Controllers/Api`, наследник `BaseApiController` |
| Входные данные | `Http/Requests/<Сущность>/*Request` с типизированными геттерами |
| Ответ | наследник `AbstractResource`, camelCase; без тела — `EmptyResource` |
| Сценарий на несколько сущностей | `Services/<Сущность>/<Действие>Service` |
| Запрос/запись в БД | метод в `<Сущность>RepositoryInterface` и реализации; новый репозиторий — `bind` |
| Данные между слоями | `Dto/<Сущность>`, `createFromRequest` / `createFromModel` |
| Фоновая работа | `Jobs`; `onQueue` + `afterCommit`; новую очередь — в `docker-compose.yml` |
| Realtime | `Events` (`ShouldBroadcast`), `Broadcasting` + `routes/channels.php`; после транзакции |
| Внешний клиент | `Services/<Система>`, `singleton` в своём провайдере, `config/<система>.php` |
| Правило про пользователя | `Helpers/User`; без предметной логики — `Utils` |
| Middleware | `Http/Middleware`, алиас в `Http/Kernel.php` |

## Правила зависимостей

1. Репозитории внедряются только через интерфейс.
2. Клиент Elasticsearch — только внутри `MessageIndex`; поиск возвращает id, данные читаются из PostgreSQL с проверкой `owner_id`.
3. Любая операция над `Dialog` и `Message` проверяет `owner_id` вручную (`authorize()` везде `true`).
4. Отправка — через `SendService`, не `MessageRepository::add()` напрямую; удаление — только копия владельца.
5. Создание и удаление сообщений — через `MessageRepository`, иначе индекс разойдётся с БД.
6. Чужой профиль — через `Visibility`; удалённого собеседника грузят явно (`withTrashed()` / `withoutGlobalScope(SoftDeletingScope::class)`).
7. Транзакцию открывает контроллер; джобы — `afterCommit()`, события — после неё.
8. Репозитории и `Services\Message` не принимают `Request`.
9. Сервис и репозиторий не зависят от контроллера; репозиторий — от FormRequest и Resource; модель не вызывает сервис, репозиторий или джобу.

Где в проекте встречаются два стиля (конструкторы, прямой `Model::query()` или репозиторий, пользователь параметром или через `Auth::user()`, две Carbon), в новом коде следуй соседним файлам модуля.

## Антипаттерны и долги (не копировать)

- Граница репозиториев нестрогая: `DialogsController`, `MessagesController`, `ProfileController::show`, сервисы местами ходят в модели напрямую.
- `RegisterService::register(RegisterRequest)` зависит от HTTP-слоя и минует `UserRepository`.
- `Auth::user()` в `DeleteService`, `MessageRepository`, `User::isCurrent()` — в джобе или команде пользователя не будет.
- `MessageSent` берёт «последнее сообщение» зеркального диалога: при одновременных отправках два события могут нести одно и то же.
- `searchInDialog()`: параметр `$sort` в интерфейсе, `$sortCode` в реализации; итог всегда `orderByDesc('created_at')`.
- `ProfileController::editSave` меняет файл аватара внутри транзакции: откат файлы не вернёт.
- `/broadcasting/auth` не проходит через `DenyDeleted`, `DialogChannel` удалённый профиль не проверяет.
- `AbstractResource::errorResponse()` не используется.
- `docs/react-migration-analysis.md` описывает состояние до миграции.
