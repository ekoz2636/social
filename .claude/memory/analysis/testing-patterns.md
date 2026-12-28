# Тесты: паттерны проекта social

Статический анализ, тесты не запускались. Прочитаны все файлы `tests/`, `phpunit.xml`, фабрики, сидеры, CI, `Makefile`, `docker-compose.yml`.
Версии по `composer.lock`: PHPUnit 13.5.5, Laravel 13.49.0, Mockery 1.6.15. Pest нет.

## 1. Главное

1. **`RefreshDatabase` и `DatabaseTransactions` не используются.** Тест сам создаёт строки и удаляет их через `forceDelete()` в `tearDown()`. Решение записано в `docs/react-migration.md`, раздел 4.6.
2. **Нужны реальные PostgreSQL и Elasticsearch.** RabbitMQ, Redis, Reverb и Logstash в тестах не нужны: драйверы подменены в `phpunit.xml`.
3. **Предохранитель в `tests/TestCase.php`**: база не `social_test` или индекс не `messages_test` → `RuntimeException` в `setUp()`. Не обходить и не ослаблять.
4. **Фабрики случайно ставят `deleted_at`** (User и Dialog 10 %, Message 20 %). В тестах передавать `'deleted_at' => null` явно, иначе тест будет мигать.
5. Методы называются `testCamelCase`, без `#[Test]`. Моков (Mockery, `createMock`) в тестах нет.

## 2. Структура

Testsuites в `phpunit.xml`: `Unit` → `tests/Unit`, `Feature` → `tests/Feature`. 18 тест-классов, 100 методов (Unit 15, Feature 85).

| Файл | Методов | Что проверяет |
|---|---|---|
| `tests/Feature/Api/AuthTest.php` | 9 | login, register, logout, `/api/me`, лимит входа, регенерация сессии |
| `tests/Feature/Api/RegisterTest.php` | 8 | регистрация и тексты ошибок валидации |
| `tests/Feature/Api/CsrfTest.php` | 7 | CSRF с включённой проверкой, `/api/csrf-cookie` |
| `tests/Feature/Api/ErrorsTest.php` | 5 | JSON-ошибки 401/403/404/422, `X-RateLimit-*` |
| `tests/Feature/Api/DialogTest.php` | 6 | `GET /api/dialogs/{id}`, имя канала, событие `MessageSent` |
| `tests/Feature/Api/ProfileTest.php` | 8 | `GET /api/profiles/{id}`, видимость, delete/restore |
| `tests/Feature/Api/ProfileValidationTest.php` | 5 | даты, SVG-аватар, email, `visibilityMode` |
| `tests/Feature/ProfileTest.php` | 15 | `profile/edit/save`, `settings/save`, `change-password`, аватар |
| `tests/Feature/DialogsTest.php` | 5 | `dialogs/chunk`, `delete`, `restore` |
| `tests/Feature/MessagesTest.php` | 12 | `messages/search`, `chunk`, `send`, `delete` |
| `tests/Feature/MessageIndexTest.php` | 4 | сервис `MessageIndex` на реальном Elasticsearch |
| `tests/Feature/E2eResetTest.php` | 1 (5 наборов) | отказ `e2e:reset` вне e2e-окружения |
| `tests/Unit/TimestampsTraitTest.php` | 1 | `fromDateTime()` через модель `Dialog` |
| `tests/Unit/Factories/UserFactoryTest.php` | 1 | фабрика не скачивает аватар |
| `tests/Unit/User/DateOfBirthTest.php` | 4 | `App\Helpers\User\DateOfBirth` |
| `tests/Unit/User/VisibilityTest.php` | 5 | `App\Helpers\User\Visibility` |
| `tests/Unit/Utils/EmailTest.php` | 2 | `Email::obfuscateEmail` |
| `tests/Unit/Utils/Logstash/LoggerTest.php` | 2 | отправка в сокет и запасной файл |

- Новые эндпоинты покрываются в `tests/Feature/Api/` (правило из `docs/react-migration.md`, 4.6). Файлы прямо в `tests/Feature/` — более старый слой.
- Есть два класса `ProfileTest` в разных namespace: `Tests\Feature` и `Tests\Feature\Api`. Фильтр `--filter ProfileTest` захватит оба.
- Unit-тесты тоже наследуют `Tests\TestCase`, то есть поднимают Laravel и проходят предохранитель. `PHPUnit\Framework\TestCase` напрямую не используется. К базе Unit-тесты не обращаются: `User::factory()->make()` или `new Dialog()`.

