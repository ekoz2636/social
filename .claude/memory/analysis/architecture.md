# Архитектура backend: social

Статический анализ кода (ничего не запускалось). Всё ниже проверено чтением файлов; непроверенное помечено «предположение». REST-контракт, схема БД, тесты и docker/CI здесь только в той мере, в какой нужны для связей между классами.

## 1. Общая картина

- Монолит Laravel 13, **только JSON API**: `/api/*`, авторизация каналов `/broadcasting/auth`, документация Scramble `/docs/api`. Blade-страниц и `routes/web.php` нет, интерфейс — SPA в `../social-frontend`.
- Каркас приложения **старого образца** (до Laravel 11): `app/Http/Kernel.php`, `app/Console/Kernel.php`, `app/Exceptions/Handler.php`, провайдеры в `config/app.php`. `bootstrap/app.php` создаёт `Application` вручную и биндит ядра. `bootstrap/providers.php` **нет**; `Application::configure()->withMiddleware()` не используется.
- Деление по техническим слоям, внутри слоя — по сущности: `User`, `Dialog`, `Message`. Модулей и bounded contexts нет.
- Предметная модель: диалог хранится **двумя зеркальными записями** `Dialog` (по одной на участника, связь через `partner_dialog_id`), сообщение — двумя записями `Message` (`OUTGOING = true` у отправителя, `INCOMING = false` у получателя). У каждой записи есть `owner_id` — на нём держится весь контроль доступа.

## 2. Карта `app/`

| Каталог | Назначение | Файлы |
|---|---|---|
| `Http/Controllers/Api` | Все контроллеры. Базовый `BaseApiController` (метод `currentUser(): User`) | `AuthController`, `DialogsController`, `MessagesController`, `ProfileController` |
| `Http/Requests/{User,Message}` | FormRequest: правила и типизированные геттеры (`getDialogId()`, `getText()`) | 9 классов и трейт `User/HasDateOfBirth` |
| `Http/Resources` | JSON-представления, плоский каталог; базовый `AbstractResource` | `User`, `Partner`, `Owner`, `Dialog`, `DialogDetails`, `Message`, `MessageSent`, `EmptyResource` |
| `Http/Middleware` | Своё по смыслу только `DenyDeleted`, остальное — наследники классов фреймворка | 6 |
| `Services/{Message,User}` | Сценарии: `SendService`, `DeleteService`, `RegisterService` | 3 |
| `Services/Elasticsearch` | `MessageIndex` — единственная обёртка клиента Elasticsearch | 1 |
| `Repositories/{User,Dialog,Message}` | Пара «интерфейс + Eloquent-реализация» на сущность | 6 |
| `Dto/{User,Dialog}` | `SaveDto`, `SettingsSaveDto`, `AddMessageDialogDto` | 3 |
| `Models` | `User`, `Dialog`, `Message`: связи, `$fillable`, PHPDoc-свойства, немного поведения | 3 |
| `Helpers/User` | Правила предметной области: `Visibility`, `Avatar`, `DateOfBirth` | 3 |
| `Jobs` | Синхронизация индекса: `MessageAddToIndex`, `MessagesDeleteFromIndex` | 2 |
| `Events`, `Broadcasting` | `MessageSent` (broadcast), `DialogChannel` (доступ к каналу) | 2 |
| `Rules` | `MatchCurrentPassword`, `NotMatchCurrentPassword` | 2 |
| `Console/Commands` | `Elasticsearch/CreateIndex`, `E2e/Reset` | 2 |
| `Utils` | Утилиты без предметной логики: `Email`, `Randomize`, `Logstash/Logger`, `Faker/Provider/PicsumImage` | 4 |
| `Traits` | `TimestampsFormat` (формат дат моделей `Dialog` и `Message`) | 1 |
| `Providers` | См. раздел 4 | 8 |

