---
name: "code-style"
description: "Стиль кода, именование, форматирование"
user-invocable: false
---

# Skill: Code Style — PHP/Laravel 13

## Php

PHP 8.5, Laravel 13. Форматирование — PHP-CS-Fixer (`@Symfony`, `@PER-CS2x0`, `@PHP8x5Migration`), типы — PHPStan уровня 9 (Larastan), метрики — phpcs.

### Именование

| Элемент | Конвенция | Пример |
|---------|-----------|--------|
| Контроллер | `XController` в `app/Http/Controllers/Api/`, наследует `BaseApiController` | `MessagesController` |
| FormRequest | действие + `Request`, домен — в namespace | `Message\SendRequest` |
| Resource | **без суффикса**, плоский каталог | `Dialog`, `DialogDetails`, `Partner` |
| Сервис | действие + `Service` | `Message\SendService` |
| Репозиторий | `XRepository` + `XRepositoryInterface` рядом | `Message\MessageRepository` |
| DTO | суффикс `Dto`, фабрики `createFrom…` | `User\SaveDto::createFromRequest()` |
| Job | без суффикса `Job` | `MessageAddToIndex` |
| Event | факт в прошедшем времени | `MessageSent` |
| Команда | глагол, без суффикса `Command` | `Elasticsearch\CreateIndex` |
| Методы, переменные | camelCase; геттеры `getX()`, предикаты `isX()` | `getDialogId()`, `isCurrent()` |
| Действия контроллера | короткий глагол, не REST-набор Laravel | `chunk`, `show`, `send`, `restore` |
| Константы | `UPPER_SNAKE_CASE`, в новом коде с типом | `private const int CHUNK_SIZE = 20;` |
| Колонки БД | snake_case | `partner_dialog_id` |
| JSON и поля запросов | camelCase | `dialogId`, `createdAt` |
| Файлы | PSR-4, один класс на файл | `app/Services/Message/SendService.php` |

- Имена классов Request и Resource — уникальные в проекте: короткое имя становится именем схемы в OpenAPI.
- При конфликте модели и ресурса — алиас: `App\Models\User as UserModel`, `App\Http\Resources\User as UserResource`.

### Типизация

- Режим: `declare(strict_types=1);` в каждом PHP-файле.
- Нативные типы у параметров, свойств и возврата; nullable — `?int`, union — с пробелами: `string | false`.
- Только строгие сравнения; null — `=== null`, пустой массив — `=== []`. `empty()` и yoda-условия не используются.
- PHPStan без baseline, `ignoreErrors` и `@phpstan-ignore`: ошибку исправляют типом.

| Ситуация | Как пишут |
|---|---|
| конфиг | `config()->string('…')`, `->integer()`, `->array()` |
| ввод запроса | `$this->integer('offset')`, `$this->string('text')->toString()` |
| текущий пользователь | `$this->currentUser()` в контроллере; иначе `/** @var User $user */ $user = Auth::user();` |
| связь модели | `@return BelongsTo<User, $this>` |
| коллекция | `@return Collection<int, Message>` — в интерфейсе и в реализации |
| массив | `@return array<string, mixed>`, shapes `array{email: string}` |

- `/** @var int|null */` внутри массивов `rules()` и `toArray()` — подсказка типа для OpenAPI, не удалять.
- PHPDoc, повторяющий нативный тип, не пишут. У моделей `@property` на все колонки и связи.

### Структура файла

```php
<?php

declare(strict_types=1);

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

class ChunkRequest extends FormRequest
{
    // константы → свойства → конструктор → публичные методы → приватные
}
```

- Импорты: классы, функции, константы; по одному `use` на строку. Глобальные классы — без `use`, с `\`: `\RuntimeException`.
- Комментарии — на английском, про «почему».
- Цикломатическая сложность метода не больше 10, вложенность не больше 5.

### DI / Инъекция зависимостей

- Паттерн: внедрение через конструктор, если зависимость нужна нескольким методам; через аргумент метода — для одного (`handle()` джоб и команд, `ProfileController`).
- Репозитории — только по интерфейсу, `bind` в `RepositoriesServiceProvider`; сервисы — по конкретному классу.
- Провайдеры регистрируются в `config/app.php`. `app()` и `resolve()` в `app/` не вызываются.
- Фасады — для инфраструктуры: `Auth`, `DB`, `Storage`, `Log`, `Hash`, `Cache`.

### Где в проекте два стиля

Конструкторы (promotion + `readonly` или явные свойства), доступ к модели (репозиторий или прямой `Model::query()`), текущий пользователь (параметром или через `Auth::user()`), `Carbon\Carbon` или `Illuminate\Support\Carbon`: в проекте встречаются оба варианта; в новом коде следуй соседним файлам модуля, существующий код без просьбы не переписывай.

### Ошибки

- Своих классов исключений и `try/catch` в `app/` нет: исключения доходят до `app/Exceptions/Handler.php`, ответ всегда JSON.
- Отказ клиенту — исключение Symfony из контроллера или сервиса: `AccessDeniedHttpException`, `NotFoundHttpException`, `BadRequestHttpException`, сообщение на английском. Нет записи — `findOrFail()`.
- Нарушенный инвариант или сбой инфраструктуры — `\LogicException`, `\InvalidArgumentException`, `\RuntimeException`.
- Джоба: `public int $tries = 5; public int $backoff = 5;`, `failed(\Throwable $exception)` пишет `Log::error(…)`.

### Антипаттерны

- `Application::configure()->withMiddleware()/withRouting()/withExceptions()`, `bootstrap/providers.php`: каркас старого образца — `Http/Kernel.php`, `Console/Kernel.php`, `Exceptions/Handler.php`.
- Policies/gates и права в `authorize()`: владение сверяют вручную по `owner_id`.
- Возврат модели из контроллера в обход Resource; чужой профиль без `Visibility`.
- `env()` вне `config/`; джоба индексации без `->afterCommit()`.
- Запись сообщения в обход `SendService` или только в одну из двух копий.
- Попутное введение enum, `readonly class`, `$casts`.

### Примеры

Правильно (`MessagesController::send`, `SearchRequest`):
```php
$message = DB::transaction(fn() => $this->sendService->send($user->id, $request->getDialogId(), $request->getText()));

// read after sending: SendService creates the partner dialog if it did not exist
event(new MessageSent(Dialog::query()->findOrFail($request->getDialogId())));

return new MessageResource($message)->response()->setStatusCode(JsonResponse::HTTP_CREATED);
```
```php
public function getText(): string
{
    return $this->string('text')->toString();
}
```

Неправильно:
```php
// нет FormRequest, проверки owner_id и второй копии; событие внутри транзакции; наружу уходит модель
return DB::transaction(function () use ($request) {
    $message = Message::create($request->all());
    event(new MessageSent($message->dialog));

    return $message;
});
```

### Команды

PHP и `vendor/bin` есть только в сервисе `app`; запуск — из корня основного дерева, не из `.worktrees/*`.

- Все линтеры: `make lint` (`make cs-check`, `make phpcs`, `make phpstan`); показать все ошибки сразу — `make -k lint`
- Исправить стиль: `make cs-fix` (весь репозиторий) или `docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/php-cs-fixer fix app/Services/Message/SendService.php`
- Перед сдачей работы: `make check`
