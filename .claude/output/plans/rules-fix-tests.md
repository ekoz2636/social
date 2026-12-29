# rules-fix: тесты под `.claude/rules/php/tests.yaml`

Фаза: DIAGNOSIS (fix-code). Ветка `rules-fix` от master. Зона: `tests/`, `database/factories/`. Сейчас 176 тест-методов в 26 файлах, просмотрены все. Тесты не запускались, вердикты сделаны чтением кода.

## Цель и границы

- Убрать дубли и тривиальные кейсы, закрыть обязательный набор каждого эндпоинта, усилить слабые проверки.
- Входит: все изменения в `tests/`. Не входит: `app/` и `database/factories/` (план `rules-fix-app.md`, ниже «план app»), новые тесты ветки `s3-avatars`, `../social-frontend`.
- Регрессионные тесты багов не удаляются. Они помечены «рег.» с коммитом.

Сокращения путей: `Ctl` = `app/Http/Controllers/Api`, `Req` = `app/Http/Requests`, `Repo` = `app/Repositories`, `Svc` = `app/Services`. Правила пишутся без префикса `tests.`.

## Главное

1. **Нет обязательных кейсов.** 401 не проверен у 9 маршрутов из 16, 403 `account_deleted` не проверен у 9 из 13. У `messages/send` нет 404 и проверки ошибок 422.
2. **Поиск в чужом диалоге не проверен вообще.** Фильтр по `owner_id` в `Repo/Message/MessageRepository.php:54` добавлен как исправление утечки (184a466), теста на него нет.
3. **Удалённый собеседник не проверен** в `dialogs/chunk`, `messages/chunk`, `messages/search`. У каждого свой `withoutGlobalScope` и свой вызов `Visibility`.
4. **Слабые проверки записи.** `Feature/ProfileTest` смотрит на объект в памяти, а не на строку в базе. `testSettingsSave` в трети запусков пройдёт и без записи `visibility_mode`: фабрика сама может дать 0.
5. **Дубли.** Целиком удаляются 4 юнит-файла: `VisibilityTest`, `DateOfBirthTest`, `TimestampsTraitTest`, `UserFactoryTest`.
6. **Правки `app/` ломают часть тестов**: 404 вместо 403 и id вместо моделей. Больше всех меняется `MessageIndexTest`: ему нужны настоящие строки в базе. См. «Тесты, зависящие от правок app/».

## Таблица кейсов

### Feature/Api/AuthTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testLogin | `Ctl/AuthController.php:29`, `Req/User/LoginRequest.php:36` | оставить, добавить `data.email` = `test_ap********@exa****.com`: маска нигде не проверена через HTTP | strict-assert |
| testLoginOfDeletedUser | `app/Providers/CustomUserProvider.php` (вход и чтение по id) | оставить | — |
| testLoginWithWrongCredentials | `AuthController.php:25`; `LoginRequest.php:25` | разделить: DataProvider (неверный пароль, неизвестный email) и отдельный тест 422 на пустое тело | merge-similar, one-act |
| testLoginRateLimit | `app/Providers/RouteServiceProvider.php`, лимитер `auth` | оставить (последовательность) | — |
| testRegister | `Svc/User/RegisterService.php:38` | перенести в RegisterTest, добавить `Hash::check` и `date_of_birth` из базы | strict-assert |
| testRegisterValidation | `Req/User/RegisterRequest.php:48-49`, `:36` | слить в провайдер RegisterTest; уникален только `email` массивом | one-branch-one-case |
| testRegisterWithTakenEmail | `RegisterRequest.php:47` | перенести в RegisterTest, DataProvider: активный и удалённый владелец email | merge-similar |
| testLogout | `AuthController.php:42-44` | оставить, последний запрос с 401 уходит в AccessTest | one-act |
| testMe | `AuthController.php:51` | оставить, 401 уходит в AccessTest | one-act |

### Feature/Api/RegisterTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testRegister | `RegisterService.php:34` (без даты) | оставить, проверить `date_of_birth === null`; очистку перенести в `tearDown()` | strict-assert |
| testRegisterFull | `RegisterService.php:38` | удалить: дубль `AuthTest::testRegister` | one-branch-one-case |
| testRegisterFailFirstname, FailLastname, FailEmail, FailPassword | `RegisterRequest.php:47-50` | слить в один DataProvider: короткое имя, нет имени, нет фамилии, неверный email, email массивом, пароль не подтверждён | merge-similar |
| testRegisterFailTakenEmail | `RegisterRequest.php:47` | удалить: дубль `AuthTest::testRegisterWithTakenEmail`; `deleted_at` здесь случайный | one-branch-one-case, no-random-in-assert |
| testRegisterFailDateOfBirth | `Req/User/HasDateOfBirth.php:26,32` | удалить: дубль `ProfileValidationTest::testDateDoesNotExist` и кейса «завтра», который переносится туда же. Подключение трейта к регистрации держит успешный тест с датой | one-branch-one-case |