Нет каталогов `Policies`, `Listeners`, `Observers`, `Actions`, `Enums`, `Notifications`, `Contracts`, своих классов исключений.

## 3. Слои и путь запроса

```
nginx → public/index.php → App\Http\Kernel (глобальные middleware)
  → группа 'api': EncryptCookies, AddQueuedCookies, StartSession, VerifyCsrfToken, throttle:api, bindings
  → routes/api.php: 'auth' → 'deleted' (DenyDeleted)
  → FormRequest (валидация, геттеры)
  → Controller (Api\*)  ── граница транзакции: DB::transaction
      ├─► Service (SendService, DeleteService, RegisterService)
      │     └─► RepositoryInterface ─► Eloquent-модель / DB::table
      ├─► RepositoryInterface напрямую (простой CRUD: ProfileController, DialogsController)
      └─► Model::query() напрямую (чтение, проверка владельца)
             MessageRepository ─► MessageIndex (поиск, синхронно)
                               └► dispatch(Job)->afterCommit() ─► RabbitMQ ─► MessageIndex ─► Elasticsearch
  → event(MessageSent) после транзакции ─► очередь default ─► Reverb
  → JsonResource (AbstractResource) → JSON
```

### Где живёт логика

- **Сервисы** — сценарии, затрагивающие несколько сущностей или репозиториев. `SendService::send(int $userId, int $dialogId, string $text): Message` проверяет владельца, при отсутствии зеркального диалога создаёт его, пишет две копии сообщения и обновляет `updated_at` обоих диалогов. Метод один, публичный, назван глаголом.
- **Репозитории** — запросы и запись. `MessageRepository` также ставит в очередь индексацию: `add()` и `massDelete()` вызывают `dispatch(...)`. `UserRepository` работает и с файлами аватаров через `Storage`.
- **Контроллеры** тонкие, но держат: транзакции, отправку события, проверку владельца в `DialogsController`, применение `Visibility` перед ресурсом.
- **Модели**: связи и мелкое поведение — `Dialog::getChannelName()`, `User::isCurrent()`, `User::fillDefaultAttributes()`, мутатор `setEmailAttribute()` (нижний регистр: PostgreSQL сравнивает строки с учётом регистра).
- **Helpers\User\Visibility** — правила приватности. `new Visibility($user)->getUser()` скрывает поля чужого профиля и **меняет переданную модель на месте**: после вызова её нельзя сохранять.

### Транзакции

Границу ставит контроллер, а не сервис и не репозиторий:

```php
$message = DB::transaction(fn() => $this->sendService->send($user->id, $request->getDialogId(), $request->getText()));
// read after sending: SendService creates the partner dialog if it did not exist
event(new MessageSent(Dialog::query()->findOrFail($request->getDialogId())));
```

Так сделано в `MessagesController::{send,delete}` и `ProfileController::{editSave,changePassword,settingsSave}`. Без явной транзакции: `DialogsController::{delete,restore}`, `ProfileController::{delete,restore}`, регистрация (одиночные записи). Задачи ставятся с `->afterCommit()`, событие отправляется после транзакции.

### Фактические зависимости (по `use App\...`)

| Слой | Использует |
|---|---|
| Controllers | Requests, Resources, Dto, Services, интерфейсы Repositories, Models, Helpers, Events |
| Services\Message | интерфейсы Repositories, Dto, Models |
| Services\User\RegisterService | `RegisterRequest`, `Helpers\User\DateOfBirth`, `User` (без репозитория) |
| Services\Elasticsearch\MessageIndex | `Message`, клиент Elastic |
| Repositories | Models, Dto, Helpers (`Avatar`), Jobs, `MessageIndex` |
| Jobs | `MessageIndex`, `Message` |
| Dto\User | свой FormRequest (`createFromRequest`), `DateOfBirth` |
| Events\MessageSent | `Http\Resources\MessageSent`, `Dialog`, `Message` |
| Resources | Models, Helpers, `Utils\Email`, другие Resources |
| Models | Traits, `Helpers\User\{Avatar,Visibility}` |
| Helpers\User\Visibility | `User` (взаимная зависимость с моделью) |

