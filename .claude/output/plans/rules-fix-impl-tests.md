# rules-fix: тесты

Шаги 1-7 «Порядка правок» из `rules-fix-tests.md` сделаны. Шаг 8 ждёт слияния с `s3-avatars`.

## Прогоны

| Когда | Результат |
|---|---|
| До правок | 215 тестов, 853 проверки |
| После шагов 1-2 | `OK (217 tests, 863 assertions)` |
| После шага 4 | `OK (233 tests, 883 assertions)` |
| После шага 5 | `OK (230 tests, 864 assertions)` |
| Шаг 6, новые кейсы рядом со старыми | `OK (251 tests, 939 assertions)` |
| После удалений шага 6 и шага 7, дважды | `OK (220 tests, 796 assertions)` |
| После шагов 3-7 | `OK (220 tests, 797 assertions)` |
| После замечаний red-team | `OK (220 tests, 798 assertions)` |
| Последний, с проверкой лога | `OK (221 tests, 804 assertions)` |

`php-cs-fixer check`, `phpcs`, `phpstan analyse` по проекту: без ошибок. `app/` не менялся. Ошибок в `app/` тесты не нашли.

Мутации (шаг 2, `DeleteService`): без `lockForUpdate()` падает `DialogLockTest::testDialogIsLockedBeforeMessagesAreDeleted`; без фильтра `owner_id` падает `MessageDeleteTest::testForeignMessageIsSkippedNextToOwn`.

## Добавлено

- `Api/AccessTest`: `testGuest` (16 маршрутов), `testDeletedProfile` (13 маршрутов)
- `Api/MessagesTest`: `testSearchInForeignDialog`, `testSearchWithDeletedPartner`, `testChunkWithDeletedPartner`, неизвестный диалог в `testChunkOfWrongDialog` и `testSendToWrongDialog`, `testSendValidation`
- `Api/DialogsChunkTest::testDeletedPartner`
- `Api/MessageDeleteTest`: `testForeignMessageIsSkippedNextToOwn`, `testDialogMovesBackToTheLatestRemainingMessage`, `testMessagesOfTwoDialogs`
- `Api/DialogLockTest::testDialogIsLockedBeforeMessagesAreDeleted`
- `Api/ChangePasswordTest::testWrongData`: новый набор «новый пароль короче 6»

## Перенесено

| Было | Стало |
|---|---|
| `Feature/DialogsTest` | `Api/DialogsChunkTest` |
| `Feature/MessagesTest` | `Api/MessagesTest` |
| `Api/MessageSendLockTest` | `Api/DialogLockTest` |
| `Unit/Services/BrokerQueueTest` | `Unit/Services/QueueMessage/BrokerQueueTest` |
| `Api/DialogTest::testChannelNameIsSortedAsNumbers` | `Unit/Models/DialogTest` |
| `AuthTest::testRegister*` | `RegisterTest`: `testRegisterWithDateOfBirth`, `testWrongData`, `testTakenEmail` |
| «завтра» из `ProfileTest` и `RegisterTest` | `ProfileValidationTest::testDateInTheFuture` |
| 400 из `MessagesTest::testDeleteFail` | `MessageDeleteTest::testMessagesOfTwoDialogs` |

## Удалено, поведение закрыто другим тестом

