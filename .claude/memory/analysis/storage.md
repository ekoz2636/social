# Хранилища данных: social

Статический анализ кода от 2026-12-28. К живой БД, Redis, RabbitMQ и Elasticsearch не подключались: фактическая схема рабочей базы не проверена.
Метки: «предположение» — вывод, не подтверждённый кодом; «фреймворк» — известное поведение Laravel, исходники `vendor/` не читались.

## 1. Карта

| Хранилище | Назначение | Где в коде |
|---|---|---|
| PostgreSQL 19 | основные данные: `users`, `dialogs`, `messages`, `failed_jobs` | `database/migrations/`, `app/Models/`, `app/Repositories/` |
| Redis (predis) | кэш и счётчики throttle (БД 1), сессии (БД 2) | `config/{database,cache,session}.php` |
| RabbitMQ | очереди `default`, `messageAddToIndex`, `messagesDeleteFromIndex` | `config/queue.php`, `app/Jobs/` |
| Elasticsearch 9.6 | поиск по тексту сообщений, хранит только индексируемую копию | `app/Services/Elasticsearch/MessageIndex.php`, `config/elasticsearch.php` |
| Файлы (`Storage`) | аватары `images/avatars/*`; в `users.avatar` лежит URL | `app/Repositories/User/UserRepository.php`, `app/Helpers/User/Avatar.php` |

Окружения (данные не пересекаются):

| Окружение | БД | Индекс ES | Redis DB (default/cache/session) | Очередь |
|---|---|---|---|---|
| рабочее (`.env.example`) | `homestead` | `messages` | 0 / 1 / 2 | `rabbitmq` |
| PHPUnit (`phpunit.xml`) | `social_test` | `messages_test` | кэш и сессии в `array` | `sync` |
| e2e (`app-e2e` в `docker-compose.yml`) | `social_e2e` | `messages_e2e` | 10 / 11 / 12 | `sync` |

## 2. Схема PostgreSQL

Миграций две: `2021_02_11_043643_init.php` (users, dialogs, messages) и `2021_08_25_042248_create_failed_jobs_table.php`.
`dateTime` = `timestamp(0) without time zone` (фреймворк). `created_at`/`updated_at` в трёх основных таблицах — **NOT NULL без default** (объявлены явно, не через `timestamps()`): вставка в обход Eloquent обязана задать их сама.

### users
| Колонка | Тип в миграции | NULL | Примечание |
|---|---|---|---|
| id | bigIncrements | нет | PK |
| first_name, last_name | string (255) | нет | |
| email | string (255) | нет | UNIQUE; регистрозависимо, нижний регистр обеспечивает мутатор модели |
| password | string | нет | bcrypt, хешируется вызывающим кодом |
| avatar | string | нет | default нет, см. `User::fillDefaultAttributes()` |
| date_of_birth | date | да | |
| about | text | да | |
| visibility_mode | unsignedSmallInteger | нет | 0 invisible, 1 private, 2 visible (`App\Helpers\User\Visibility`) |
| deleted_at | dateTime | да | soft delete |
| remember_token | rememberToken (100) | да | |
| created_at, updated_at | dateTime | нет | |

### dialogs
| Колонка | Тип | NULL | FK / индекс |
|---|---|---|---|
| id | bigIncrements | нет | PK |
| owner_id | unsignedBigInteger | нет | FK users.id, on delete не задан; покрыт UNIQUE |
| partner_id | unsignedBigInteger | нет | FK users.id, on delete не задан; INDEX |
| partner_dialog_id | unsignedBigInteger | да | FK dialogs.id **ON DELETE SET NULL**; INDEX |
| deleted_at | dateTime | да | soft delete |
| created_at, updated_at | dateTime | нет | `updated_at` = время последнего сообщения, по нему сортируется список |

UNIQUE(`owner_id`, `partner_id`) — действует и на мягко удалённые строки: удалённый диалог нужно восстанавливать, а не создавать заново.