Чего в `app/` нет ни разу: сервис или репозиторий, зависящий от контроллера; репозиторий, зависящий от FormRequest или Resource; модель, вызывающая сервис, репозиторий или задачу; конкретный класс репозитория вне `RepositoriesServiceProvider`; `Elastic\Elasticsearch\Client` вне `ElasticsearchServiceProvider` и `MessageIndex`.

## 4. DI и провайдеры

Регистрация — массив `providers` в `config/app.php` (`ServiceProvider::defaultProviders()->merge([...])`).

| Провайдер | Что делает |
|---|---|
| `RepositoriesServiceProvider` | `bind` трёх интерфейсов репозиториев на реализации (не singleton) |
| `ElasticsearchServiceProvider` | `singleton` для `Client` (hosts, retries из конфига) и `MessageIndex` (клиент + имя индекса `elasticsearch.indices.messages`) |
| `AuthServiceProvider` | `Auth::provider('CustomUserProvider', ...)`; `$policies` пуст |
| `RouteServiceProvider` | группа `api` с префиксом `api`; лимиты `api` (300/мин на пользователя или IP) и `auth` (10/мин на email + IP) |
| `BroadcastServiceProvider` | `Broadcast::routes()` и `routes/channels.php` |
| `EventServiceProvider` | только стандартное `Registered` → `SendEmailVerificationNotification` |
| `AppServiceProvider` | пуст |
| `CustomUserProvider` | **не сервис-провайдер**, а наследник `EloquentUserProvider`: находит и мягко удалённых пользователей, чтобы они могли войти и восстановить профиль |

Как получают зависимости:
- Конструктор: `DialogsController`, `MessagesController`, `SendService`, `DeleteService`, `MessageRepository`, `MessageIndex`.
- Параметр метода: `ProfileController` (`UserRepositoryInterface $userRepository`), `AuthController::register(RegisterService)`, `handle(MessageIndex $messageIndex)` у задач и `CreateIndex`.
- Фасады — для инфраструктуры: `Auth`, `DB`, `Storage`, `Log`, `Cache`, `Hash`. Хелперы: `dispatch()`, `event()`, `response()`, `config()`, `bcrypt()`. `app()` и `resolve()` в `app/` и `routes/` не вызываются.
- Репозитории — всегда через интерфейс; сервисы — через конкретный класс, интерфейсов у них нет.

Два стиля конструкторов: `private readonly` в сигнатуре (`MessageIndex`, `MessageRepository`) и явные свойства с присваиванием (контроллеры, `SendService`, `DeleteService`, все DTO).

## 5. Асинхронность

### Очереди (RabbitMQ)

- Соединение `rabbitmq` в `config/queue.php`; `.env.example`: `QUEUE_CONNECTION=rabbitmq`, значение по умолчанию в конфиге — `sync`. В тестах (`phpunit.xml`) и контейнере `app-e2e` — `sync`.
- Имя очереди задаётся в месте отправки:

```php
dispatch(new MessageAddToIndex($message)
    ->onQueue('messageAddToIndex')
    ->afterCommit()
);
```

- Воркер (`docker-compose.yml`, сервис `queue`) слушает **явный список**: `--queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`. Новая очередь без правки этой команды обрабатываться не будет. Воркер держит код в памяти: после правок PHP нужен `docker compose restart queue`.
- Шаблон задачи: `ShouldQueue`, `public int $tries = 5; public int $backoff = 5;`, данные в приватных свойствах, зависимость в `handle()`, `failed()` пишет `Log::error($exception->getMessage())`. `MessageAddToIndex` ещё и `ShouldBeUnique` (`uniqueId()` = id сообщения).
- Неудачные задачи: `database-uuids`, таблица `failed_jobs`.

