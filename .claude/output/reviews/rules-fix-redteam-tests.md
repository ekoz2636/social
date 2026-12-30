# rules-fix: атака на тесты

## Повторная атака, 2026-12-30

Проверен diff `b9be37d..546460a` по `tests/` и `.claude/rules/php/tests.yaml`. Полный прогон: `OK (221 tests, 804 assertions)`. Мутации не повторялись: для № 1 и теста лога их сделал исполнитель, чтение кода им не противоречит.

| # | Было | Состояние |
|---|---|---|
| 1 | BLOCK | Исправлено: `MessageDeleteTest::testNotFound`, наборы «неизвестный id» и «своё удалённое», 404 с одним текстом |
| 2 | BLOCK | Исправлено: `testDialogWithoutPartnerCopyIsRejected` удалён |
| 3 | BLOCK | Снято решением пользователя: тест остаётся, `except` у `tests.no-trivial` расширен и называет таймаут подтверждения |
| 4 | WARN | Исправлено: `last_error` сравнивается с точным текстом |
| 5 | WARN | Исправлено: один запрос, `deletedAt` сверяется со значением |

**`QueueMessagesTest::testLogOfTheFailureHasNoTextOfTheMessage`**: возражений нет.
- Подходит под новый `except` у `tests.no-log-assert`.
- Пустым не пройдёт: проверено, что текст есть в теле строки и что запись лога ровно одна.
- Ловит и открытый текст, и тело в base64; косые черты в JSON не экранируются, поэтому сравнение с base64 верное.
- Состояние реальное: рассылка не удалась в пятый раз. Сразу задать четыре попытки допустимо, паузы проверяет `testPausesAndFailureAfterTheFifthAttempt`.

Правки ничего не сломали. Вопросов нет.

---

Ниже — первая атака, для истории. Её вердикт был BLOCK.

Режим `tests`, diff `master...HEAD`, 2026-12-30. Полный прогон: `OK (220 tests, 797 assertions)`. Выводы проверены временными мутациями `app/` и `routes/` (файлы восстановлены), остальное — чтением кода.

## Находки

| # | Уровень | Место | Проблема | Правило | Доказательство | Как исправить |
|---|---|---|---|---|---|---|
| 1 | BLOCK, добавить | `tests/Feature/Api/MessageDeleteTest.php:225`, `testNotFound` | Повторное удаление своего уже удалённого сообщения больше не проверяется. На master второй запрос этого же теста ждал 404. План убрал его как «ту же ветку», но это другое условие: не «строки нет», а `deleted_at IS NULL` | `tests.likely-input-covered` | Мутация `Message::query()` → `Message::withTrashed()` в `app/Services/Message/DeleteService.php:37`: все 220 тестов зелёные. При ней повтор даст 200 вместо 404 и лишнюю задачу индекса. Ввод обычный: вторая вкладка, повтор запроса. `testOwnDeletedMessageKeepsItsDeletedAt` это не ловит: его держит `whereNull('deleted_at')` в `massDelete()` | DataProvider из двух наборов: неизвестный id и своё удалённое сообщение. 404 с тем же текстом |
| 2 | BLOCK, удалить | `tests/Unit/Events/MessageSentTest.php:22`, `testDialogWithoutPartnerCopyIsRejected` | Ни один запрос не приводит к такому состоянию. Подтверждённый план удаляет тест, исполнитель оставил его сам | `tests.realistic` | `MessagesController::send()` читает диалог после `SendService`, а тот всегда создаёт копию собеседника. `throw` в `app/Events/MessageSent.php:32` нужен типу | Удалить по плану. Оставить можно только решением пользователя |
| 3 | BLOCK, удалить | `tests/Unit/Services/QueueMessage/BrokerQueueTest.php:82`, `testConfirmationTimeoutIsNotSuccess` | Заглушка бросает исключение, тест ждёт его же. Ветки в `BrokerQueue` нет. Подтверждённый план удаляет тест, исполнитель оставил его сам | `tests.no-trivial` | `BrokerQueue.php:40`: `try/catch` нет, `CLAUDE.md` (Errors) его запрещает | Удалить по плану. Довод за сохранение: если таймаут проглотить, сообщение потеряется, и другого теста на это нет. Тогда нужно решение пользователя |
| 4 | WARN | `tests/Feature/QueueMessagesTest.php:539` | `assertNotNull(last_error)` не отличает нужный отказ от любого другого | `tests.strict-assert` | Без проверки в `PublishService.php:70` возвращаемый тип `restoreJob()` даст `TypeError`, строка так же станет `attempted` (чтение кода) | Сравнить с `RuntimeException: Body of the message is not a job` |
| 5 | WARN | `tests/Feature/Api/ProfileTest.php:79-80` | Один и тот же профиль запрашивается дважды | `tests.one-act` | `assertOtherProfile()` и второй `get()` | Взять `deletedAt` из первого ответа |