### messages
| Колонка | Тип | NULL | FK / индекс |
|---|---|---|---|
| id | bigIncrements | нет | PK |
| dialog_id | unsignedBigInteger | нет | FK dialogs.id, on delete не задан; INDEX |
| owner_id | unsignedBigInteger | нет | FK users.id, on delete не задан; INDEX |
| partner_id | unsignedBigInteger | нет | FK users.id, on delete не задан; INDEX |
| type | boolean | нет | `Message::INCOMING=false`, `Message::OUTGOING=true` |
| text | longText (в PostgreSQL `text`) | нет | |
| read_at | dateTime | да | приложение пишет только `null`, см. раздел 9 |
| deleted_at | dateTime | да | soft delete |
| created_at, updated_at | dateTime | нет | |

### failed_jobs
`id` PK; `uuid` string UNIQUE; `connection`, `queue` text; `payload`, `exception` longText; `failed_at` timestamp default current. Модели нет.

### Связи и денормализация
```
users 1──* dialogs.owner_id        users 1──* messages.owner_id
users 1──* dialogs.partner_id      users 1──* messages.partner_id
dialogs 1──* messages.dialog_id
dialogs 0..1──0..1 dialogs.partner_dialog_id   (взаимные ссылки двух копий)
```
Главный инвариант: **у каждого участника своя копия диалога и своя копия каждого сообщения.**
- Диалог A→B (`owner=A, partner=B`) и диалог B→A ссылаются друг на друга через `partner_dialog_id`. Пока собеседнику не писали, второй копии может не быть (`partner_dialog_id = null`).
- Одно отправленное сообщение — две строки `messages`: OUTGOING в диалоге отправителя, INCOMING в диалоге получателя. Ссылки между этими строками **нет**.
- `messages.owner_id/partner_id` дублируют значения из `dialogs`; БД их согласованность не проверяет.
- Удаление диалога или сообщения касается только копии владельца.

Каскадов нет, поэтому физическое удаление идёт в порядке messages → dialogs → users (так устроены `tearDown()` в `tests/Feature/MessagesTest.php`).

## 3. Eloquent-модели

Все три — в `app/Models/`, имена таблиц стандартные (`$table` не задан), у всех `HasFactory` и `SoftDeletes`. **Ни в одной нет `casts`, local/global scopes, событий, observers.** `$timestamps = true` указан явно в Dialog и Message.

| Модель | fillable | Отношения | Прочее |
|---|---|---|---|
| `User` | first_name, last_name, email, avatar, date_of_birth, about, visibility_mode, password | `dialogs()` HasMany(owner_id), `messages()` HasMany(owner_id) | hidden: только `remember_token`; мутатор `setEmailAttribute` (`mb_strtolower`); `fillDefaultAttributes()`, `isCurrent()`; `Notifiable`; реализует `Authenticatable`, наследует `Model` |
| `Dialog` | owner_id, partner_id, partner_dialog_id, created_at, updated_at | `owner()`, `partner()` BelongsTo User; `messages()` HasMany; `latestMessage()` HasOne с `orderByDesc(created_at, id)` | `TimestampsFormat`; `getChannelName()` → `dialog.{min}.{max}` или null |
| `Message` | dialog_id, owner_id, partner_id, text, type, created_at, updated_at, read_at | `owner()`, `partner()` BelongsTo User; `dialog()` BelongsTo | `TimestampsFormat`; константы INCOMING/OUTGOING |

- `app/Traits/TimestampsFormat.php` (Dialog, Message; **не** User) задаёт формат `Y-m-d H:i:s` и переопределяет `fromDateTime()`.
- Отношения для `partner_dialog_id` нет: вторая копия берётся по id.
- Аутентификация: `config/auth.php` → `App\Providers\CustomUserProvider` снимает `SoftDeletingScope`, поэтому удалённый пользователь может войти; дальше его ограничивает middleware `deleted`.