### Broadcasting (Reverb)

- Событие одно: `App\Events\MessageSent implements ShouldBroadcast`, имя для клиента `message-sent`, `PrivateChannel`, тело — публичное свойство `receiverMessage` (ресурс `MessageSent`). Очередь не указана, значит `default`.
- Конструктор принимает диалог **отправителя**, сам ищет последнее сообщение зеркального диалога и бросает `LogicException`, если его нет.
- Имя канала считает только `Dialog::getChannelName()`: `dialog.{меньший id}.{больший id}`, `null` до первой отправки. То же значение отдаёт клиенту ресурс `DialogDetails` (`channel`). В других местах имя собирать нельзя.
- Доступ: `routes/channels.php` → `App\Broadcasting\DialogChannel::join()` — пользователь владеет одной из двух копий диалога.
- Событие не попадает в OpenAPI: тип для фронтенда пишется вручную (`docs/react-migration.md`, 4.2), поэтому изменение его тела — изменение контракта без автоматической проверки.

### Слушатели и планировщик

Своих слушателей нет, `schedule()` пуст, `routes/console.php` пуст.

## 6. Интеграции

### Elasticsearch

- Конфиг `config/elasticsearch.php`: `hosts`, `retries`, `indices.messages` (в тестах `messages_test`, в e2e `messages_e2e`).
- `MessageIndex`: `recreate()`, `add(iterable)`, `delete(array $ids)`, `refresh()`, `search(...): int[]`. Маппинг — константа `PROPERTIES`, набор колонок для выборки — `COLUMNS`. Ошибки bulk превращаются в `RuntimeException`, асинхронный клиент запрещён `LogicException`.
- Поиск: `MessageRepository::searchInDialog()` получает из индекса только id, затем читает строки из PostgreSQL с условием `owner_id` текущего пользователя. Elasticsearch — вторичный индекс, источник данных и прав доступа — PostgreSQL.
- Наполнение: задачи при записи; полное пересоздание — `elasticsearch:createIndex` (порции по 1000 через `chunkById`).

### Redis

- `CACHE_DRIVER=redis`, `SESSION_DRIVER=redis`, соединения `default` (БД 0), `cache` (1), `session` (2).
- **Прикладного кэширования нет**: `Cache` вызывается один раз, `Cache::flush()` в `E2e\Reset`. Кэш нужен фреймворку: лимиты запросов и блокировка `ShouldBeUnique` (предположение: через хранилище по умолчанию, vendor не читался).

### Логи (ELK)

- `.env.example`: `LOG_CHANNEL=logstash`. Канал `logstash` — `custom`, `via` = `App\Utils\Logstash\Logger`: TCP-сокет, формат `LogstashFormatter`, таймаут 2 с, при недоступности — файл `storage/logs/logstash-fallback-*.log` (14 дней). Правило из кода: логирование не должно ломать приложение.
- Прикладной код пишет в лог только в `failed()` задач, без контекста (`message_id`, `ids`). `Log::withContext` и сквозного идентификатора запроса нет.

### Файлы

Аватары — через `Storage` на диске по умолчанию (`FILESYSTEM_DRIVER=public`), пути только из `Helpers\User\Avatar`; запись и удаление — в `UserRepository`.

## 7. Сквозное

### Аутентификация и middleware

- Сессия в cookie, guard `web` (по умолчанию) и `api` — оба `session`, провайдер `CustomUserProvider`. Sanctum и токены осознанно отвергнуты (`docs/react-migration.md`, 3.1).
- `VerifyCsrfToken` (наследник `PreventRequestForgery`) стоит в группе `api`; `GET /api/csrf-cookie` ставит cookie.
- Псевдонимы — в `Kernel::$middlewareAliases`. Уровни доступа в `routes/api.php`: без входа (`throttle:auth`), `auth` (выход, `me`, восстановление профиля), `auth` + `deleted` (всё остальное).
- `DenyDeleted` отвечает 403 с `code: account_deleted` — единственный машинный код ошибки в API.

