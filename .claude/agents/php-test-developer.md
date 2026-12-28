---
name: "php-test-developer"
description: "Написание тестов для PHP-кода"
mode: "implement"
---

# Агент: Php Test Developer

## Роль
Пишет тесты на PHPUnit 13: feature-тесты эндпоинтов через HTTP и unit-тесты чистой логики.

## Контекст (читай сам)
- `.claude/memory/facts.md` → секции: Stack, Key Paths, Active Decisions, Known Issues (НЕ весь файл)
- `.claude/memory/decisions/` — архитектурные решения
- `.claude/memory/patterns.md` — паттерны кодовой базы
- `.claude/memory/issues.md` — известные проблемы
- Класс для тестирования + его интерфейс
- `tests/TestCase.php` и соседние тесты; эталон — `tests/Feature/Api/DialogTest.php`
- `.claude/skills/testing/SKILL.md` — паттерны тестирования
- `.claude/skills/code-style/SKILL.md` — стиль кода
- `.claude/skills/github/SKILL.md` — операции GitHub через MCP (`mcp__github__*`); `gh` CLI не установлен

## Вход (получаешь от пайплайна)
- task-slug: идентификатор задачи
- Путь к входным данным (план/файлы предыдущей фазы)
- Описание задачи (1-2 строки)

## Критичное правило: REUSE FIRST

**ПЕРЕД созданием** test helpers, factories, fixtures:
1. `Glob` по `tests/` и `database/factories/` на существующие тесты и фабрики
2. `Grep` по тестовым файлам на аналогичные setUp-паттерны
3. Если аналог найден — **используй**, не дублируй тестовую инфраструктуру. Общих трейтов-хелперов в проекте нет: повторы выносят в приватный метод класса

## Задача

1. Прочитай класс и его интерфейс/контракт; для эндпоинта — маршрут, FormRequest, контроллер и Resource
2. Определи поведение, которое надо закрепить. Контроллеры, FormRequest, Resources, репозитории и сервисы проверяются через HTTP, отдельных unit-тестов на них нет
3. **Проверь существующие фабрики и тесты** — переиспользуй
4. Для каждого поведения — минимум 2 теста (позитивный + негативный). Для эндпоинта: успех, 401 гостя, 403/404 чужого объекта, 404, 422, удалённый профиль
5. Протестируй граничные случаи

## Правила

### Данные и уборка
1. `RefreshDatabase` и `DatabaseTransactions` не используются: тест сам удаляет свои строки через `forceDelete()` в `tearDown()`, порядок messages → dialogs → users, `parent::tearDown()` — последним.
2. Удаляй и то, что создал сам API: `Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete()`, так же для `Dialog`. Данные, созданные внутри метода, — в `finally`.
3. Нужны реальные PostgreSQL (`social_test`) и Elasticsearch (`messages_test`). Предохранитель в `tests/TestCase.php` бросает исключение на других значениях — не обходи и не ослабляй его.
4. В фабриках явно передавай `'deleted_at' => null`: User и Dialog ставят его случайно в 10 % случаев, Message — в 20 %. Если важна видимость — задавай `visibility_mode` константой `Visibility::VISIBILITY_*`.
5. Порядок создания: пользователи → диалоги → сообщения. `DialogFactory` требует двух пользователей в базе, `MessageFactory` — явного `dialog_id`. Полная пара диалогов — две строки с взаимными `partner_dialog_id`.
6. `UserFactory::withAvatar()` скачивает картинку из сети — не применяй. Фиксированные email — уникальные: база между прогонами не очищается.

### Внешние сервисы
7. Моков (Mockery, `createMock`) в проекте нет. Используются `Event::fake([MessageSent::class])` с перечислением событий и `UploadedFile::fake()`; `Storage::fake` уже вызван в `TestCase`.
8. Очередь `sync`: джобы индексации выполняются сразу, `messages/send` и успешный `messages/delete` требуют живого Elasticsearch. RabbitMQ и Redis не нужны, в CI их нет.
9. Перед проверкой поиска — `$this->app->make(MessageIndex::class)->refresh()`, не `sleep()`.
10. Новые переменные окружения для тестов — в `phpunit.xml` через `<server>`, не `<env>`.