### Feature/Api/CsrfTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testWithoutToken | `app/Http/Kernel.php:48` | оставить | — |
| testTokenFromCookie, testCookieIsAvailableToGuest | `routes/api.php:22`, `VerifyCsrfToken.php` (`$addHttpCookie`) | оставить: успех `csrf-cookie` и доступ гостя | — |
| testWrongToken | `Kernel.php:48` | удалить: дубль `testWithoutToken`; сравнение токена делает фреймворк | one-branch-one-case, no-trivial |
| testCrossSiteRequest, testSameOriginRequest, testReadingIsNotChecked | кода в `app/` нет, это `PreventRequestForgery` фреймворка | удалить | no-trivial |

### Feature/Api/ErrorsTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testGuest, testDeletedUser | `routes/api.php:33,39`, `DenyDeleted.php:23` | перенести в AccessTest вместе с точным телом ответа | merge-similar |
| testValidation | `Req/Message/ChunkRequest.php:25` | оставить: это 422 для `messages/chunk` | обязательный набор |
| testUnknownRoute | `app/Exceptions/Handler.php:27` | DataProvider из `/api/unknown` и `/`; `/dialogs` убрать, дубль `/` | merge-similar |
| testRateLimitIsCountedPerUser | `RouteServiceProvider.php`, лимитер `api` | оставить (последовательность) | — |

### Feature/ProfileTest.php (файл меняет и `s3-avatars`)

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testDelete, testRestore | кода проекта нет, `SoftDeletes` | удалить: дубль `Api/ProfileTest::testDeleteAndRestore` | no-trivial |
| testEditSaveSimple, testEditSaveDateOfBirth, testEditSaveDateOfBirthAsStrings | `Repo/User/UserRepository.php:18-21`, `Dto/User/SaveDto::getDateOfBirth()` | слить в один `testEditSave`: значения строками, как шлёт форма, плюс `about`; ответ и строка в базе | merge-similar, strict-assert |
| testEditSaveEmptyDateOfBirth | `SaveDto::getDateOfBirth()` (null), `EditSaveRequest.php:56` | оставить, читать из базы | strict-assert |
| testEditSaveSimpleValidationError | `EditSaveRequest.php:31-32` | оставить как DataProvider из двух наборов | merge-similar |
| testEditSaveDateOfBirthValidationError | `HasDateOfBirth.php:26,32` | удалить: 29 февраля — дубль `ProfileValidationTest::testDateDoesNotExist`, «завтра» перенести туда | one-branch-one-case |
| testEditSaveAvatar | `UserRepository.php:23-26,53` | не трогать до слияния; потом удалить как дубль `S3AvatarTest::testUploadReplacesTheOldObject` | strict-assert, конфликт |
| testEditSaveAvatarValidationError | `EditSaveRequest.php:40` | после слияния удалить: дубль `ProfileValidationTest::testSvgAvatarIsRejected` | one-branch-one-case, конфликт |
| testChangePassword | `UserRepository.php:35` | удалить: дубль `ChangePasswordTest::testEdgeWhitespaceOfTheNewPasswordIsKept` | one-branch-one-case |
| testChangePasswordValidationError | `ChangePasswordRequest.php:30`; `NotMatchCurrentPassword.php`; `MatchCurrentPassword.php` | удалить отсюда. Неверное подтверждение — дубль `testConfirmationIsComparedWithTheUntrimmedNewPassword`; «тот же пароль» и «неверный текущий» перенести в ChangePasswordTest | one-act |
| testChangePasswordNonStringValues | `is_string` в обоих правилах | перенести набором в ChangePasswordTest | merge-similar |
| testSettingsSave | `UserRepository.php:43-48` | оставить: `assertOk()`, чтение из базы, исходный `visibility_mode` = 2 | strict-assert, no-random-in-assert |
| testSettingsSaveValidationError | `SettingsSaveRequest.php:40-41` | оставить без правок: рядом вставка `s3-avatars` | — |

### Feature/Api/ProfileTest.php (файл меняет и `s3-avatars`)

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testOwnProfileIsNotHidden | `app/Helpers/User/Visibility.php:59` | оставить | — |
| testPublicProfile, testPrivateProfile, testInvisibleProfile | `Visibility.php:67-72` | слить в один DataProvider из трёх режимов | merge-similar |
| testDeletedProfile | `Visibility.php:63,75` | оставить | — |
| testNotFound | `Ctl/ProfileController.php:23`, `routes/api.php` (шаблон id) | DataProvider: неизвестный id и число длиннее bigint; `abc` убрать, тот же шаблон | merge-similar |
| testDeleteAndRestore | `ProfileController.php:28-39`, `DenyDeleted.php:23` | оставить (последовательность). Убрать 403 на `profiles/{id}` и `profile/delete` (уходят в AccessTest) и `/api/me` (дубль `testLoginOfDeletedUser`) | one-act |
| testGuest | `routes/api.php:33,39` | перенести в AccessTest | merge-similar |

