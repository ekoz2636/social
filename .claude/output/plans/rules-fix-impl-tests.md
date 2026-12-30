# rules-fix: тесты, шаги 1 и 2

Сделаны только шаги 1 и 2 «Порядка правок» из `rules-fix-tests.md`. Ничего из шагов 3-7 не удалялось.

## Что изменено

- **Таблица А (404):** `Api/DialogTest`, `Api/MessageDeleteTest`, `MessagesTest`. Кроме кода проверяется `message`. Случай 400 в `testDeleteFail` теперь из двух своих диалогов.
- **Таблица Б (id вместо моделей):** `ProfileTest`, `Api/ProfileTest`, `QueueMessagesTest`, `MessagesTest`, `Api/MessageDeleteTest`.
- **`MessageIndexTest`** переписан: настоящие строки в базе. Лишние запросы убраны по таблице файла.
- **Кейс 8:** `MessageDeleteTest::testForeignMessageIsSkippedNextToOwn`.
- **Кейс 9:** `DialogLockTest::testDialogIsLockedBeforeMessagesAreDeleted`; `MessageSendLockTest.php` переименован в `DialogLockTest.php`.

Без правок прошли `VisibilityTest`, `ChangePasswordTest` и остальные старые тесты.

## Проверка мутациями (`DeleteService`)

| Убрано | Результат |
|---|---|
| `lockForUpdate()` | падает кейс 9: `Failed asserting that false is true` |
| `where('owner_id', …)` у сообщений | падает кейс 8 (400 вместо 200), а также `testForeignMessage` и `testForeignMessageInForeignDeletedDialog` (другое сообщение) |

Код восстановлен, `git diff app/` совпадает с сохранённой копией.

## Прогон

- PHPUnit, после восстановления кода: `OK (217 tests, 863 assertions)`; до правок было 215 и 853.
- `php-cs-fixer check`, `phpcs`, `phpstan analyse` по проекту: без ошибок.
- Ошибок в `app/` тесты не нашли.