Находки 2 и 3 — отступления от плана, который подтвердил пользователь. Третье отступление, `testReplyOfTheBrokerIsNotAwaitedForever`, правилам соответствует: `channel_rpc_timeout` (`config/queue.php:85`) подходит под `except` у `tests.no-trivial`, без него зависший брокер молча блокирует процесс. Пользователю о нём нужно только сообщить.

## Лог `Queue message has failed`

Подтверждено: если добавить `body` в контекст `PublishService::fail()` (`:98`), все 220 тестов зелёные. На master это ловил `testPausesAndFailureAfterTheFifthAttempt`. В теле `MessageSent` лежит модель с текстом сообщения.

По правилам тест **не нужен**, это не находка: `tests.no-log-assert` прямо запрещает такую проверку, критерий «нет проверок лога» подтверждён пользователем. Запрет на текст сообщений в логе задан `log.has-id` и комментарием в коде, его проверяет `php-reviewer`. Чтобы вернуть тест, нужен `except`, см. «Questions».

## Мутации

| Что сломано | Результат |
|---|---|
| `owner_id` в `dialogs/{id}`, `dialogs/delete`, `dialogs/restore`, `dialogs/chunk`, `messages/search`, `messages/chunk`, `messages/send` | падает тест каждого эндпоинта |
| `owner_id` в `MessagesController::getPartner()` | падает `testChunkOfWrongDialog`, «foreign» |
| `owner_id` при блокировке диалога в `DeleteService` | падает `testOwnMessageInForeignDialog` |
| `Visibility` убран в `dialogs/chunk`, `dialogs/{id}`, `messages/search`, `messages/chunk` | падает тест каждого эндпоинта |
| нет `Auth::setUser()` после смены пароля | падает `testSessionThatChangedThePasswordStaysLoggedIn` |
| `finishAttempt()` без `attempts` | падает `testLateProcessDoesNotOverwriteNewerAttempt` |
| `finishAttempt()` без `status` | падает `testFinishedMessageIsNotOverwrittenByTheLateProcess` |
| `requeueFailed()` без `whereNotExists` | падают `testRequeueSkipsMessageWithWaitingDuplicate`, `testRequeueReturnsOneOfEqualMessages` |
| `updateUpdatedAt()` без отката к `created_at` диалога | падает `testOwnMessagesAreDeleted` |
| `DeleteService` видит удалённые сообщения | **зелёные**, находка 1 |
| `body` в логе | **зелёные**, см. выше |
| `auth/logout` закрыт для удалённого профиля | **зелёные**, см. ниже |
| `requeueFailed()` без сравнения `queue`; `massDelete()` без повторного `owner_id` | **зелёные**, см. ниже |

Зелёные, но не находки:
- **`auth/logout`** удалённого профиля не проверялся и на master, в таблице подтверждённого плана стоит «—». Правило маршрута (`routes/api.php:31`) дёшево закрепить одним кейсом, но это по желанию.
- **`queue` в `requeueFailed()`**: каждая задача всегда идёт в одну очередь, одинаковое тело в двух очередях не возникает (`tests.realistic`).
- **`owner_id` в `massDelete()`** — вторая защита; первую проверяет `testForeignMessageIsSkippedNextToOwn`.

## Таблица кейсов

Кейсы одной строки имеют одинаковый вердикт. Наборы перечислены, если их судьба разная.