### Feature/Api/ProfileValidationTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testDateDoesNotExist | `HasDateOfBirth.php:26` | рег. cb1295d. Оставить «31 февраля» и «не числа»; убрать «29 февраля» и «месяц 13», та же проверка `checkdate` | one-branch-one-case |
| testSvgAvatarIsRejected | `EditSaveRequest.php:40` | рег. cb1295d. Оставить, цикл заменить на DataProvider, файл удалять в `finally` | merge-similar |
| testEmailIsNotChangedWithoutNewValue | `SettingsSaveRequest.php:41` (`nullable`, `ignore`), `:47` | рег. b7f7c7c. DataProvider из трёх наборов: поля нет, `''`, свой email. `''` превращается в `null` и держит правило `nullable`; `null` убрать, та же ветка | merge-similar |
| testTakenEmail, testVisibilityModeIsRequired | `SettingsSaveRequest.php:41`, `:40` | оставить | — |

### Feature/Api/ChangePasswordTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testEdgeWhitespaceOfTheNewPasswordIsKept | `app/Http/Middleware/TrimStrings.php:19` | рег. (issues.md). Оставить | — |
| testConfirmationIsComparedWithTheUntrimmedNewPassword, testConfirmationIsRequired, testEmptyConfirmationIsRejected | `TrimStrings.php:20`, `ChangePasswordRequest.php:30` | рег. ca73620, e3b0d65. Слить в `testWrongData` с DataProvider, все три набора сохранить; добавить «тот же пароль», «неверный текущий», «пароль массивом», «новый короче 6». После каждого пароль в базе прежний | merge-similar |
| testOtherSessionsAreEnded, testSessionThatChangedThePasswordStaysLoggedIn | `Kernel.php:36,47` | рег. e953d09. Оставить | — |

### Feature/DialogsTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testChunk | `Repo/Dialog/DialogRepository.php:24-63`, `Resources/Dialog.php` | оставить: вместо структуры — значения; `data.*.id` ровно `[id]`, иначе утечка чужого диалога не видна | strict-assert |
| testChunkOffset | `DialogRepository.php:60-61` | оставить: `updated_at` обоих диалогов задать литералами, проверять точный список id, удаление в `finally` | no-random-in-assert |
| testEmptyChunk | `Ctl/DialogsController.php:36` | рег. b7f7c7c (был 500). Оставить | — |
| testDialogDelete, testDialogRestore | `DialogRepository.php:68,73` | удалить: дубль `Api/DialogTest::testDeleteAndRestoreAcceptNumericString` | one-branch-one-case |

### Feature/Api/DialogTest.php (файл меняет и `s3-avatars`)

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testDialogWithoutPartnerCopy, testDeletedPartner | `app/Models/Dialog.php:87`, `DialogsController.php:48` | оставить | — |
| testBothSidesGetTheSameChannelAfterTheFirstMessage | `Svc/Message/SendService.php:80` | оставить (последовательность) | — |
| testChannelNameIsSortedAsNumbers | `Models/Dialog.php:91` | перенести в `tests/Unit/Models/DialogTest.php`, цикл заменить на DataProvider | unit-path, merge-similar |
| testForeignDialog | `DialogsController.php:44` | оставить, 403 → 404 | контракт |
| testNotFound | `DialogsController.php:43`, шаблон id | DataProvider: неизвестный id и `abc`; удалённый диалог — отдельным тестом | one-act |
| testDeleteAndRestoreRejectWrongId (10 наборов, `if` в теле) | `Req/Dialog/DialogIdRequest.php:25` | рег. (issues.md, `"12abc"`). Разделить без `if`: `delete` — без id и с буквами на конце, `restore` — с буквами; `null`, дробь и массив — то же правило `required`/`integer` | merge-similar, one-branch-one-case |
| testDeleteAndRestoreAcceptNumericString | `DialogRepository.php:68,73` | оставить | — |
| testDeleteAndRestoreOfForeignDialog | `DialogsController.php:58,72` | разделить на `delete` и `restore`, у каждого чужой и неизвестный id; 403 → 404 | one-act, контракт |