| Удалено | Чем закрыто |
|---|---|
| `Unit/User/VisibilityTest` | `Api/ProfileTest`: `testOwnProfileIsNotHidden`, `testVisibilityOfOtherProfile`, `testDeletedProfile` |
| `Unit/User/DateOfBirthTest` | `ProfileTest::testEditSave`, `testEditSaveEmptyDateOfBirth`, `RegisterTest`, `ProfileValidationTest::testDateDoesNotExist` |
| `Unit/TimestampsTraitTest`, объект и строка | `DialogTest::testDeleteAndRestoreAcceptNumericString`, `QueueMessagesTest::testOldFinishedMessagesArePruned` |
| `Unit/Events/MessageSentTest::testReceiverCopyIsBroadcast` | `Api/MessageSentTest::testPayloadContract` |
| 401 и 403 в `ErrorsTest`, `AuthTest`, `Api/ProfileTest`, `MessageDeleteTest` | `AccessTest`; `/api/me` удалённого - `AuthTest::testLoginOfDeletedUser` |
| `RegisterTest`: `testRegisterFull`, `testRegisterFail*` | `testRegisterWithDateOfBirth`, `testWrongData`, `testTakenEmail`; даты - `ProfileValidationTest` |
| `ProfileTest`: `testDelete`, `testRestore` | `Api/ProfileTest::testDeleteAndRestore` |
| `ProfileTest`: `testEditSaveSimple`, `testEditSaveDateOfBirth*`, `testEditSaveSimpleValidationError` | `testEditSave`, `testEditSaveWrongNames`, `ProfileValidationTest` |
| `ProfileTest::testChangePassword*`, `ChangePasswordTest::testConfirmation*`, `testEmptyConfirmationIsRejected` | `ChangePasswordTest`: `testWrongData`, `testEdgeWhitespaceOfTheNewPasswordIsKept` |
| `DialogsTest`: `testDialogDelete`, `testDialogRestore` | `DialogTest::testDeleteAndRestoreAcceptNumericString` |
| `MessagesTest`: `testDelete`, `testDeleteFail` | `MessageDeleteTest`: `testOwnMessagesAreDeleted`, `testNotFound`, `testForeignMessage`, `testMessagesOfTwoDialogs` |
| `MessagesTest::testSearchToolConnection` | `MessagesTest::testSearch` |
| `MessageDeleteTest::testForeignMessageInForeignDeletedDialog` | `testForeignMessage` |
| `BroadcastingAuthTest::testActiveProfile`, 4 набора `malformedChannels` | `testOwnDialogChannel`; оставшиеся 4 набора |
| `CsrfTest`: `testWrongToken`, `testReadingIsNotChecked` | `testWithoutToken`; `testTokenFromCookie` (GET без токена) |
| `QueueMessagesTest`: `testFailedJobDoesNotReachTheClient`, `testMessageWithoutModelIsAttempted`, «таймаут», «закрыто соединение» | `testErrorOfOneMessage`, `testBrokerIsUnavailable` |
| `QueueMessagesTest`: `testMessageIsClaimedOnce`, `testNothingToPublishDoesNotNeedTheBroker` | `testMessageTakenByParallelProcessIsNotClaimed`; `testBrokerIsUnavailable` (раннее подключение изменило бы счётчики попыток) |
| 3 набора нечитаемого тела, 3 набора паузы | оставшийся набор: та же ветка; `testPausesAndFailureAfterTheFifthAttempt` |

## Удалено без замены

- `UserFactoryTest`: константа фабрики, кода `app/` нет.
- `CsrfTest`: `testCrossSiteRequest`, `testSameOriginRequest`: поведение фреймворка.
- `BroadcastingAuthTest`, канал `user.{id}`: отклоняет фреймворк.
- `TimestampsTraitTest`, `DateInterval` -> `null`: такое значение никто не передаёт.
- `DateOfBirthTest`, `InvalidDateException`: до неё не доходит, раньше срабатывает `checkdate`.
- `Unit/Events/MessageSentTest::testDialogWithoutPartnerCopyIsRejected`: `throw` в `Events/MessageSent.php` остаётся без теста, ни один запрос к нему не приводит.
- `QueueMessagesTest`, проверки лога (критерий приёмки). Больше не проверяется, что проигравший процесс не пишет в лог. Проверка на текст личных сообщений возвращена, см. ниже.

## Замечания red-team (`rules-fix-redteam-tests.md`)