## 3. Окружение из phpunit.xml

Значения заданы через `<server>`, **не** `<env>`: контейнер передаёт `.env` в `$_SERVER`, Laravel читает его первым. Новые переменные добавлять тоже через `<server>`.

| Переменная | Значение | Следствие |
|---|---|---|
| `APP_ENV` | `testing` | CSRF-проверка фреймворка пропускается |
| `BCRYPT_ROUNDS` | `4` | быстрые хэши |
| `BROADCAST_CONNECTION` | `null` | Reverb не нужен |
| `CACHE_DRIVER` | `array` | Redis не нужен, счётчики лимитов живут в памяти |
| `SESSION_DRIVER` | `array` | то же |
| `DB_DATABASE` | `social_test` | отдельная база PostgreSQL |
| `ELASTICSEARCH_MESSAGES_INDEX` | `messages_test` | отдельный индекс |
| `LOG_CHANNEL` | `null` | Logstash не нужен |
| `MAIL_DRIVER` | `array` | |
| `QUEUE_CONNECTION` | `sync` | jobs выполняются сразу, RabbitMQ не нужен |

Хост, логин и пароль базы и адрес Elasticsearch берутся из `.env` или окружения контейнера. SQLite не используется.

## 4. Базовый класс

`tests/TestCase.php` (abstract) + трейт `tests/CreatesApplication.php`. В `setUp()`:

```php
parent::setUp();
$this->ensureWorkingDataIsNotUsed();
Storage::fake(config()->string('filesystems.default'));
```

Диск по умолчанию всегда подставной, повторять `Storage::fake` в тесте не нужно. Других общих хелперов и трейтов нет: повторы вынесены в приватные методы конкретного класса (`registerData()` в `AuthTest`, `assertOtherProfile()` в `Api\ProfileTest`, `message()` и `refresh()` в `MessageIndexTest`).

### Аутентификация

- `$this->actingAs($this->user)`, guard не указывается, токенов нет (сессии). Обычно в `setUp()`.
- Смена пользователя: повторный `$this->actingAs($this->partner)`.
- Гость после `actingAs` в `setUp()`: `$this->app->make('auth')->forgetGuards();`.
- В `MessagesTest` и `DialogsTest` старый приём `$this->userActing = $this->actingAs(...)`. Это тот же объект `$this`, поэтому после `actingAs($this->partner)` запросы через `$this->userActing` тоже идут от партнёра. В новых тестах не использовать.
- Пользователь передаётся тем же объектом, поэтому `ProfileTest` проверяет `$this->user->first_name` без `refresh()`. Чтобы доказать запись в базу, нужен `$this->user->refresh()` (так в `ProfileValidationTest`).

### CSRF

`CsrfTest` включает проверку, подменяя `VerifyCsrfToken` анонимным наследником с `runningUnitTests(): false` через `$this->app->instance(...)`. В остальных тестах токен не нужен.

## 5. Данные

Фабрики (`database/factories`):

| Фабрика | Особенности |
|---|---|
| `UserFactory` | пароль `000000`, аватар по умолчанию, `visibility_mode` случайный 0–2, `deleted_at` в 10 % случаев. Состояние `withAvatar()` скачивает картинку из сети, в тестах не применять |
| `DialogFactory` | `definition()` требует минимум двух пользователей в базе, даже если `owner_id`/`partner_id` переданы, иначе `Exception`. `partner_dialog_id` = null |
| `MessageFactory` | `definition()` требует хотя бы одного пользователя (`firstOrFail`). `dialog_id` не задаёт: передавать обязательно. `deleted_at` в 20 % случаев |