### Авторизация

Policies и gates нет, `authorize()` во всех FormRequest возвращает `true`. Проверка — сравнение `owner_id` вручную:

| Где | Как |
|---|---|
| `SendService`, `DeleteService` | `AccessDeniedHttpException` |
| `DialogsController::{show,delete,restore}` | `AccessDeniedHttpException` |
| `MessageRepository::{chunk,searchInDialog}` | условие `where('owner_id', $user->id)`, пользователь из `Auth::user()` |
| `MessagesController::getPartner()` | `where('owner_id', ...)->findOrFail()` → 404 |
| `DialogChannel` | `exists()` по `owner_id` |

### Ошибки

- `Handler::shouldReturnJson()` всегда `true`: ответы об ошибках — JSON даже без `Accept`.
- Сервисы бросают HTTP-исключения Symfony (`AccessDenied…`, `BadRequest…`, `NotFoundHttpException`); неверный вход — `ValidationException::withMessages()`. Программные ошибки — `LogicException`, `InvalidArgumentException`, `RuntimeException`.

### Конфигурация

- `env()` — только в `config/*.php`, в `app/` и `routes/` его нет. Типизированное чтение: `config()->string(...)`, `->integer(...)`, `->array(...)`.
- Свои файлы: `config/elasticsearch.php`, `config/scramble.php` (только отличия от значений пакета), канал `logstash` в `config/logging.php`.

### Команды

- `elasticsearch:createIndex` — пересоздаёт индекс.
- `e2e:reset` — уничтожает данные, поэтому сначала сверяет `REQUIRED_CONFIG` (окружение, БД, индекс, Redis) и отказывается работать вне e2e. При смене этих ключей конфигурации правится и список.
- Команды подхватываются из `app/Console/Commands` автоматически (`$this->load`).

### Проверки, влияющие на код

PHPStan level 9 (Larastan), цикломатическая сложность ≤ 10, вложенность ≤ 5, `declare(strict_types=1)`, PHP-CS-Fixer. OpenAPI (`docs/openapi.json`) строится по коду: при изменении API — `make openapi`, файл коммитится вместе с кодом.

## 8. Куда класть новый код

| Нужно | Куда |
|---|---|
| Эндпоинт | `routes/api.php` (группа по уровню доступа) → `Http/Controllers/Api`, наследник `BaseApiController`; пользователь — `$this->currentUser()` |
| Входные данные | `Http/Requests/{Сущность}/*Request` с типизированными геттерами |
| Ответ | наследник `AbstractResource`; ключи camelCase; без тела — `EmptyResource` |
| Сценарий на несколько сущностей | `Services/{Сущность}/{Действие}Service`, внедрение интерфейсов репозиториев |
| Запрос или запись в БД | метод в `{Сущность}RepositoryInterface` и реализации; новый репозиторий — `bind` в `RepositoriesServiceProvider` |
| Набор данных между слоями | `Dto/{Сущность}`, фабрика `createFromRequest` / `createFromModel` |
| Фоновая работа | `Jobs`; `onQueue` + `afterCommit` в месте отправки; новую очередь добавить в команду воркера в `docker-compose.yml` |
| Realtime | `Events` (`ShouldBroadcast`), канал в `Broadcasting` и `routes/channels.php`; отправка после транзакции |
| Внешний клиент | обёртка в `Services/{Система}`, `singleton` в своём провайдере, параметры в `config/{система}.php`, провайдер — в `config/app.php` |
| Предметное правило пользователя | `Helpers/User`; без предметной логики — `Utils` |
| Middleware | класс в `Http/Middleware`, псевдоним в `Http/Kernel.php` (не в `bootstrap/app.php`) |

