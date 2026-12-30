# rules-fix: реализация групп 1, 3, 4

Все пункты групп 1, 3 и 4 плана `rules-fix-app.md` сделаны, дизайн не менялся.

## Файлы (`app/`)

- Группа 1: `Http/Controllers/Api/{DialogsController,MessagesController}`, `Repositories/Dialog/{DialogRepository,DialogRepositoryInterface}`, `Services/Message/{DeleteService,SendService}`
- Группа 3: `Repositories/QueueMessage/{QueueMessageRepository,QueueMessageRepositoryInterface}`, `Services/QueueMessage/PublishService`
- Группа 4: `Services/Elasticsearch/MessageIndex`, `Repositories/Message/{MessageRepository,MessageRepositoryInterface}`, `Jobs/{MessageAddToIndex,MessagesDeleteFromIndex}`, `Console/Commands/Elasticsearch/CreateIndex`

## Новые сигнатуры

- `DialogRepositoryInterface::delete(int $id, int $ownerId): void`
- `DialogRepositoryInterface::restore(int $id, int $ownerId): Dialog`
- `QueueMessageRepositoryInterface::markSuccess(int $id, int $attempts): void`
- `QueueMessageRepositoryInterface::markAttempted(int $id, int $attempts, string $error, Carbon $availableAt): void`
- `QueueMessageRepositoryInterface::markFailed(int $id, int $attempts, string $error): bool`
- `MessageIndex::add(array $ids): void` — `int[]`, строки читает сам, удалённые пропускает
- `MessageIndex::search(string $text, int $dialogId, int $offset, int $limit): array`
- `MessageRepositoryInterface::searchInDialog(string $text, int $dialogId, int $offset): Collection`
- Удалены `MessageIndex::COLUMNS`, `MessageAddToIndex::uniqueId()` и `ShouldBeUnique`

## Уточнения к плану

- 1.3: комментарий о пропускаемых id в `DeleteService` теперь называет и чужие.
- 1.4: комментарий `a deleted dialog keeps its messages until it is restored` ушёл вместе с заменённым блоком; поведение прежнее, удалённый диалог даёт 404.
- 3.1: `getExhausted()` по-прежнему выбирает `status`, хотя `finishAttempt()` его больше не читает. План этого не касается, оставлено.
- 4.1: PHPStan принял `modelKeys()` как `int[]`, правка типа не понадобилась.

## Проверки

- `php -l`, `php-cs-fixer check`, `phpcs` по 15 изменённым файлам — чисто.
- `phpstan analyse app database` — без ошибок.
- Не запускались: тесты, `make openapi` (404 и 400 в схеме не подтверждены), `docker-compose restart queue reverb`.

Что покрыть тестами и какие тесты сломаются — в разделах групп 1, 3 и 4 плана, добавить нечего.