### Feature/MessagesTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testSearchToolConnection | кода проекта нет, `ping()` клиента | удалить: без Elasticsearch падает и `testSearch` | no-trivial |
| testSearch | `Ctl/MessagesController.php:65`, `MessageRepository.php:38-57` | оставить: `refresh()` вместо `sleep(1)`, один запрос, точные `data.*.id`, `partner.id`, `owner.id` | strict-assert, one-act |
| testSearchPageIsFullAfterIndexIsCreatedWithDeletedMessages | `Commands/Elasticsearch/CreateIndex.php:33` | рег. 054983e. Оставить | — |
| testSearchOffsetIsLimited | `Req/Message/SearchRequest.php:28` | рег. 054983e. Разделить: DataProvider `-1` и `9981` → 422; `9980` → 200 | one-act |
| testChunk | `MessageRepository.php:81-86` | оставить: 21 сообщение с заданным `created_at`, DataProvider страниц (offset 0 и 20), удалённое сообщение сделать самым новым | no-random-in-assert, one-act |
| testEmptyChunk | `MessagesController.php:75,115-117` | рег. b7f7c7c. Оставить, собеседника удалить и ждать `/images/deleted.png`: проверит `withTrashed` в `:117` | likely-input-covered |
| testChunkOfAnotherUserDialog | `MessagesController.php:115` | DataProvider: чужой и неизвестный диалог | обязательный набор |
| testChunkOrderIsStableForSameCreatedAt | `MessageRepository.php:86` | оставить | — |
| testSend | `SendService.php:39-44` | оставить: значения ответа, `updated_at` обоих диалогов равен `created_at` сообщения | strict-assert |
| testSendFail | `SendService.php:32` | оставить: 403 → 404, вместо класса исключения проверить, что сообщений нет | strict-assert, контракт |
| testDelete | `Svc/Message/DeleteService.php:62` | удалить: дубль `MessageDeleteTest::testOwnMessagesAreDeleted` | one-branch-one-case |
| testDeleteFail | `DeleteService.php:41,43,47` | удалить: 404 — дубль `MessageDeleteTest::testNotFound`, чужое — дубль `testForeignMessage`; 400 перенести туда с двумя **своими** диалогами | one-act |

### Feature/Api/MessageDeleteTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testOwnMessagesAreDeleted | `DeleteService.php:62-64` | оставить, проверить `updated_at` диалога: сообщений не осталось, значит равен `created_at` диалога (`DialogRepository.php:120`) | strict-assert |
| testForeignDeletedMessageKeepsItsDeletedAt, testOwnDeletedMessageKeepsItsDeletedAt, testUnknownIdIsNotRemovedFromTheIndex | `DeleteService.php:38,61`, `MessageRepository.php:98-105` | рег. 80c3f65. Оставить | — |
| testForeignDeletedMessageStaysInTheIndex | `DeleteService.php:38`, `MessageRepository.php:105` | рег. 80c3f65. Оставить: создать активное сообщение, добавить в индекс, потом удалить. `add()` по id пропускает удалённые | — |
| testForeignMessage | `DeleteService.php:47` | оставить, 403 → 404 | контракт |
| testForeignMessageInForeignDeletedDialog | `DeleteService.php:47` | удалить после перехода на 404: дубль `testForeignMessage`, порядок двух проверок больше не меняет ответ | one-branch-one-case |
| testOwnMessageInForeignDialog | `DeleteService.php:56` | рег. 50665ca. Оставить, 403 → 404 | контракт |
| testOwnDeletedDialog | `DeleteService.php:54` | оставить | — |
| testNotFound | `DeleteService.php:41` | оставить неизвестный id; удалённое сообщение убрать, та же ветка | one-act |
| testValidation | `Req/Message/DeleteRequest.php:25-26` | DataProvider из двух наборов | merge-similar |
| testGuest, testDeletedProfile | middleware | перенести в AccessTest | merge-similar |

`addToIndex()` передаёт в `MessageIndex::add()` id.

### Feature/Api/MessageSentTest.php, MessageSendLockTest.php, BroadcastingAuthTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| MessageSentTest: оба кейса | `MessagesController.php:103`, `app/Events/MessageSent.php` | рег. e1293fc; тело события не описано в OpenAPI. Оставить | — |
| testBothDialogsAreLockedBeforeMessagesAreWritten | `DialogRepository.php:107-111` | рег. (issues.md, deadlock). Оставить 3 набора, `if` убрать: передавать `deleted_at` в `createPartnerDialog()` | merge-similar |
| testDialogIsLockedBeforePartnerCopyIsCreated, testPartnerCopyCreatedByParallelSendIsReused | `SendService.php:62,67,80` | оставить (гонки) | — |
| Broadcasting: testGuest, testDeletedProfile, testOwnDialogChannel, testForeignDialogChannel | `app/Broadcasting/DialogChannel.php` | оставить; чужой канал — рег. 184a466 | — |
| Broadcasting: testActiveProfile | драйвер `null` пускает всех | удалить: дубль `testOwnDialogChannel` | one-branch-one-case |
| Broadcasting: testUnknownDialogChannel | `DialogChannel.php`, запрос | оставить неизвестные id; канал `user.{id}` убрать, его отклоняет фреймворк | one-act |
| Broadcasting: testMalformedDialogChannel (8 наборов) | `DialogChannel.php`, `ID_PATTERN` | рег. 32f9256. Оставить 4: «свой id и буквы», «буквы и свой id», «буквы на конце», «больше bigint». Остальные 4 — тот же шаблон | one-branch-one-case |