- **№ 1.** При шаге 6 из `MessageDeleteTest::testNotFound` пропала проверка своего уже удалённого сообщения, и этот отчёт о потере не говорил. План считал её той же веткой, но это другое условие (`deleted_at IS NULL`). Возвращена набором «own and already deleted»: 404 с тем же текстом. Мутация `Message::withTrashed()` в `DeleteService`: набор падает (200 вместо 404), файл восстановлен, `git diff app/` пуст.
- **№ 2.** `testDialogWithoutPartnerCopyIsRejected` удалён по плану, проверка в `app/` осталась.
- **№ 4.** `testUnreadableBodyDoesNotStopTheNextMessage` сравнивает текст `last_error`.
- **№ 5.** `Api/ProfileTest::testDeletedProfile` делает один запрос и сравнивает точное значение `deletedAt`.
- **№ 3, решение пользователя:** `BrokerQueueTest::testConfirmationTimeoutIsNotSuccess` остаётся, `except` добавлен в `tests.no-trivial`.
- **Лог, решение пользователя:** добавлен `QueueMessagesTest::testLogOfTheFailureHasNoTextOfTheMessage`: запись `Queue message has failed` есть, но в ней нет ни текста личного сообщения, ни тела. Мутация `'body' => $queueMessage->body` в `PublishService::fail()`: тест падает, файл восстановлен, `git diff app/` пуст.

## Отступления от плана

Оставлены два теста, которые план удаляет: их поведение больше ничто не проверяет.

- `BrokerQueueTest::testConfirmationTimeoutIsNotSuccess`: таймаут подтверждения не считается успехом.
- `BrokerQueueTest::testReplyOfTheBrokerIsNotAwaitedForever`: без `channel_rpc_timeout` зависший брокер блокирует запрос.

Неточность плана (кейс 5): в `messages/chunk` без `withoutGlobalScope` не будет 500. `MessagesController::chunk()` возьмёт собеседника через `getPartner()`, и `testChunkWithDeletedPartner` пройдёт. Тест держит `Visibility`, а не этот scope. Вывод сделан чтением кода.

## Критерии приёмки

| Критерий | Итог |
|---|---|
| Нет «нет» и «слабо» в таблице эндпоинтов | да, см. ниже |
| Все регрессионные кейсы на месте | да; часть наборов той же ветки убрана по плану |
| Нет `if`, выбирающего между наборами | да; `if` остались в обработчиках SQL и событий и во вспомогательном коде |
| Нет `sleep()` и проверок лога, кроме `LoggerTest` | да, кроме одной проверки приватности по решению пользователя |
| Чужой и неизвестный объект отвечают одинаково | да: `DialogTest::testWrongDialog` и такие же кейсы остальных эндпоинтов; `messages/search` в обоих случаях отдаёт пустой список, проверен только чужой диалог |
| `messages/delete` со своим и чужим: 200, чужое цело | да |
| Тест блокировки падает без `lockForUpdate()` | да, проверено на шаге 2 |
| `TestCase.php` и `E2eResetTest.php` не изменены | да |
| Проверки `make check` зелёные | частично: тесты и линтеры зелёные, `openapi-check` не запускался |

## Эндпоинты

| Пробел из плана | Чем закрыт |
|---|---|
| 401 и 403 `account_deleted` у всех маршрутов | `AccessTest` |
| `dialogs/chunk`, чужой (слабо) | `DialogsChunkTest::testChunk`: точный список id |
| `dialogs/delete`, `dialogs/restore`, 404 | `DialogTest`: `testDeleteOfWrongDialog`, `testRestoreOfWrongDialog` |
| `messages/search`, чужой | `MessagesTest::testSearchInForeignDialog`: 200 и `[]` |
| `messages/chunk`, 404 | `MessagesTest::testChunkOfWrongDialog` |
| `messages/send`, 404 и 422 | `MessagesTest`: `testSendToWrongDialog`, `testSendValidation` |

## Осталось

`.claude/memory/analysis/{testing-patterns,infra,storage}.md` ссылаются на старые `Feature/DialogsTest.php` и `Feature/MessagesTest.php`.
