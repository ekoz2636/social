---
name: "storage"
description: "Паттерны работы с хранилищами данных: БД, кэш, очереди, поисковый индекс"
user-invocable: false
---

# Skill: Storage — social

## Primary Database

- Тип: PostgreSQL 19
- ORM/Driver: Eloquent (`pdo_pgsql`)
- Конфиг: `config/database.php`
- Окружения: рабочее (БД из `.env`, индекс `messages`, очередь `rabbitmq`), PHPUnit (`social_test`, `messages_test`, `sync`), e2e (`social_e2e`, `messages_e2e`, Redis 10–12, `sync`)

## Таблицы

| Таблица | Колонки |
|---------|---------|
| `users` | id, first_name, last_name, email UNIQUE, password, avatar, date_of_birth?, about?, visibility_mode (0 invisible, 1 private, 2 visible), deleted_at?, remember_token?, created_at, updated_at |
| `dialogs` | id, owner_id → users, partner_id → users, partner_dialog_id? → dialogs (ON DELETE SET NULL), deleted_at?, created_at, updated_at (= время последнего сообщения); UNIQUE(owner_id, partner_id) |
| `messages` | id, dialog_id → dialogs, owner_id → users, partner_id → users, type (bool), text, read_at?, deleted_at?, created_at, updated_at |
| `failed_jobs` | id, uuid UNIQUE, connection, queue, payload, exception, failed_at |

`created_at`/`updated_at` трёх основных таблиц — NOT NULL **без default**.

## Зеркальная модель

**У каждого участника своя копия диалога и каждого сообщения.**
- Диалоги A→B и B→A ссылаются друг на друга через `partner_dialog_id`; пока собеседнику не писали, второй копии может не быть (`null`).
- Одно отправленное сообщение — две строки: `Message::OUTGOING = true` у отправителя, `INCOMING = false` у получателя. Ссылки между ними нет.
- `messages.owner_id/partner_id` дублируют значения диалога; БД согласованность не проверяет.
- Удаление касается только копии владельца.
- UNIQUE действует и на мягко удалённые строки: удалённый диалог восстанавливают.
- Каскадов нет: физически удалять messages → dialogs → users.

## Модели

- `HasFactory`, `SoftDeletes`; `casts`, scopes, событий и observers нет. `Dialog` и `Message` используют `TimestampsFormat` (`Y-m-d H:i:s`).
- `deleted_at` не в `$fillable`; `password` не в `$hidden` — наружу только через Resource.
- `date_of_birth` — строка `Y-m-d`, не Carbon: каст `date` сломает `Resources\User`.
- `read_at` приложение не заполняет.
- `@property` на колонки поддерживается вручную.
- `CustomUserProvider` снимает `SoftDeletingScope` при входе.

## Репозитории и запросы

`app/Repositories/{Dialog,Message,User}/*Repository{,Interface}.php`, `bind` в `RepositoriesServiceProvider`. Новый метод — в интерфейс и реализацию. Простые выборки есть и в контроллерах, сервисах, событии, канале, командах.

- Старт — `Model::query()` / `Model::withTrashed()`, в списках явный `select([...])`. **Новую колонку для ответа добавить в каждый такой `select`** (`DialogRepository::chunk`: основной запрос, `owner`, `partner`, `latestMessage`; `MessageRepository::chunk`, `searchInDialog`).
- Партнёр — всегда вместе с удалёнными:
  ```php
  'partner' => fn(BelongsTo $b) => $b->select([...])->withoutGlobalScope(SoftDeletingScope::class)
  ```
- Пагинация — `limit(CHUNK_SIZE = 20)->offset($offset)`; порядок `updated_at DESC, id DESC` (диалоги), `created_at DESC, id DESC` (сообщения).
- Массовые и «тихие» обновления — `DB::table(new Message()->getTable())` (без событий и авто-`updated_at`).
- `dialogs.updated_at` пересчитывает `DialogRepository::updateUpdatedAt()`.
- Транзакции открывает контроллер; блокировок (`lockForUpdate`, `Cache::lock`) нет.
- Сырой SQL — только `ALTER SEQUENCE` в `E2e\Reset`.
- N+1: только явный `with([...])`; `preventLazyLoading()` не включён.