Правила, которые выводятся из кода:
1. Репозитории внедряются только через интерфейс.
2. Клиент Elasticsearch используется только внутри `MessageIndex`; поиск возвращает id, данные читаются из PostgreSQL с проверкой `owner_id`.
3. Любая операция над `Dialog` и `Message` проверяет `owner_id`.
4. Запись сообщения затрагивает обе копии и `updated_at` обоих диалогов: отправка идёт через `SendService`, а не через `MessageRepository::add()` напрямую. Удаление действует только на копию владельца.
5. Создание и удаление сообщений — через `MessageRepository`, иначе индекс разойдётся с БД: наблюдателей модели нет.
6. Чужой профиль отдаётся только через `new Visibility($user)->getUser()`; удалённого собеседника загружают явно (`withTrashed()` или `withoutGlobalScope(SoftDeletingScope::class)`).
7. Транзакцию открывает контроллер; задачи — `afterCommit()`, события — после неё.
8. Репозитории и `Services\Message` не принимают `Request` — только скаляры, модели и DTO.
9. `env()` вне `config/` не вызывается.

## 9. Несоответствия и долги

- **Граница репозиториев нарушена**: `DialogsController`, `MessagesController::{send,getPartner}`, `ProfileController::show`, `SendService`, `DeleteService`, `RegisterService` обращаются к моделям напрямую. Строгого правила «модель только через репозиторий» нет.
- `RegisterService::register(RegisterRequest $request)` зависит от HTTP-слоя и минует `UserRepository`; у обновления профиля для этого есть DTO.
- Текущий пользователь берётся по-разному: параметром (`SendService`) и из `Auth::user()` (`DeleteService`, `MessageRepository`, `User::isCurrent()`). Второе привязывает код к HTTP-контексту: в задаче или команде пользователя не будет.
- `MessageSent` ищет «последнее сообщение» зеркального диалога, а не получает конкретное: при одновременных отправках в один диалог два события могут нести одно и то же сообщение.
- `MessageRepository::searchInDialog()`: параметр назван `$sort` в интерфейсе и `$sortCode` в реализации; порядок действует на выборку id, но итоговый запрос всегда `orderByDesc('created_at')`.
- `ProfileController::editSave`: файл аватара удаляется и сохраняется внутри `DB::transaction`; откат БД файлы не вернёт.
- `RegisterRequest`: PHPDoc описывает `$day_of_birth`, `$month_of_birth`, `$year_of_birth`, а поля запроса — `dayOfBirth`, `monthOfBirth`, `yearOfBirth`.
- `/broadcasting/auth` не проходит через `DenyDeleted`: `Broadcast::routes()` вызван без параметров, `DialogChannel` удалённый профиль не проверяет.
- Нигде не вызывается `AbstractResource::errorResponse()`. `Utils\Randomize`, `Utils\Faker` и `Avatar::getAvatarPublicPath()` лежат в `app/`, но нужны только фабрикам и сидерам.
- `config/services.php` и часть `config/{queue,logging,cache}.php` — неиспользуемые заготовки Laravel (Stripe, SQS, Mailgun, Slack).

## 10. Документация и код

- `readme.md` описывает установку, проверки, логи и OpenAPI; про слои там ничего нет. С кодом в части логов и Scramble согласован.
- `docs/react-migration.md` (разделы 3.1, 3.3, 4.2) — источник решений: отдельное SPA, сессия + CSRF, имя канала считает сервер. С кодом сходится. Отличие: документ описывает явный `session()->regenerate()` при входе, а в `AuthController` его нет — комментарий класса говорит, что это делают `Auth::attempt()` и `Auth::login()`.
- `docs/react-migration-analysis.md` описывает состояние **до** миграции (Blade, Vue, `routes/web.php`, удалённые контроллеры). Как описание текущей архитектуры не использовать.
- `docs/local/architecture.xlsx` не прочитан (двоичный файл, не отслеживается git).