### Соответствие миграциям
- Все колонки миграций описаны в `@property`, кроме `users.remember_token`. PHPDoc поддерживается вручную (PHPStan level 9 + Larastan).
- `deleted_at` не входит в fillable ни у одной модели. `new Dialog(['deleted_at' => …])` в обычном коде молча потеряет значение. В `DialogsTableSeeder` это работает только потому, что `db:seed` и фабрики выполняются без guard (фреймворк).
- `date_of_birth` в модели — `string|null` формата `Y-m-d`, не Carbon: `App\Http\Resources\User` разбирает его через `Carbon::createFromFormat`. Добавление каста `date` сломает этот код.
- `read_at` описан как `Carbon|null`, но каста нет: непустое значение придёт строкой.
- `password` не в `$hidden`; наружу модель отдаётся только через `app/Http/Resources/`.

## 4. Где и как пишутся запросы

Основное место — репозитории с интерфейсами `app/Repositories/{Dialog,Message,User}/*Repository{,Interface}.php`, привязка в `app/Providers/RepositoriesServiceProvider.php` (`bind`). Новый метод добавляется в интерфейс и реализацию.

Граница не строгая. Простые выборки есть и вне репозиториев:
- контроллеры: `DialogsController` (проверка владельца, `show`), `MessagesController::getPartner`, `ProfileController::show`;
- сервисы: `SendService`, `DeleteService` (проверка владельца), `RegisterService` (`$user->save()`);
- `app/Events/MessageSent.php`, `app/Broadcasting/DialogChannel.php`, artisan-команды.

### Повторяющиеся приёмы
- Старт через `Model::query()` или `Model::withTrashed()`; явный `select([...])` в списках. **Новую колонку, нужную в ответе, надо добавить в каждый такой `select`** (DialogRepository::chunk — основной запрос, `owner`, `partner`, `latestMessage`; MessageRepository::chunk и searchInDialog).
- Партнёр всегда грузится вместе с удалёнными: `'partner' => fn(BelongsTo $b) => $b->select([...'deleted_at'])->withoutGlobalScope(SoftDeletingScope::class)`. Без этого у диалога с удалённым собеседником `partner` будет null.
- `owner` грузится без снятия scope: владелец — текущий пользователь.
- Пагинация — `limit(CHUNK_SIZE = 20)->offset($offset)`, не `paginate()`. Порядок стабилен за счёт второй сортировки по `id`: диалоги `updated_at DESC, id DESC`, сообщения `created_at DESC, id DESC`.
- Массовые и «тихие» обновления — `DB::table(new Model()->getTable())`: не меняют `updated_at` автоматически и не вызывают события. Используется в `DialogRepository::create/updateUpdatedAt`, `MessageRepository::massDelete`. `massDelete` сам ставит `deleted_at` и не трогает `updated_at`.
- После отправки и удаления сообщений `dialogs.updated_at` пересчитывает `DialogRepository::updateUpdatedAt()` (без даты — по `latestMessage`, иначе `created_at` диалога).

### Транзакции
- Открываются в контроллере, а не в сервисе или репозитории: `MessagesController::send/delete`, `ProfileController::editSave/changePassword/settingsSave`.
- Событие `MessageSent` отправляется после транзакции; джобы ES — внутри, но с `->afterCommit()`.
- Блокировок (`lockForUpdate`, `sharedLock`, `Cache::lock`) в коде нет.
- Без транзакции: `profile/delete`, `profile/restore`, `dialogs/delete`, `dialogs/restore`, регистрация (по одной записи).

### Сырой SQL
Единственное место — `app/Console/Commands/E2e/Reset.php`: `ALTER SEQUENCE {table}_id_seq RESTART WITH 1000000` для `users`, `dialogs`, `messages`. `DB::raw`, `whereRaw`, `selectRaw` не используются.

### N+1
Защита — только явный `with([...])` в репозиториях. `Model::preventLazyLoading()` не включён (`AppServiceProvider` пуст), лишний запрос ничем не обнаружится.

## 5. Конвенции миграций