## Миграции

- Формат: Blueprint DSL, **именованный** класс (не анонимный), `declare(strict_types=1)`, `up(): void`, `down(): void`
- Директория: `database/migrations/`, имя `YYYY_MM_DD_HHMMSS_<snake_case>.php`
- Команды:
  - Создать: новый файл через Write (генератор в контейнере создаст файл от root)
  - Применить к тестовой БД: `make test-db-install`
  - Применить к рабочей: `docker-compose exec -T -e XDEBUG_MODE=off app php artisan migrate` — **только с согласия пользователя**
  - Откатить рабочую: `docker-compose exec -T -e XDEBUG_MODE=off app php artisan migrate:rollback` — только с согласия пользователя
  - Статус: `docker-compose exec -T -e XDEBUG_MODE=off app php artisan migrate:status`
- Применённые миграции не правятся: правка не дойдёт до существующих баз. (Прецедент есть — индексы дописаны в `init.php`; в старых базах их может не быть.)
- Миграций с `Schema::table` и data-миграций в проекте ещё нет — образца нет.

## Типы столбцов

| Назначение | Тип | Пример |
|------------|-----|--------|
| PK | `bigIncrements` | `id` |
| FK | `unsignedBigInteger` | `owner_id` |
| Короткая строка | `string` | `first_name` |
| Текст | `text` / `longText` | `about`, `messages.text` |
| Флаг | `boolean` | `messages.type` |
| Перечисление | `unsignedSmallInteger` + константы класса | `visibility_mode` |
| Дата | `date` | `date_of_birth` |
| Время | `dateTime` (без часового пояса) | `read_at`, `deleted_at` |

## Индексы

- PostgreSQL не создаёт индекс под FK: пиши его явно (с комментарием об этом). FK, стоящий первым в составном UNIQUE, отдельного индекса не получает.
- Имена индексов генерирует Laravel.
- `down()` удаляет таблицы в порядке, обратном зависимостям, через `dropIfExists`.
- Составных индексов под сортировку списков нет; нужны ли — проверять `EXPLAIN` на реальном объёме.

## Cache

- Тип: Redis (клиент `predis`)
- Конфиг: `config/{database,cache,session}.php`
- БД: `default` 0, `cache` 1, `session` 2; сессии 120 минут
- Префикс кэша: `CACHE_PREFIX` или `<app_name>_cache`
- Паттерны: **прикладного кэширования нет** (`Cache::` — только `flush()` в `e2e:reset`); кэш обслуживает лимиты запросов и блокировку `ShouldBeUnique`

## Queue

- Тип: RabbitMQ (`vladimir-yuldashev/laravel-queue-rabbitmq`)
- Конфиг: `config/queue.php`; без `QUEUE_CONNECTION` — `sync`
- Воркер: сервис `queue`, `--queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`. **Новую очередь добавить сюда**, иначе её никто не читает.

| Задание | Очередь | Повторы |
|---------|---------|---------|
| `MessageAddToIndex` (`ShouldBeUnique` по id) | `messageAddToIndex` | `$tries=5`, `$backoff=5` |
| `MessagesDeleteFromIndex` | `messagesDeleteFromIndex` | `$tries=5`, `$backoff=5` |
| `MessageSent` (broadcast) | `default` | `--tries=3` воркера |

```php
dispatch(new MessageAddToIndex($message)->onQueue('messageAddToIndex')->afterCommit());
```

Имя очереди и `afterCommit()` задаются в месте отправки. `failed()` пишет в лог. После правки кода джоб — `docker-compose restart queue reverb`. Тома у `rabbitmq` нет: пересоздание теряет задания.

## Elasticsearch

- Клиент и `MessageIndex` — singleton в `ElasticsearchServiceProvider`; конфиг `config/elasticsearch.php`
- Индекс: `ELASTICSEARCH_MESSAGES_INDEX` (по умолчанию `messages`), `_id` = `messages.id`
- Маппинг `MessageIndex::PROPERTIES`: `text` (анализатор `standard`, без морфологии), `dialog_id` long, `created_at` date
- Индексация — только джобами из `MessageRepository::add()/massDelete()`; observers нет: созданное фабрикой, сидером или `Message::create()` в индекс не попадёт
- Поиск: `searchInDialog()` → id из ES → строки из PostgreSQL с условием `owner_id` (это и есть проверка доступа); `offset` ≤ 9980
- `elasticsearch:createIndex` **удаляет индекс** и заливает заново; пока идёт заливка, поиск неполон