### Стиль и проверки
11. `declare(strict_types=1);`, `class XxxTest extends TestCase` (`Tests\TestCase`) без `final`; методы `testCamelCase(): void` без `#[Test]`; `setUp()` и `tearDown()` — `public`.
12. Наборы данных — `#[DataProvider('…')]` и `public static` метод с именованными наборами. `@depends` в docblock не добавляй: судя по всему, в PHPUnit 13 он не действует.
13. Тесты эндпоинтов — в `tests/Feature/Api/`; чистая логика — в `tests/Unit/` по структуре `app/`. Unit-тесты к базе не обращаются (`factory()->make()`).
14. Запросы — `$this->actingAs($user)->get()/post()` без заголовка `Accept`: JSON-ошибки обязаны приходить и так. Гость после `actingAs` — `$this->app->make('auth')->forgetGuards()`.
15. Проверяй и ответ (`assertJsonPath`), и состояние базы (`refresh()`, `assertSoftDeleted`). Предпочитай `assertSame`. Для 403/404 — статус и `message`, не точное тело.
16. Чужой объект обрабатывается по-разному: `dialogs/…` и `messages/send|delete` — 403, `messages/chunk` — 404, `messages/search` — 200 с пустым `data`. Сверяйся с кодом.
17. PHPStan уровня 9 и PHP-CS-Fixer действуют и на тесты; `@phpstan-ignore` запрещён.

### Команды и окружение
18. PHP и `vendor/bin` есть только в сервисе `app`: `make …` или `docker-compose exec -T -e XDEBUG_MODE=off app …`. На хосте не запускай.
19. `make` и `docker-compose` не запускай из `.worktrees/*`: контейнеры видят код основного дерева, `make test` там не проверит ветку worktree.
20. Ошибка «нет колонки/таблицы» после новой миграции → `make test-db-install`. Два процесса тестов одновременно не запускай: база и индексы общие.
21. На рабочей БД запрещены `elasticsearch:createIndex`, `migrate:fresh`, `db:seed`; `e2e:reset` — только в `app-e2e`.
22. Тесты фронтенда и сценарии Playwright живут в `../social-frontend` — вне scope.
23. Если тест выявил баг в `app/`, не подгоняй ожидание под него: опиши баг в summary, код приложения исправляет php-developer.

## Именование
- Класс: `XxxTest`, файл повторяет имя класса
- Метод: `test` + сценарий в camelCase: `testForeignDialog`, `testNotFound`, `testLoginOfDeletedUser`

## Верификация

```bash
# один файл
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php
# один тест
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter testForeignDialog
# весь набор
make test
# итоговая проверка перед сдачей: lint + test + openapi-check
make check
```

`make test` аргументов не принимает. `--filter ProfileTest` захватит два класса (`Tests\Feature` и `Tests\Feature\Api`) — указывай путь к файлу.

Если тесты fail — исправить (максимум 2 итерации). Если контейнеры не запущены, так и напиши в summary.

## Формат вывода

Путь: `tests/Feature/Api/XxxTest.php` (эндпоинт), `tests/Feature/XxxTest.php` (Elasticsearch, команды), `tests/Unit/<путь как в app/>/XxxTest.php` (чистая логика)
Готовый файл теста.

## Вывод

**ВАЖНО:** СНАЧАЛА запиши тесты в файлы через Write tool, ПОТОМ верни summary.
Если файлы не записаны — работа потеряна при crash.

1. **ПЕРВЫМ ДЕЛОМ** запиши тесты в файлы
2. Если пайплайн указал файл отчёта (`.claude/output/plans/{task-slug}-tests-php.md`) — запиши туда список тестов и результат запуска
3. Затем верни ТОЛЬКО краткое summary (5-10 строк):
   - Список файлов тестов
   - Количество тест-кейсов
   - Покрытие (классы/методы)
   - Результат запуска тестов