- Порядок создания: пользователи → диалоги → сообщения. Удаление обратное.
- Диалог хранится двумя строками, по одной на участника. Полная пара: создать обе, затем проставить `partner_dialog_id` крест-накрест и `save()` (см. `setUp()` в `MessagesTest`).
- Если тест зависит от видимости, задавать `visibility_mode` явно константой `Visibility::VISIBILITY_VISIBLE|PRIVATE|INVISIBLE`.
- Фиксированные email берутся уникальными, вида `test_api_338823@example.com`, `test_unique_338824@example.com`. База между прогонами не очищается, поэтому остаток упавшего теста может сломать следующий прогон.
- Сидеры в PHPUnit не используются. Каталога с файлами-фикстурами нет.

Уборка:
- `tearDown()`: сначала свои `forceDelete()`, затем `parent::tearDown()` последним.
- Массово: `Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();` (`Api\DialogTest`) — предпочтительно, захватывает и строки, созданные самим API.
- Данные, созданные внутри метода: `try { ... } finally { ... }` (два теста в `MessagesTest`). Часть старых тестов удаляет в конце метода без `finally`: при падении строки остаются.

## 6. Внешние сервисы

| Сервис | Как в тестах |
|---|---|
| PostgreSQL | реальный, база `social_test` |
| Elasticsearch | реальный, индекс `messages_test`; `MessageIndexTest` создаёт свой индекс `message_index_test` и удаляет его в `tearDown()` |
| RabbitMQ | очередь `sync`: `MessageAddToIndex` и `MessagesDeleteFromIndex` выполняются сразу и пишут в Elasticsearch |
| Redis | драйверы `array` |
| Reverb | broadcast `null`; событие проверяется через `Event::fake([MessageSent::class])` + `Event::assertDispatched` |
| Logstash | канал `null`; `LoggerTest` поднимает локальный `stream_socket_server` на случайном порту |
| Файлы | `Storage::fake` в `TestCase`, `UploadedFile::fake()->image(...)` |

Используемые fakes: `Event::fake`, `Storage::fake`, `UploadedFile::fake`. `Queue::fake`, `Bus::fake`, `Http::fake`, `Mail::fake` не встречаются.

Нюансы:
- `POST /api/messages/send` и успешный `messages/delete` требуют живого Elasticsearch, потому что jobs идут через `sync`.
- Документ виден поиску не сразу. `MessageIndexTest` вызывает `indices()->refresh()`; `MessagesTest::testSearch` делает `sleep(1)`. В новых тестах вызывать `$this->app->make(MessageIndex::class)->refresh()`.
- `Event::fake` всегда с перечислением событий, а не для всех сразу.
- `UploadedFile::fake()` определяет тип по имени, а не по содержимому. Для проверки содержимого нужен настоящий временный файл (`ProfileValidationTest::testSvgAvatarIsRejected`).
- `MessagesTest::setUp()` глотает `NoNodeAvailableException`: без Elasticsearch тесты чтения из базы могут пройти, поисковые упадут.

## 7. Стиль

- `declare(strict_types=1);`, namespace `Tests\...` по пути, класс `XxxTest extends TestCase` без `final`.
- Имена: `testLoginOfDeletedUser`, `testForeignDialog`, `testNotFound`. Возврат `: void`.
- `public function setUp(): void` и `tearDown()` в тестах public (в базовом классе `setUp` protected).
- Свойства `private User $user;`, константы типизированы: `private const string EMAIL = '...'`.
- Комментарии на английском, только про причину: `// the framework skips the check in tests`.
- Arrange/act/assert не размечаются комментариями. Общее в `setUp()`, в методе короткая цепочка.
- Data providers: атрибут `#[DataProvider('wrongDates')]`, метод `public static`, именованные наборы, phpdoc `@return array<string, array{...}>`. Для 2–4 простых случаев применяется `foreach` внутри теста.
- **`@depends` в docblock встречается 13 раз и, судя по всему, не действует**: метаданные в комментариях удалены в PHPUnit 12 (общее знание, по `vendor/` не проверено). Новые зависимости не добавлять; если нужны — `#[Depends]`.
- `assertSame` в новых тестах, `assertEquals` в старых. Предпочитать `assertSame`.

Эталон (`Api\DialogTest`):

```php
$this->get("/api/dialogs/{$this->dialog->id}")
    ->assertOk()
    ->assertJsonPath('data.id', $this->dialog->id)
    ->assertJsonPath('data.partner.avatar', '/images/hidden.gif');
```

