---
name: "testing"
description: "Паттерны тестирования, покрытие, фреймворки"
user-invocable: false
---

# Skill: Testing — PHP/PHPUnit 13

## Php

### Фреймворк

- Test runner: PHPUnit 13 (Pest нет)
- Mock library: Mockery установлен, но моков в тестах нет; используются `Event::fake([...])`, `Storage::fake` (уже вызван в `TestCase`), `UploadedFile::fake()`
- Assertion: PHPUnit и HTTP-assertions Laravel (`assertOk`, `assertJsonPath`, `assertSoftDeleted`)
- Coverage: отчёт не настроен

### Команды

PHP есть только в сервисе `app`; нужны запущенные `db` и `elasticsearch`. Запуск — из корня основного дерева: из `.worktrees/*` контейнеры проверят не тот код.

- Запуск всех: `make test`
- Один файл: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/Api/DialogTest.php`
- Один тест: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter testForeignDialog`
- Набор: `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --testsuite Unit`
- Подготовка базы — один раз и после новых миграций: `make test-db-install`
- Перед сдачей работы: `make check` (lint + test + openapi-check)
- С coverage, watch: не настроены

### Именование

| Элемент | Конвенция | Пример |
|---------|-----------|--------|
| Файлы | `XxxTest.php` | `DialogTest.php` |
| Классы | `XxxTest extends TestCase`, без `final` | `Tests\Feature\Api\DialogTest` |
| Методы | `testCamelCase(): void`, без `#[Test]` | `testForeignDialog` |
| Наборы данных | `#[DataProvider('…')]` + `public static` метод с именованными наборами | `wrongDates` |

### Шаблон теста

```php
<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Dialog;
use App\Models\Message;
use App\Models\User;
use Tests\TestCase;

class DialogTest extends TestCase
{
    private User $user;

    private User $partner;

    private Dialog $dialog;

    public function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create(['deleted_at' => null]);
        $this->partner = User::factory()->create(['deleted_at' => null]);
        $this->dialog = Dialog::factory()->create([
            'owner_id' => $this->user->id,
            'partner_id' => $this->partner->id,
            'partner_dialog_id' => null,
            'deleted_at' => null,
        ]);
        $this->actingAs($this->user);
    }

    public function tearDown(): void
    {
        $userIds = [$this->user->id, $this->partner->id];
        Message::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        Dialog::withTrashed()->whereIn('owner_id', $userIds)->forceDelete();
        $this->user->forceDelete();
        $this->partner->forceDelete();

        parent::tearDown();
    }

    public function testForeignDialog(): void
    {
        $this->actingAs($this->partner)->get("/api/dialogs/{$this->dialog->id}")->assertForbidden();
    }
}
```

### Данные

- `RefreshDatabase` и `DatabaseTransactions` не используются: тест сам удаляет свои строки через `forceDelete()` в `tearDown()`, порядок messages → dialogs → users. Созданное внутри метода — в `finally`.
- База — реальный PostgreSQL `social_test`, индекс — реальный Elasticsearch `messages_test`. Предохранитель в `tests/TestCase.php` не обходить.
- В фабриках явно `'deleted_at' => null` (иначе случайно удалены 10 % User и Dialog, 20 % Message) и `visibility_mode`, если от него зависит результат.
- `DialogFactory` требует двух пользователей в базе; `MessageFactory` — явного `dialog_id`; `UserFactory::withAvatar()` ходит в сеть — не применять.
- Полная пара диалогов — две строки с взаимными `partner_dialog_id`.

### Правила моков

- Внутренние классы не мокаются: контроллеры, сервисы и репозитории проверяются через HTTP.
- `Event::fake` — всегда с перечислением событий: `Event::fake([MessageSent::class])`.
- Очередь — `sync`, джобы индексации выполняются сразу; RabbitMQ и Redis не нужны.
- Перед проверкой поиска — `$this->app->make(MessageIndex::class)->refresh()`, не `sleep()`.
- CSRF в тестах фреймворк пропускает; проверка с ним — только в `CsrfTest`.

### Что проверять у эндпоинта

Успех, 401 гостя, чужой объект (403 или 404 — по коду), 404, 422, удалённый профиль (`assertForbidden()->assertJsonPath('code', 'account_deleted')`); и ответ, и состояние базы. Запросы — без заголовка `Accept`.

### Структура директорий

```
tests/
  TestCase.php        предохранитель базы и индекса, Storage::fake
  Feature/Api/        тесты эндпоинтов — новые класть сюда
  Feature/            более старый слой, MessageIndex, artisan-команды
  Unit/               чистая логика по структуре app/, без обращений к базе
```

### E2E

Сценарии Playwright и unit-тесты фронтенда живут в `../social-frontend` — вне scope. Здесь только стенд: `make e2e-up`, `make e2e-reset`, `make e2e-down`.

### Антипаттерны

- `RefreshDatabase`, `DatabaseTransactions`, моки сервисов и репозиториев
- `@depends` в docblock: судя по всему, в PHPUnit 13 не действует
- `sleep()`, обращения к сети, фиксированный email, который уже занят другим тестом
- `$this->userActing` из старых тестов: это тот же объект `$this`
- Точное сравнение тела 403/404: при `APP_DEBUG=true` в нём есть `trace`
- Запуск тестов в двух процессах одновременно: база и индексы общие
- `elasticsearch:createIndex`, `migrate:fresh`, `db:seed` на рабочей БД