| Кейс | Ветка | Вердикт | Правило |
|---|---|---|---|
| AccessTest: `testGuest` (16), `testDeletedProfile` (13) | `routes/api.php`, группы `auth` и `deleted`; списки совпадают с маршрутами | оставить | обязательный набор |
| AuthTest, RegisterTest: все | `AuthController`, `RegisterRequest`, `RegisterService` | оставить | обязательный набор |
| ProfileValidationTest: все | `HasDateOfBirth`, `EditSaveRequest`, `SettingsSaveRequest` | оставить | регрессия |
| ChangePasswordTest: все | `ChangePasswordRequest`, `TrimStrings`, `ProfileController::changePassword()` | оставить | регрессия |
| Api/ProfileTest: `testDeletedProfile` | `Visibility::getUser()`, `trashed()` | оставить, № 5 | `tests.one-act` |
| Api/ProfileTest: остальные | `Visibility::getUser()`, `ProfileController` | оставить | — |
| Feature/ProfileTest: два кейса аватара | `UserRepository::save()`, `EditSaveRequest` | оставить до слияния с `s3-avatars` | план, шаг 8 |
| Feature/ProfileTest: остальные | `UserRepository::save()`, `saveSettings()` | оставить | обязательный набор |
| DialogsChunkTest: все | `DialogRepository::chunk()`, `Resources/Dialog.php` | оставить | — |
| Api/DialogTest: все | `DialogsController`, `DialogRepository::delete()`, `restore()` | оставить | обязательный набор |
| Unit/Models/DialogTest: 2 набора | `Dialog::getChannelName()` | оставить | — |
| MessagesTest: все | `MessageRepository`, `SendService`, `MessagesController` | оставить | обязательный набор |
| MessageDeleteTest: `testNotFound` | `DeleteService.php:37,40` | добавить набор, № 1 | `tests.likely-input-covered` |
| MessageDeleteTest: остальные | `DeleteService`, `massDelete()`, `updateUpdatedAt()` | оставить | регрессия |
| DialogLockTest: все | `lockForUpdate()` в `SendService` и `DeleteService` | оставить | гонки |
| Api/MessageSentTest: оба | тело `MessageSent` | оставить | контракт |
| Unit/Events/MessageSentTest: `testSenderCopyIsRejected` | `MessageSent.php:36` | оставить | доступ |
| Unit/Events/MessageSentTest: `testDialogWithoutPartnerCopyIsRejected` | `MessageSent.php:32` | удалить, № 2 | `tests.realistic` |
| BroadcastingAuthTest, CsrfTest, ErrorsTest: все | `DialogChannel`, `Kernel.php`, `Handler.php`, лимитеры | оставить | — |
| QueueMessagesTest: `testUnreadableBodyDoesNotStopTheNextMessage` | `PublishService.php:70` | оставить, № 4 | `tests.strict-assert` |
| QueueMessagesTest: `testSchedule`, `testScheduleDoesNotDependOnTheCache` | `Console/Kernel.php` | оставить | `except` у `tests.no-trivial` |
| QueueMessagesTest: остальные | `EnqueueService`, `PublishService`, `QueueMessageRepository` | оставить | потеря данных, гонки |
| MessageIndexTest: все | `MessageIndex` | оставить | — |
| EmailTest: все | `Email::obfuscateEmail()` | оставить | — |
| BrokerQueueTest: `testConfirmationTimeoutIsNotSuccess` | ветки нет | удалить, № 3 | `tests.no-trivial` |
| BrokerQueueTest: `testReplyOfTheBrokerIsNotAwaitedForever` | `config/queue.php:85` | оставить | `except` у `tests.no-trivial` |
| BrokerQueueTest: остальные | `BrokerQueue`, `AppServiceProvider` | оставить | — |

`LoggerTest` и `E2eResetTest` в diff не меняются.

## Удалённые тесты

Замены из отчёта `rules-fix-impl-tests.md` сверены с кодом. Неверна одна: `testNotFound` на master проверял ещё и удалённое сообщение, а отчёт об этой потере не говорит (находка 1). Остальные ветки действительно закрыты названными тестами.

## Questions

Открытых нет. Пользователь решил вернуть проверку лога и оставить тест из находки 3.

## Verdict: PASS