- Имя файла: `YYYY_MM_DD_HHMMSS_<snake_case>.php`; `declare(strict_types=1)`; **именованный класс** (`class CreateFailedJobsTable extends Migration`), не анонимный; `up(): void` и `down(): void`.
- Таблицы — множественное число, snake_case. FK: `unsignedBigInteger` + отдельный `foreign()->references()->on()`, не `foreignId()->constrained()`.
- Имена индексов не задаются (генерирует Laravel). Индекс под каждый FK пишется явно, с комментарием, что PostgreSQL сам его не создаёт; FK, стоящий первым в составном UNIQUE, отдельного индекса не получает.
- `down()` удаляет таблицы в порядке, обратном зависимостям, через `dropIfExists`.
- Data-миграций и миграций, меняющих существующие таблицы (`Schema::table`), нет — образца для них в проекте нет.
- **Прецедент правки применённой миграции:** коммит `386cabc` (2026-12-25) дописал пять индексов прямо в `init.php` (`dialogs.partner_id`, `dialogs.partner_dialog_id`, `messages.dialog_id/owner_id/partner_id`). В базе, где `init` выполнили раньше, этих индексов может не быть (не проверено). Для новых изменений нужна новая миграция: правка старой не дойдёт до существующих баз.

## 6. Фабрики и сидеры

| Файл | Что создаёт | Подводные камни |
|---|---|---|
| `UserFactory` | пользователь, пароль `000000`, случайный `visibility_mode` 0–2 | `deleted_at` заполнен с вероятностью 10%; состояние `withAvatar()` скачивает картинку (нужны сеть и каталог аватаров) |
| `DialogFactory` | диалог двух случайных существующих пользователей, `partner_dialog_id = null` | бросает исключение, если пользователей меньше двух; `deleted_at` в 10% случаев; может нарушить UNIQUE(owner, partner), если не задать пару |
| `MessageFactory` | сообщение | **нет `dialog_id`** — передавать обязательно; owner и partner по умолчанию — один и тот же первый пользователь; `deleted_at` в 20% случаев |

В тестах поэтому всегда явно передают `'deleted_at' => null`, `owner_id`, `partner_id`, `dialog_id`, а взаимные `partner_dialog_id` проставляют вручную после создания обеих копий.

Сидеры:
- `DatabaseSeeder` → `UsersTableSeeder` (50 пользователей `withAvatar`, нужна сеть) → `DialogsTableSeeder` (пары диалогов в `DB::transaction`) → `MessagesTableSeeder` (0–100 сообщений на пару, вставка через `DB::table('messages')->insert`). Индекс ES они не заполняют: `make db-install` после них запускает `elasticsearch:createIndex`.
- `E2eSeeder` — фиксированные данные Playwright; имена и тексты продублированы в `social-frontend/e2e/fixtures.ts`. Запускается через `e2e:reset`, а не из `DatabaseSeeder`.
- `e2e:reset` (`app/Console/Commands/E2e/Reset.php`) делает `Cache::flush`, `migrate:fresh`, сдвиг последовательностей, сидер и пересоздание индекса. Отказывается работать, если конфиг не соответствует e2e (`REQUIRED_CONFIG`).

## 7. Redis и RabbitMQ

### Redis
- Клиент `predis`, соединения `default` (БД `REDIS_DB`, 0), `cache` (`REDIS_CACHE_DB`, 1), `session` (`REDIS_SESSION_DB`, 2). Общего префикса ключей (`redis.options.prefix`) нет.
- Кэш: store `redis` → соединение `cache`, префикс `CACHE_PREFIX` или `{app_name}_cache`. Сессии: драйвер `redis`, соединение `session`, 120 минут.
- Прикладного кэширования данных **нет**: `Cache::` встречается только как `Cache::flush()` в `e2e:reset`. Кэш обслуживает лимиты запросов (`RouteServiceProvider`: `api` 300/мин, `auth` 10/мин) и блокировку `ShouldBeUnique` джобы `MessageAddToIndex` (фреймворк). Инвалидировать при изменении схемы нечего.