### Feature/QueueMessagesTest.php

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testSendWrites…, testDeleteWrites…, testMessagesAreNotPublishedBeforeTheCommit, testRollbackRemovesMessages, testSendIsRolledBack…, testBrokerIsUnavailable, testErrorTextIsCleaned | `EnqueueService.php:30-44`, `PublishService.php:27-53,118` | оставить | — |
| testDuplicateOfUnfinishedMessageIsDropped, testMessageIsWrittenAgain…, testSameMessageInAnotherQueue…, testEqualTextsAreNotDuplicates | `QueueMessageRepository.php:22-34`, частичный уникальный индекс | оставить: потеря данных | — |
| testMessageTakenByParallelProcess…, testLateProcessDoesNotOverwriteNewerAttempt, testInterruptedAttemptIsRepeated… | `QueueMessageRepository.php:73-83,148-154` | оставить (гонки) | — |
| testRequeue, testRequeueSkips…, testRequeueReturnsOneOfEqualMessages, testOldFinishedMessagesArePruned, testDeletedMessageIsNotAddedToTheIndex | `QueueMessageRepository.php:105-135`, `QueueMessage.php:58`, `MessageAddToIndex::handle()` | оставить. Два одинаковых `failed` — отдельное состояние: ожидающую строку создаёт сам цикл | — |
| testErrorOfOneMessage (4 набора) | `PublishService.php:44,130` | оставить «ошибка задачи» и «закрыт канал»; «таймаут» и «закрыто соединение» — дубль `testBrokerIsUnavailable`; параметр `bool` и тернарник убрать | one-branch-one-case, merge-similar |
| testFailedJobDoesNotReachTheClient | `PublishService.php:41` | удалить: дубль `testErrorOfOneMessage` («ошибка задачи») и `testBrokerIsUnavailable` (клиент получает 201) | one-branch-one-case |
| testPausesAndFailureAfterTheFifthAttempt | `PublishService.php:80-89,108` | оставить (последовательность); вместо лога проверять `last_error` в строке | no-log-assert |
| testPauseIsCountedFromTheNearestMinute (4 набора) | `PublishService.php:88` | один набор `12:00:30`; округление вниз уже проверяет `testPauses…` | one-branch-one-case |
| testMessageIsClaimedOnce | `QueueMessageRepository.php:73-83` | удалить: дубль `testMessageTakenByParallelProcessIsNotClaimed` | one-branch-one-case |
| testInterruptedLastAttemptFails | `PublishService.php:58` | оставить, убрать подсчёт записей лога | no-log-assert |
| testFailureIsNotLoggedByTheProcessThatHasLostTheMessage | `QueueMessageRepository.php:152` (условие по `status`) | оставить без проверок лога, назвать `testFinishedMessageIsNotOverwrittenByTheLateProcess`. Номер попытки здесь одинаковый (5), отличается только статус; `testLateProcessDoesNotOverwriteNewerAttempt` проверяет разные номера | no-log-assert |
| testUnreadableBodyDoesNotStopTheNextMessage (4 набора) | `PublishService.php:70` | оставить только «класс переименован», провайдер убрать; остальные тела приложение записать не может | realistic |
| testMessageWithoutModelIsAttempted | `PublishService.php:41` | удалить: приложение не удаляет сообщения физически; ветка — `testErrorOfOneMessage` | realistic |
| testNothingToPublishDoesNotNeedTheBroker | пустой цикл `PublishService.php:31` | удалить | no-trivial |
| testSchedule, testScheduleDoesNotDependOnTheCache | `app/Console/Kernel.php:31-35` | не трогать до ответа пользователя, открытый вопрос 2 | no-trivial |

После этого не нужны `collectLoggedErrors()` и `outboxErrors()`. `expressionsOf()` живёт вместе с `testSchedule`.

### Feature/MessageIndexTest.php, E2eResetTest.php

`MessageIndex::add(int[] $ids)` читает сообщения из базы, а `MessageIndexTest` строит несохранённые модели с id 1–5. Подготовка переписывается:

- `setUp()`: два пользователя, два диалога, четыре сообщения через фабрики с литералами `text`, `created_at`, `deleted_at => null`; в индекс — их id;
- ожидания — id созданных сообщений, а не числа 1–4;
- `tearDown()`: удалить индекс `message_index_test`, затем сообщения, диалоги, пользователей.

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| testSearchIsLimitedToDialogAndSorted | `Svc/Elasticsearch/MessageIndex.php:89-93` | оставить первый запрос. Второй убрать: план app удаляет параметр `SORT_ASC`; третий — тот же фильтр по диалогу | one-act, realistic |
| testSearchPagination | `MessageIndex.php:94-95` | оставить запрос с offset 1 | one-act |
| testDeleteIgnoresMissingIds | `MessageIndex.php:70` | оставить, `delete([])` убрать | realistic |
| testRejectedDocumentThrows | `MessageIndex.php:121` | оставить: `add()` с id сохранённого сообщения | — |
| E2eResetTest | `Commands/E2e/Reset.php:36-42` | не трогать: защита от потери данных, файл меняет `s3-avatars` | — |

### Unit