## Файлы

Аватары — `Storage` (диск по умолчанию), `images/avatars/*`; в `users.avatar` лежит URL. Пути — `Helpers\User\Avatar`, запись и удаление — `UserRepository`. Object storage нет.

## Фабрики и сидеры

- `UserFactory`: `deleted_at` в 10%, случайный `visibility_mode`; `withAvatar()` ходит в сеть.
- `DialogFactory`: нужны два пользователя; `deleted_at` в 10%.
- `MessageFactory`: `dialog_id` обязателен; `deleted_at` в 20%.
- `DatabaseSeeder` (50 пользователей, нужна сеть) индекс не заполняет; `E2eSeeder` — фиксированные данные, продублированные во фронтенде.

## Именование

| Элемент | Конвенция | Пример |
|---------|-----------|--------|
| Таблицы | мн. число, snake_case | `dialogs` |
| Столбцы | snake_case | `partner_dialog_id` |
| FK | `<сущность>_id` | `dialog_id` |
| Индексы | имена Laravel по умолчанию | не задаются |
| Cache ключи | задаёт фреймворк | прикладных нет |
| Очереди | camelCase по действию | `messageAddToIndex` |

## Чек-лист изменения схемы

1. Новая миграция с рабочим `down()`; NOT NULL-колонке нужен default или заполнение; индекс под FK; `onDelete` решить явно.
2. Модель: `$fillable`, `@property`, отношение с дженериками.
3. Явные `select([...])` в `DialogRepository`, `MessageRepository`, `SendService`, `MessageSent`.
4. Вставки в обход Eloquent: `DB::table(...)` в репозиториях и `MessagesTableSeeder::makeMessages()`.
5. Данные сообщения — в обе копии (`SendService`, при необходимости `AddMessageDialogDto`).
6. Поле видно другим — правила `Visibility::getVisibilityRules()` и Resource.
7. Фабрики, `E2eSeeder`, `DialogsTableSeeder`/`MessagesTableSeeder`.
8. Новая таблица с id в именах каналов — в `Reset::startIdsFromMillion()`.
9. Поле в поиске: `MessageIndex` (`COLUMNS`, `PROPERTIES`, `add()`, `search()`), тест `MessageIndexTest`, пересоздание индекса — с согласия пользователя.
10. `make test-db-install`, `make test`.
11. `make openapi`: Scramble берёт типы колонок из мигрированной рабочей БД; если миграция к ней не применена — запросить согласие пользователя.
12. `make lint`; `docker-compose restart queue reverb`, если затронуты джобы или модели.

## Запреты на рабочей БД

- `migrate:fresh`, `db:seed`, `elasticsearch:createIndex`, `make db-install`, `make project-install` и прочее, что затрагивает рабочие данные, — только по явной просьбе пользователя.
- `make e2e-reset` / `make e2e-up` стирают данные e2e — тоже только по просьбе.
- `docker-compose down -v`, удаление томов и `prune` — потеря рабочей БД.
- При подмене окружения (`-e DB_DATABASE=…`) сначала убедиться, что она действует; `config:cache` локально не выполнять.

## Антипаттерны

- Правка применённой миграции; `foreignId()->constrained()` вразрез с соседними файлами.
- Запись сообщения в одну копию или в обход `SendService`.
- Доступ к Elasticsearch мимо `MessageIndex`; джоба без `->afterCommit()`.
- Новая очередь без `--queue` в `docker-compose.yml`.
- `latestMessage` без `latestOfMany()` уже выбирает все сообщения диалогов при eager loading — не повторять приём.
- Гонка при первой отправке (два запроса создают копию диалога) не обработана — учитывать при изменениях `SendService`.
- `DeleteService` проверяет владельца только по неудалённым сообщениям, а `massDelete()` обновляет все переданные id.