### RabbitMQ
- Драйвер `vladimir-yuldashev/laravel-queue-rabbitmq`, соединение `rabbitmq` в `config/queue.php`, очередь по умолчанию `RABBITMQ_QUEUE=default`. Если `QUEUE_CONNECTION` не задан, используется `sync`.
- Воркер — сервис `queue`: `queue:work --queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`. **Новую очередь надо добавить в эту команду**, иначе её никто не читает. После правок PHP воркер нужно перезапустить.
- У контейнера `rabbitmq` нет тома: пересоздание теряет невыполненные задания.

| Задание | Очередь | Повторы | Примечание |
|---|---|---|---|
| `App\Jobs\MessageAddToIndex` | `messageAddToIndex` | `$tries=5`, `$backoff=5` | `ShouldBeUnique` по id сообщения; `failed()` пишет в лог |
| `App\Jobs\MessagesDeleteFromIndex` | `messagesDeleteFromIndex` | `$tries=5`, `$backoff=5` | получает массив id; `failed()` пишет в лог |
| `App\Events\MessageSent` (broadcast) | `default` | `--tries=3` воркера | `ShouldBroadcast` |

- `$tries` джобы важнее `--tries` воркера (фреймворк). Имя очереди и `afterCommit()` задаются в месте отправки (`MessageRepository`), не в классе джобы.
- Упавшие задания: драйвер `database-uuids`, таблица `failed_jobs`.

## 8. Elasticsearch

- Клиент: официальный `elasticsearch/elasticsearch`, singleton в `app/Providers/ElasticsearchServiceProvider.php`; хост `ELASTICSEARCH_HOST`, `retries = 1`.
- Имя индекса: `config('elasticsearch.indices.messages')` ← `ELASTICSEARCH_MESSAGES_INDEX`, по умолчанию `messages`; передаётся в конструктор `MessageIndex`. Другого доступа к индексу в `app/` нет.
- Маппинг (`MessageIndex::PROPERTIES`): `text` — `text` с анализатором `standard` (без морфологии, русские словоформы не сводятся); `dialog_id` — `long`; `created_at` — `date`. Настройки шардов и алиасы не заданы. `_id` документа = `messages.id`.

**Создание:** `php artisan elasticsearch:createIndex` → `MessageIndex::recreate()` **удаляет индекс** и создаёт пустой, затем заливает неудалённые сообщения через `chunkById(1000)` с `select(MessageIndex::COLUMNS)` и делает `refresh()`. Пока идёт заливка, поиск неполон.

**Индексация:** только через джобы из `MessageRepository::add()` и `massDelete()`. Observers нет: сообщения, созданные фабрикой, сидером или `Message::create()`, в индекс не попадают. Ошибки `_bulk` превращаются в `RuntimeException`, и джоба повторяется.

**Поиск:** `MessageRepository::searchInDialog()` → `MessageIndex::search()`: `match` по `text` + фильтр `dialog_id`, сортировка по `created_at`, `_source: false`. Возвращаются id, строки читаются из PostgreSQL с условием `owner_id = текущий пользователь` (это и есть проверка доступа). `offset` ограничен 9980 в `SearchRequest` из-за окна в 10 000 результатов.

Удаление диалога индекс не меняет. Редактирования текста сообщений в приложении нет, поэтому нет и обновления документа (но `add()` с тем же id перезапишет его).

## 9. Замечания и риски (по чтению кода)