| Кейс | Ветка app | Вердикт | Правило |
|---|---|---|---|
| User/VisibilityTest, 5 кейсов | `Visibility.php:57-79` | удалить файл, но только после того, как правки `Visibility` прошли на нём (порядок, шаги 2 и 3). Дубли в `Api/ProfileTest`: testOwnProfileIsNotHidden, testPublicProfile, testPrivateProfile, testInvisibleProfile, testDeletedProfile | one-branch-one-case |
| User/DateOfBirthTest, 4 кейса | `Helpers/User/DateOfBirth.php:16-25` | удалить файл, новых кейсов в него не добавлять. Всё проверяется через HTTP: дата — `ProfileTest::testEditSave`, `null` — `ProfileTest::testEditSaveEmptyDateOfBirth` и `RegisterTest::testRegister`. До исключения код не доходит из-за `checkdate` | realistic, one-branch-one-case |
| TimestampsTraitTest | `app/Traits/TimestampsFormat.php:16` | удалить файл. Дата объектом — `DialogTest::testDeleteAndRestoreAcceptNumericString`, строкой — `QueueMessagesTest::testOldFinishedMessagesArePruned`; `DateInterval` никто не передаёт | realistic, one-branch-one-case |
| Factories/UserFactoryTest | кода `app/` нет | удалить файл: константа фабрики | no-trivial |
| Events/MessageSentTest: testReceiverCopyIsBroadcast | `Events/MessageSent.php` | удалить: дубль `Api/MessageSentTest::testPayloadContract` | one-branch-one-case |
| Events/MessageSentTest: testSenderCopyIsRejected | `Events/MessageSent.php:35` | рег. e1293fc. Оставить: проверка не даёт отправить личное сообщение в чужой канал, другого теста на неё нет | — |
| Events/MessageSentTest: testDialogWithoutPartnerCopyIsRejected | `Events/MessageSent.php:32` | удалить: копию собеседника всегда создаёт `SendService`, `throw` нужен только типу | realistic |
| Utils/EmailTest: testObfuscateEmail | `app/Utils/Email.php:19-23` | DataProvider из 5: обычный, имя из 1 буквы, `mail.co.uk` (рег. cb1295d), без точки, кириллица; длинный и `3@lan.net` — дубли | merge-similar |
| Utils/EmailTest: testObfuscateEmailError | `Email.php:15` | один кейс `"git@rtuo"@gmail.com`: такой адрес правило `email` должно пропускать, проверить при правке | realistic, one-act |
| Utils/Logstash/LoggerTest, 2 кейса | `app/Utils/Logstash/Logger.php` | оставить: логгер здесь и есть проверяемый код | — |
| Services/BrokerQueueTest: testConfirmModeIsTurnedOnOncePerChannel, testServiceIsShared…, testRefusedMessage, testMessageReturnedFromMissingQueue, testDeadChannelIsReplaced, testWorkerStopsAfterTimeout | `BrokerQueue.php:28-75`, `AppServiceProvider.php:24` | оставить, файл перенести в `tests/Unit/Services/QueueMessage/` | unit-path |
| BrokerQueueTest: testConfirmationTimeoutIsNotSuccess | ветки нет, исключение просто проходит | удалить: мок возвращает то, что ему задал тест | no-trivial |
| BrokerQueueTest: testReplyOfTheBrokerIsNotAwaitedForever | `config/queue.php:86` | удалить: настройка | no-trivial |

### database/factories/

Фабрики правит план app (замена `Randomize`). Тестам это безразлично: значения, от которых зависит результат, тест задаёт литералом. Сейчас случайность доходит до проверки в `ProfileTest::testSettingsSave`, `RegisterTest::testRegisterFailTakenEmail`, `MessagesTest::testChunk`, `DialogsTest::testChunkOffset`; все они есть в таблицах выше.

## Обязательный набор по эндпоинтам

«+» есть, «нет» — добавить, «—» эндпоинт так ответить не может.

| Эндпоинт | Успех | 401 | Чужой | 404 | 422 | Удалённый профиль |
|---|---|---|---|---|---|---|
| GET csrf-cookie | + | — | — | — | — | — |
| POST auth/login | + | — | — | — | + | + (вход разрешён) |
| POST auth/register | + | — | — | — | + | — |
| POST auth/logout | + | + | — | — | — | — |
| GET me | + | + | — | — | — | + (разрешён) |
| POST profile/restore | + | + | — | — | — | + (разрешён) |
| GET profiles/{id} | + | + | + (Visibility) | + | — | + (без `code`) |
| POST profile/delete | + | + | — | — | — | + (без `code`) |
| POST profile/edit/save | + | **нет** | — | — | + | **нет** |
| POST profile/settings/save | + | **нет** | — | — | + | **нет** |
| POST profile/settings/change-password | + | **нет** | — | — | + | **нет** |
| GET dialogs/chunk | + | + | слабо | — | — | + |
| GET dialogs/{id} | + | **нет** | + | + | — | **нет** |
| POST dialogs/delete | + | **нет** | + | + (403) | + | **нет** |
| POST dialogs/restore | + | **нет** | + | + (403) | + | **нет** |
| GET messages/search | + | **нет** | **нет** | — (сейчас пустой 200) | + | **нет** |
| GET messages/chunk | + | **нет** | + | **нет** | + | **нет** |
| POST messages/delete | + | + | + | + | + | + |
| POST messages/send | + | **нет** | + | **нет** | **нет** | **нет** |