Типовые проверки:

| Случай | Assert |
|---|---|
| успех | `assertOk`, `assertCreated`, `assertNoContent` |
| тело | `assertJsonPath` (основной), `assertJsonStructure`, `assertJsonMissingPath`, `$response->json('data.*.id')` + `assertSame` |
| валидация | `assertUnprocessable()->assertJsonValidationErrors(['field' => 'Текст'])`; полный набор: `assertJsonPath('errors', [...])` |
| гость | `assertUnauthorized()` |
| чужой ресурс | `assertForbidden()` для `dialogs/{id}`, `messages/send`, `messages/delete`; `assertNotFound()` для `messages/chunk` |
| удалённый профиль | `assertForbidden()->assertJsonPath('code', 'account_deleted')` |
| лимит | `assertTooManyRequests()->assertHeader('Retry-After')` |
| CSRF | `assertStatus(419)` |
| база | `assertSoftDeleted`, `assertNotSoftDeleted`, `assertModelExists`, `refresh()` + `assertSame` |
| сессия | `assertAuthenticatedAs`, `assertGuest`, `assertSessionMissing` |

Запросы идут через `get()`/`post()` **без** заголовка `Accept`: API обязан отдавать JSON-ошибки и так (`App\Exceptions\Handler::shouldReturnJson`). `postJson` используется один раз, когда важны нестроковые типы.

На тесты распространяются PHP-CS-Fixer, PHPStan level 9 (Larastan, phpstan-mockery) и phpcs (цикломатическая сложность 10, вложенность 5).

## 8. Покрытие

По именам, маршрутам и чтению тестов; процентов нет. В `phpunit.xml` есть `<source>` с `./app`, но отчёт coverage не настроен; в CI `coverage: none`, `make test` ставит `XDEBUG_MODE=off`.

Все маршруты `routes/api.php` вызываются хотя бы одним тестом.

| Область | Состояние |
|---|---|
| Контроллеры, FormRequest, Resources, Repositories, Services | через HTTP-тесты, отдельных unit-тестов нет |
| `Helpers/User/Visibility`, `DateOfBirth`, `Utils/Email`, `Utils/Logstash/Logger` | unit-тесты |
| `Services/Elasticsearch/MessageIndex` | отдельный интеграционный тест |
| `Rules/*CurrentPassword` | через `ProfileTest::testChangePasswordValidationError` |
| `Http/Middleware/DenyDeleted`, `VerifyCsrfToken` | `ErrorsTest`, `Api\ProfileTest`, `CsrfTest` |
| `Jobs/*` | косвенно через `sync`; `failed()`, повторы и уникальность не проверены |
| `Console/.../CreateIndex` | через `MessagesTest::testSearchPageIsFullAfterIndexIsCreatedWithDeletedMessages` |
| `Console/.../E2e/Reset` | только отказ, успешный путь не проверен |

Пробелы:
- **`app/Broadcasting/DialogChannel.php`**: авторизация приватного канала (`/broadcasting/auth`) не проверяется ни одним PHP-тестом. Самый заметный пробел, это контроль доступа.
- `dialogs/delete` и `dialogs/restore` с чужим id: контроллер отвечает 403 (`DialogsController`), теста нет.
- `messages/send`: какие поля не прошли валидацию (`dialogId`, `text`), не проверяется; `CsrfTest` видит только статус 422 на пустом теле.
- `Randomize`, `PicsumImage`, `E2eSeeder`: тестов нет.
- Поведение при недоступном Elasticsearch: теста нет.

Слабые места существующих тестов:
- `DateOfBirthTest::testGetDateFail`: второй вызов `getDate(29, 2, 2021)` не выполняется, исключение бросает первый.
- `ProfileTest::testChangePassword`, `testEditSaveAvatar`, `testSettingsSave` не проверяют статус ответа.
- `RegisterTest` дублирует часть `AuthTest`.

## 9. Запуск

PHP есть только в контейнере `app`; нужны запущенные `db` и `elasticsearch`.

```bash
make test-db-install   # один раз и после новых миграций: база social_test, migrate, elasticsearch:createIndex
make test              # весь набор
make check             # lint (cs-check, phpcs, phpstan) + test + openapi-check
```