1. **`latestMessage` без `latestOfMany()`/`limit`.** При eager loading в `DialogRepository::chunk()` запрос выбирает все сообщения до 20 диалогов, а в память модели попадает одно на диалог (фреймворк). На длинных переписках это дорого.
2. **Нет составных индексов под сортировку:** список диалогов (`owner_id`, `updated_at`, `id`) и сообщения (`dialog_id`, `created_at`, `id`) опираются на одиночные индексы. Нужны ли они — проверять `EXPLAIN` на реальном объёме.
3. **Гонка при первой отправке.** Два одновременных первых сообщения оба увидят `partner_dialog_id = null` и попробуют создать копию диалога; вторая вставка упрётся в UNIQUE(owner_id, partner_id). Блокировки и обработки ошибки нет.
4. **Параметр сортировки поиска** применяется только в ES: `searchInDialog()` всегда возвращает строки по убыванию. Имя параметра расходится: `$sort` в интерфейсе, `$sortCode` в реализации. Контроллер его не передаёт.
5. **`DeleteService`** проверяет владельца только по неудалённым сообщениям, а `massDelete()` обновляет все переданные id. Уже удалённое сообщение из чужого диалога пройдёт проверку вместе со своими, и его `deleted_at` перезапишется.
6. **`read_at` не используется:** приложение нигде не отмечает прочтение, непустые значения создаёт только `MessagesTableSeeder`.
7. **Таблиц `password_resets`, `jobs`, `sessions`, `cache` нет**, хотя они названы в `config/`. Сброс пароля или переход на драйвер `database` потребует миграции.

## 10. Чек-лист: как изменить схему

**Миграция**
1. Новый файл в `database/migrations/` в стиле раздела 5; `init.php` не править. Рабочий `down()`.
2. NOT NULL-колонке в существующей таблице нужен default или заполнение: в таблицах есть данные.
3. Индекс под каждый новый FK; решить `onDelete` явно (сейчас почти везде не задан).

**Код**
4. Модель: `$fillable`, `@property`, при необходимости отношение с PHPDoc-дженериками (`@return BelongsTo<User, $this>`).
5. Явные `select([...])` в `DialogRepository`, `MessageRepository`, `SendService`, `MessageSent`.
6. Вставки и обновления в обход Eloquent: `DB::table(...)` в репозиториях и `MessagesTableSeeder::makeMessages()`.
7. Для данных сообщений — **обе копии**: `SendService::send()` вызывает `add()` дважды, при необходимости расширить `AddMessageDialogDto`.
8. Если поле видно другим пользователям — правила `Visibility::getVisibilityRules()`; ответы — в `app/Http/Resources/`.

**Фабрики и сидеры**
9. `database/factories/*`, `E2eSeeder` (NOT NULL-поля обязательны), `DialogsTableSeeder`/`MessagesTableSeeder`.
10. Новая таблица с bigint id, чьи id попадают в имена каналов Reverb, — добавить в список `Reset::startIdsFromMillion()`.

**Elasticsearch** (если поле участвует в поиске)
11. Согласованно изменить в `MessageIndex`: `COLUMNS` (select команды), `PROPERTIES` (маппинг), тело документа в `add()`, запрос в `search()`.
12. Существующий индекс сам не обновится: нужен `elasticsearch:createIndex`. На рабочих данных — только с согласия пользователя.
13. Дополнить `tests/Feature/MessageIndexTest.php` (создаёт собственный индекс `message_index_test`).

**Проверка**
14. `make test-db-install` — применяет новые миграции к `social_test` и пересоздаёт `messages_test`; readme требует запускать его после добавления миграций.
15. `make test`. `RefreshDatabase` в проекте не используется: тест сам удаляет созданные строки (`forceDelete()` в `tearDown()`, порядок messages → dialogs → users) и документы индекса.
16. `make openapi` и коммит `docs/openapi.json`: Scramble берёт типы колонок **из мигрированной БД**, CI сверяет файл. Локально это рабочая база, поэтому миграция должна быть к ней применена.
17. `make lint`; перезапуск `queue`, если затронуты джобы или модели.

**Запреты**
- На рабочей БД нельзя выполнять `migrate:fresh`, `db:seed`, `elasticsearch:createIndex` (`docs/react-migration.md`, раздел 1).
- При подмене окружения (`-e DB_DATABASE=…`) сначала убедиться, что она действует. `tests/TestCase.php` останавливает тесты, если база не `social_test` или индекс не `messages_test`.