422 для `messages/send` косвенно видно в `CsrfTest`, но поля ошибок не проверяются.

### Что добавить

1. `tests/Feature/Api/AccessTest.php`, два теста с DataProvider:
   - `testGuest`: 16 маршрутов под `auth`, 401 и точное тело;
   - `testDeletedProfile`: 13 маршрутов под `deleted`, 403 и `code: account_deleted`.
   Middleware срабатывает раньше FormRequest, поэтому тело запроса пустое. Тесты заменяют разрозненные 401 и 403, ни один маршрут не теряется.
2. `messages/search` в чужом диалоге: у пользователя `dialogId` копии собеседника, сообщение есть в индексе. Регрессия 184a466. Сейчас ответ — 200 и `data === []`; ожидание зависит от открытого вопроса 1, кейс нужен при любом ответе.
3. `messages/send`: неизвестный диалог → 404; без `dialogId` и с текстом из пробелов → 422 с полями `dialogId` и `text`. В обоих случаях сообщений в базе нет.
4. `messages/chunk`: неизвестный диалог → 404.
5. Удалённый собеседник (`/images/deleted.png`): `dialogs/chunk` (`DialogRepository.php:35`), `messages/chunk` с сообщениями (`MessageRepository.php:79`), `messages/search` (`MessageRepository.php:51`). Без `withoutGlobalScope` здесь будет 500, без `Visibility` утечёт аватар.
6. `messages/delete`: после удаления новейшего сообщения `updated_at` диалога равен `created_at` последнего оставшегося (`DialogRepository.php:120`).
7. `messages/delete`: свои сообщения из двух своих диалогов → 400, ничего не удалено (перенос из `testDeleteFail`).
8. `messages/delete`: своё и чужое **активное** сообщение → 200. Своё удалено; чужое цело в базе (`deleted_at` пуст) и в индексе. Удалённое чужое для этого не годится: его отсеивает soft delete, а не фильтр по `owner_id`.
9. Блокировка диалога в `messages/delete` (гонка с отправкой, план app 1.4): в момент `update "messages"` строка своего диалога заблокирована, после ответа свободна. Приём тот же, что в `MessageSendLockTest`: `beforeExecuting()` и `isLocked()` через второе соединение. Кейс положить туда же, файл назвать `DialogLockTest.php`. На коде без блокировки тест падает.

## Тесты, зависящие от правок app/

**А. Чужой объект: 404 с тем же сообщением, что у отсутствующего**

| Тест | Что меняется |
|---|---|
| `Api/DialogTest::testForeignDialog` | 404 |
| `Api/DialogTest::testDeleteAndRestoreOfForeignDialog` | 4 проверки → 404, включая неизвестный id |
| `MessagesTest::testSendFail` | 404, убрать `AccessDeniedHttpException` |
| `MessagesTest::testDeleteFail` | чужое сообщение → 404; случай 400 — из двух своих диалогов |
| `Api/MessageDeleteTest::testForeignMessage`, `testForeignMessageInForeignDeletedDialog` | 404, сообщение `Found no dialogs for presented messages` |
| `Api/MessageDeleteTest::testOwnMessageInForeignDialog` | 404, сообщение `findOrFail()` |

- Проверять `message` через `assertJsonPath`: при `APP_DEBUG=true` в теле есть `trace`. Для диалога текст — `No query results for model [App\Models\Dialog] {id}`: у чужого и неизвестного он различается только id из запроса.
- Не меняются: 403 `account_deleted` и 403 в `/broadcasting/auth`.

**Б. Репозитории и сервисы принимают id**

| Тест | Что меняется |
|---|---|
| `Feature/ProfileTest`: кейсы `testEditSave*`, `testChangePassword`, `testSettingsSave` | `$this->user->refresh()` перед проверкой: запрос меняет другой экземпляр |
| `Api/ProfileTest::testDeleteAndRestore` | `actingAs($this->user->refresh())` после удаления и после восстановления |
| `QueueMessagesTest::testLateProcessDoesNotOverwriteNewerAttempt` | `markSuccess()`, `markAttempted()`, `markFailed()` получают `$late->id, $late->attempts` |
| `MessageIndexTest` | настоящие строки в базе, см. таблицу файла |
| `MessagesTest` (`setUp()`), `MessageDeleteTest::addToIndex()`, `QueueMessagesTest::testDeleteWritesAndPublishesOneMessage` | `MessageIndex::add()` получает id |
| `MessageDeleteTest::testForeignDeletedMessageStaysInTheIndex` | сначала индекс, потом удаление |

`ChangePasswordTest::testSessionThatChangedThePasswordStaysLoggedIn` должен пройти без правок: он проверяет, что после смены пароля в guard лежит обновлённый пользователь. Без правок проходят и `MessageSendLockTest`, `testRequeue*`, `VisibilityTest`. Конструктор `MessageAddToIndex` не меняется.