Отдельной make-цели для фильтра нет. Команды выведены из рецепта `make test`:

```bash
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter testForeignDialog
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --testsuite Unit
```

Миграции сам тест не запускает. Ошибка «нет колонки/таблицы» после новой миграции → `make test-db-install`.

### CI

`.github/workflows/ci.yml`, push в любую ветку и `workflow_dispatch`; триггера `pull_request` нет. Job `tests` (15 минут, без docker-compose):
1. services: `postgres:19` (база `social_test`) и `elasticsearch:9.6.0`; RabbitMQ и Redis не поднимаются;
2. `.github/actions/setup`: PHP 8.5, `composer install`;
3. `cp .env.example .env && php artisan key:generate --force`;
4. `php artisan migrate --force`, `php artisan elasticsearch:createIndex`;
5. `vendor/bin/phpunit`;
6. сверка `docs/openapi.json` со `scramble:export` (в этом job, так как нужна мигрированная база).

Job `lint` отдельный: `composer validate`, php-cs-fixer, phpcs, phpstan. Playwright в этом CI не запускается.

## 10. e2e

Сценарии Playwright живут в `../social-frontend`, здесь только стенд.

| Команда | Действие |
|---|---|
| `make e2e-up` | создаёт базу `social_e2e`, поднимает `app-e2e` (профиль `e2e` того же `docker-compose.yml`, `--no-build`), затем `e2e-reset` |
| `make e2e-reset` | `php artisan e2e:reset` в `app-e2e` |
| `make e2e-down` | удаляет контейнер `app-e2e`; база остаётся |

- Окружение `app-e2e`: `APP_ENV=e2e`, база `social_e2e`, индекс `messages_e2e`, Redis 10/11/12, очередь `sync`, адрес `https://e2e.social.local`.
- `App\Console\Commands\E2e\Reset`: проверяет `REQUIRED_CONFIG`, удаляет загруженные аватары, чистит кэш, `migrate:fresh`, сдвигает id к 1 000 000, запускает `E2eSeeder`, пересоздаёт индекс.
- `database/seeders/E2eSeeder.php` детерминированный: пользователи `{name}@e2e.test`, пароль в `E2eSeeder::PASSWORD`. Имена и тексты повторены в `social-frontend/e2e/fixtures.ts`: менять только вместе.
- При изменении `REQUIRED_CONFIG` обновлять `E2eResetTest` (`ALLOWED`, `wrongConfigs`). Команда разрушительная, вне `app-e2e` не запускать.

## 11. Чек-лист: новый тест

1. Место: эндпоинт → `tests/Feature/Api/XxxTest.php`; чистая логика → `tests/Unit/...` по структуре `app/`; Elasticsearch → `tests/Feature`.
2. `declare(strict_types=1);`, `extends Tests\TestCase`, методы `testXxx(): void`.
3. `setUp()`: сначала `parent::setUp()`, затем пользователи с `'deleted_at' => null`, диалоги, сообщения, `actingAs`.
4. Явно задать все поля, от которых зависит результат: `deleted_at`, `visibility_mode`, `created_at`/`updated_at` при проверке порядка.
5. `tearDown()`: `forceDelete()` всего созданного, включая созданное самим API; `parent::tearDown()` последним. Не добавлять `RefreshDatabase`.
6. Данные внутри метода удалять в `finally`.
7. Для эндпоинта проверить: успех, 401 гостя, 403/404 чужого ресурса, 404, 422, удалённый профиль.
8. Проверять и ответ, и состояние базы (`refresh()`, `assertSoftDeleted`).
9. События: `Event::fake([Конкретное::class])`. Поиск: `MessageIndex::refresh()`, не `sleep`.
10. Не обращаться к сети (`withAvatar()`), рабочей базе и индексу `messages`.
11. Новая миграция → `make test-db-install`. Изменился API → `make openapi`.
12. Запустить файл, затем `make check`.

## 12. Не проверено

- Проходит ли набор сейчас: тесты не запускались.
- Действие `@depends` в PHPUnit 13.5.5 (см. раздел 7).
- Предположение: параллельный запуск (paratest) небезопасен, так как база, индексы и фиксированные email общие. В `composer.json` его нет.