## Конфликты с `s3-avatars`

Обе ветки меняют `Api/DialogTest.php`, `Api/ProfileTest.php`, `ProfileTest.php`. Файлы `E2eResetTest.php` и `TestCase.php` здесь не трогаем.

| Файл | Что вставляет s3-avatars | Как не пересечься |
|---|---|---|
| `Feature/ProfileTest.php` | импорты, константу, 4 теста после `testEditSaveAvatar`, хелперы в конец | не трогать оба кейса аватара и `testSettingsSaveValidationError`; файл не переносить. Вероятен мелкий конфликт в импортах: здесь уйдёт `Hash`, там добавлен `DB` |
| `Api/ProfileTest.php` | `avatar` в `setUp()` | `setUp()` не менять; ожидания `/storage/images/avatars/other.jpg` остаются верными |
| `Api/DialogTest.php` | импорт, тест после `testDialogWithoutPartnerCopy` | правки только ниже, начиная с `testChannelNameIsSortedAsNumbers` |

## Порядок правок

`MessagesTest`, `MessageDeleteTest` и `QueueMessagesTest` нужны нескольким группам плана app, их правит один исполнитель.

1. **Вместе с `app/`, на старых тестах.** Внести только изменения из таблиц А и Б, `MessageIndexTest` переписать целиком. Добавить кейсы 8 и 9 (`MessageDeleteTest`, `DialogLockTest`): они защищают новый код.
2. **Прогон.** Все тесты зелёные, в том числе `VisibilityTest` и ещё не переписанный `Api/ProfileTest`: на них проверяется правка приватности.
3. **Удалить** `tests/Unit/User/VisibilityTest.php`, `tests/Unit/TimestampsTraitTest.php`, `tests/Unit/Factories/UserFactoryTest.php`; в `tests/Unit/Events/MessageSentTest.php` оставить один кейс.
4. **AccessTest.** Создать `tests/Feature/Api/AccessTest.php`, затем убрать перенесённые 401 и 403 из `ErrorsTest`, `AuthTest`, `Api/ProfileTest`, `MessageDeleteTest`.
5. **Профиль и вход:** `RegisterTest` и `AuthTest` → `ProfileValidationTest` → `ChangePasswordTest` → `Feature/ProfileTest` → `Api/ProfileTest`. Сначала кейс на новом месте, потом удаление старого. В конце удалить `tests/Unit/User/DateOfBirthTest.php`.
6. **Диалоги и сообщения:**
   - `Feature/DialogsTest.php` → `Feature/Api/DialogsChunkTest.php`;
   - `Feature/MessagesTest.php` → `Feature/Api/MessagesTest.php`, с новыми кейсами 2–5;
   - `MessageDeleteTest` с кейсами 6–7, `Api/DialogTest`, `DialogLockTest`, `BroadcastingAuthTest`, `ErrorsTest`, `CsrfTest`.
7. **Очередь и утилиты:** `QueueMessagesTest`, `MessageIndexTest`, `BrokerQueueTest` (с переносом), `EmailTest`, новый `tests/Unit/Models/DialogTest.php`.
8. **После ответа пользователя:** ожидание в кейсе поиска по чужому диалогу и судьба двух тестов расписания.
9. **После слияния с `s3-avatars`:** удалить `testEditSaveAvatar` и `testEditSaveAvatarValidationError`, перенести `Feature/ProfileTest.php` в `Feature/Api/`.

## Критерии приёмки

- В таблице эндпоинтов не осталось «нет» и «слабо».
- Каждый регрессионный кейс с пометкой «рег.» есть в коде, в том числе внутри DataProvider.
- В телах тестов нет `if`, который выбирает между наборами данных. `if` в обработчике SQL в тестах гонок допустим.
- Нет `sleep()` и проверок записи в лог, кроме `LoggerTest`.
- Чужой и неизвестный объект дают одинаковый код и сообщение.
- `messages/delete` со своим и чужим активным сообщением: 200, чужое цело в базе и в индексе.
- Тест блокировки в `messages/delete` падает, если убрать `lockForUpdate()`.
- `tests/TestCase.php` и `tests/Feature/E2eResetTest.php` не изменены.
- `make check` зелёный. Он видит только основное рабочее дерево, поэтому ветку для проверки нужно открыть там.

## Открытые вопросы

Оба ждут ответа пользователя.

1. `messages/search` в чужом и неизвестном диалоге отвечает пустым 200 одинаково, утечки нет. Оставить так или перейти на 404, как `messages/chunk`? Рекомендую оставить и записать это в `except` правила `data.foreign-is-404`.
2. `testSchedule` и `testScheduleDoesNotDependOnTheCache` проверяют настройки, и `no-trivial` требует их удалить. Но без них никто не заметит, что повторы очереди прекратились. Рекомендую оставить оба и добавить в правило исключение для расписания.
