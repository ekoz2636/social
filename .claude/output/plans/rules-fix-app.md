# rules-fix: аудит app/, routes/, config/, database/ по .claude/rules

Проверены все файлы зоны (`git ls-files app routes config database`, 114 файлов), правила `code.yaml`, `data.yaml`, `async.yaml`.
Проверка — чтением кода и `vendor`; ничего не запускалось. Места, которые нужно подтвердить прогоном, помечены «проверить».

Решения пользователя: сервисы и репозитории принимают id; чужой объект — 404 с тем же сообщением, что отсутствующий; удалённый профиль остаётся 403 `account_deleted`.

## Находки

Уровень: B — `block`, W — `warn`. Файлы `tests/` принадлежат плану `rules-fix-tests.md`; здесь только то, что сломается, и поведение, которое должно быть покрыто. `database/factories/` принадлежит этому плану.

### Группа 1. Доступ к диалогам и сообщениям

**1.1 [B] `data.foreign-is-404` — `app/Http/Controllers/Api/DialogsController.php:43-46`** (`show`)
- Чужой диалог — 403, отсутствующий — 404: ответ выдаёт существование диалога.
- Правка: `Dialog::query()->with(['partner' => …как сейчас…])->where('owner_id', $this->currentUser()->id)->findOrFail($id)`; убрать `if` и отдельный `load()`.
- Сообщение одинаковое: `No query results for model [App\Models\Dialog] <id>`.

**1.2 [B] `data.foreign-is-404`, `data.owner-in-every-write` — `DialogsController.php:55-62, 69-76`; `app/Repositories/Dialog/DialogRepository.php:66-77`** (`delete`, `restore`)
- Чужой, отсутствующий и (для `delete`) уже удалённый свой диалог дают 403. Репозиторий меняет строку только по id, владелец проверен отдельным запросом.
- Правка: `delete(int $id, int $ownerId): void`, `restore(int $id, int $ownerId): Dialog`; внутри `->where('owner_id', $ownerId)->findOrFail($id)` (у `restore` — `Dialog::withTrashed()`). В контроллере остаётся один вызов, импорт `AccessDeniedHttpException` уходит.
- Обоим методам контроллера добавить `@throws ModelNotFoundException for OpenAPI: …` по образцу `MessagesController::send`: через интерфейс репозитория Scramble исключение не видит, и 404 не попадёт в схему.
- Изменение поведения: повторное удаление своего удалённого диалога — 404 вместо 403.

**1.3 [B] `data.foreign-is-404`, `data.owner-in-every-write` — `app/Services/Message/DeleteService.php:37-58`**
- Чужое сообщение — 403, отсутствующее — 404.
- Правка: `Message::query()->where('owner_id', $user->id)->whereIn('id', $ids)->get(['id', 'dialog_id'])`; проверку `contains(owner_id !== …)` удалить. Чужой id становится неотличим от неизвестного: пустой результат — прежний `NotFoundHttpException('Found no dialogs for presented messages')`.
- **Смешанный список «своё + чужое»**: сейчас 403 (или 400, если диалоги разные), станет 200, удалится только своё. Иначе нельзя: «своё + неизвестное» уже даёт 200, и другой ответ раскрыл бы чужой id. 400 остаётся только для своих сообщений из разных своих диалогов.

**1.4 [B] `data.atomic-write` — `DeleteService.php:54` и `:64`, `DialogRepository.php:116-126`** (`updateUpdatedAt`)
- Удаление не блокирует диалог, а `updateUpdatedAt()` читает последнее сообщение и потом пишет. Удаление прочитало последнее сообщение → параллельная отправка закоммитила новое и `updated_at` → удаление записало старое время: диалог уезжает вниз списка. Два параллельных удаления портят время так же.
- Правка вместе с 1.3, одним запросом вместо `findOrFail` + `if`:
  ```php
  // locked, so that a message sent at the same moment does not lose its updated_at
  Dialog::query()->where('owner_id', $user->id)->lockForUpdate()->findOrFail($dialogId, ['id']);
  ```
  Чужой диалог у своего сообщения (`MessageDeleteTest::testOwnMessageInForeignDialog`) тоже даёт 404.
- `DialogRepository::lockForUpdate()` не подходит: он берёт и удалённые диалоги и не проверяет владельца.
- Взаимоблокировки нет: удаление берёт одну строку `dialogs` до строк `messages`, отправка — обе строки `dialogs` по порядку id и тоже до `messages`. Транзакцию открывает `MessagesController::delete`.

**1.5 [B] `data.foreign-is-404` — `app/Services/Message/SendService.php:30-34`**
- Правка: `Dialog::query()->where('owner_id', $userId)->findOrFail($dialogId, [те же колонки])`, `if` и импорт удалить. `@throws` в контроллере уже есть.

**1.6 [W] контракт — `app/Http/Controllers/Api/MessagesController.php:83`** (`delete`)
- 404 и 400 бросает сервис внутри транзакции, Scramble их не видит, в схеме только 200, 401 и 422. Скилл architecture (раздел Transactions) в таком случае требует `@throws`.
- Правка: докблок с `@throws NotFoundHttpException` и `@throws BadRequestHttpException`, пояснение «for OpenAPI» как у `send`. Проверить, что `make openapi` добавил 404 и 400.

**1.7 [W] `code.comment-short-and-local` — `SendService.php:49-54, 65-66`**
- Докблок → `Locks both copies in id order: parallel sends would deadlock or create two partner dialogs.` (`@return` оставить).
- 65-66 → `// created by a parallel request while this one waited; its id is greater, so the lock order is kept`

Риск группы: средний, меняется контракт. Вызывающие: только `DialogsController`, `MessagesController`.
Сломается: `Api/DialogTest` (`testForeignDialog`, `testDeleteAndRestoreOfForeignDialog`), `Api/MessageDeleteTest` (`testForeignMessage`, `testForeignMessageInForeignDeletedDialog`, `testOwnMessageInForeignDialog`), `MessagesTest` (`testSendFail`, `testDeleteFail`: 400 там собран из своего и чужого сообщения). `MessageSendLockTest` проходит без правок.

Должно быть покрыто:
- в `messages/delete` строка своего диалога заблокирована в момент `update "messages"` и свободна после запроса (приём — `MessageSendLockTest`);
- «своё + чужое **активное**» → 200, своё удалено, чужое цело в базе и в индексе. Удалённое чужое сообщение для этого не годится: его отсеивает soft delete, а не фильтр `owner_id`;
- свои сообщения из двух своих диалогов → 400.

### Группа 2. Пользователь

**2.1 [B] `code.pass-id-not-model` — `app/Repositories/User/UserRepository.php:16, 33, 41, 69, 74` и интерфейс `:14, 16, 18, 24, 26`**
- Правка: первый параметр `int $userId`, строка грузится внутри: `User::query()->findOrFail($userId)`, у `restore` — `User::withTrashed()`. `delete()` возвращает `User`: ответу нужен `deletedAt`. Колонки не сужать: `Resources\User` читает почти все.
- `ProfileController.php:30-65`: передавать `$this->currentUser()->id`, в ресурс отдавать возвращённую модель.
- **Ловушка `changePassword`**: `AuthenticateSession` после ответа пишет в сессию хеш пароля из `Auth::user()`. Репозиторий теперь меняет другой экземпляр, в сессии останется старый хеш, и следующий запрос разлогинит того, кто сменил пароль. В контроллере после транзакции нужен `Auth::setUser($user)` с комментарием `// AuthenticateSession takes the password hash for the session from this instance`. Защищает `ChangePasswordTest::testSessionThatChangedThePasswordStaysLoggedIn`.
- `deleteAvatar(User)` (`:63`) **не трогать**: в `s3-avatars` он уже приватный и принимает строку.
- Цена: один `SELECT` по первичному ключу на запись профиля.
- Сломается: тесты, которые ждут, что запрос изменит саму модель из `actingAs()` — `Feature/ProfileTest` (`testEditSave*`, `testChangePassword`, `testSettingsSave`) и `Api/ProfileTest::testDeleteAndRestore`. Им нужен `$this->user->refresh()`, во втором — вместе с новым `actingAs()`. В работе приложения этого эффекта нет: каждый запрос читает пользователя заново.

**2.2 [B] `code.pass-id-not-model` — `app/Services/User/RegisterService.php:13`**
- Сервис принимает `RegisterRequest`, а не скаляры или DTO.
- Правка: новый `app/Dto/User/RegisterDto.php` с `createFromRequest()` по образцу `SettingsSaveDto`: email, password, firstName, lastName, dateOfBirth (`?string`). `RegisterRequest` получает геттеры `getEmail()`, `getPassword()`, `getFirstName()`, `getLastName()`. `AuthController.php:34` → `$registerService->register(RegisterDto::createFromRequest($request))`.

**2.3 [B] `code.reuse-first` — `RegisterService.php:29-39` и `app/Dto/User/SaveDto.php:73-84`**
- Одна логика дважды: «три поля → дата или `null`».
- Правка: `DateOfBirth::getDateFormatted(?int $day, ?int $month, ?int $year): ?string` сам возвращает `null`, если поля нет; `SaveDto` и `RegisterDto` вызывают его, `RegisterService::getDateOfBirth()` удалить. Два публичных метода с датами (`getDate`, `getDateFormatted`) остаются.
- Должно быть покрыто через HTTP, для регистрации и для профиля: полная дата сохраняется, без даты в базе `null`.

**2.4 [B] `code.no-single-use-abstraction`**
- `app/Helpers/User/DateOfBirth.php:11-14` — `getFormat()` вызван один раз → `'Y-m-d'` на месте.
- `app/Models/User.php:91-96` — `fillDefaultAttributes()` вызван один раз → три значения в массив `new User([...])` в `RegisterService`, все поля в `$fillable`. Из модели уходят импорты `Avatar` и `Visibility`.

**2.5 [W] `code.comment-short-and-local` — `app/Http/Requests/User/RegisterRequest.php:9-17`**
- `@property $day_of_birth …` неверны: поля называются `dayOfBirth`. После 2.2 весь блок не нужен.

Риск группы: средний из-за 2.1. Контракт API не меняется.

### Группа 3. Таблица queue_messages

**3.1 [B] `code.pass-id-not-model` — `app/Repositories/QueueMessage/QueueMessageRepository.php:86, 91, 100, 148`; интерфейс `:37, 39, 44`**
- Одного id мало: `finishAttempt()` по `status` и `attempts` не даёт опоздавшему процессу затереть новую попытку.
- Правка: `markSuccess(int $id, int $attempts)`, `markAttempted(int $id, int $attempts, string $error, Carbon $availableAt)`, `markFailed(int $id, int $attempts, string $error): bool`; в `finishAttempt()` — `where('id')`, `whereIn('status', QueueMessage::UNFINISHED)`, `where('attempts')`. `claim()` каждый раз увеличивает `attempts`, поэтому пара однозначно задаёт попытку.
- Отличие от точного `status`: после ручного `requeue` счётчик начинается с 0, и процесс, провисевший с первой попытки до `failed`, теоретически совпал бы по номеру. Между ними не меньше 38 минут, а ожидание брокера ограничено 3 секундами: принимаем.
- Вызывающий: `PublishService.php:51, 89, 95` — `$queueMessage->id, $queueMessage->attempts`.
- Сломается: `QueueMessagesTest::testLateProcessDoesNotOverwriteNewerAttempt` (сигнатура).
- Должны быть покрыты оба условия `finishAttempt()`: номер попытки (`testLateProcess…`) и `status` — уже завершённое сообщение с тем же номером попытки не перезаписывается, `last_error` прежний (сейчас это видно только в `testFailureIsNotLoggedByTheProcessThatHasLostTheMessage`).

**3.2 [B] `data.atomic-write` — `QueueMessageRepository.php:113-132`** (`requeueFailed`)
- `exists()`, затем `UPDATE`: если между ними появится такое же сообщение, уникальный индекс оборвёт команду.
- Правка: условие внутрь `UPDATE` через `whereNotExists()` по `queue_messages as waiting` (`whereColumn` по `queue` и `body_hash`, `waiting.status` из `UNFINISHED`), `select(['id'])` в выборке. Цикл оставить: два одинаковых `failed` в одном `UPDATE` столкнулись бы.
- Окно не исчезает полностью (незакоммиченную вставку подзапрос не видит), но данные защищает индекс, а повторный запуск безопасен. Запросов вдвое меньше.
- `QueueMessagesTest::testRequeue*` проходят без правок.

**3.3 [W] `code.comment-short-and-local`**
- `QueueMessageRepository.php:71-72` → `// a conditional UPDATE, not a row lock: a parallel process rechecks the condition and finds nothing`
- `PublishService.php:37-38` → `// the data is already committed: a broker failure must not reach the client or stop the other messages`
- `PublishService.php:86-87` → `// rounded: the command starts a little late and would miss a pause counted from the exact time`

Риск: средний, это доставка сообщений; покрытие в `QueueMessagesTest` плотное.

### Группа 4. Индекс и задачи

**4.1 [B] `code.pass-id-not-model` — `app/Services/Elasticsearch/MessageIndex.php:42`**
- Правка: `add(array $ids): void` (`@param int[] $ids`), внутри `Message::query()->select(['id', 'dialog_id', 'text', 'created_at'])->whereIn('id', $ids)->get()`. Удалённые отсекает глобальный scope. Константа `COLUMNS` исчезает.
- `CreateIndex.php:33-35`: `->select('id')->chunkById(1000, static fn(Collection $messages) => $messageIndex->add($messages->modelKeys()))`; плюс один запрос на 1000 строк. Комментарий строки 32 перенести в `add()`.
- `app/Jobs/MessageAddToIndex.php:36-40`: `$messageIndex->add([$this->message->id])`, проверку `trashed()` убрать — её делает запрос.
- **Свойство `$message` задачи не менять**: переименование ломает ожидающие строки `queue_messages`, а `failed` — до 30 дней (решение 2026-12-28-queue-messages-outbox). Правило говорит о сервисах и репозиториях, не о задачах.
- Сломается: `MessageIndexTest` (его сообщений нет в базе), `MessagesTest`, `QueueMessagesTest:111`, `MessageDeleteTest::addToIndex` (передают модели), `MessageDeleteTest::testForeignDeletedMessageStaysInTheIndex` (индексирует уже удалённое сообщение, а `add()` такие пропускает).
- Должно быть покрыто: удалённое сообщение не попадает в индекс (`QueueMessagesTest::testDeletedMessageIsNotAddedToTheIndex`).

**4.2 [B] `code.no-single-use-abstraction` — `app/Repositories/Message/MessageRepository.php:33`, интерфейс `:16`, `MessageIndex.php:81, 93`**
- Направление сортировки не передаёт никто, кроме `MessageIndexTest:46`; строки из PostgreSQL всё равно всегда идут `desc`, а имя параметра в интерфейсе (`$sort`) и реализации (`$sortCode`) разное.
- Правка: убрать параметр в трёх местах, в запросе — `'sort' => ['created_at' => 'desc']`. Сломается случай `SORT_ASC` в `MessageIndexTest`.

**4.3 [W] `log.static-message`, `log.has-id` — `app/Jobs/MessageAddToIndex.php:50`, `app/Jobs/MessagesDeleteFromIndex.php:43`**
- Текст записи — это `$exception->getMessage()`: записи не группируются, сообщение не найти.
- Правка: `Log::error('Message has not been added to the index', ['id' => $this->message->id, 'error' => $exception->getMessage()])` и `Log::error('Messages have not been deleted from the index', ['ids' => $this->ids, 'error' => …])`.
- `log.no-duplicate` не нарушен: worker пишет исключение каждой попытки, но без id; эта запись — «попытки кончились».

**4.4 [W] `code.scenario-exists` — `MessageAddToIndex.php:17, 43-46`**
- `ShouldBeUnique` и `uniqueId()` не работают: блокировку берёт только `PendingDispatch`, то есть `dispatch()`, а он в проекте запрещён. Дубли отсекает `body_hash`. При этом worker после каждой задачи ходит в кеш освобождать блокировку, которую никто не брал.
- Правка: убрать интерфейс, импорт и метод. Свойства класса не меняются, ожидающие сообщения читаются.

Риск: средний. После правки — `docker-compose restart queue reverb` и пробное `elasticsearch:createIndex` только на тестовом индексе (`make test`).

### Группа 5. Мелкие абстракции

**5.1 [B] `code.no-single-use-abstraction` — `app/Http/Resources/AbstractResource.php:11-13, 22-30`**: `errorResponse()` не вызывается, `successResponse()` и константы нужны один раз. В конструкторе: `parent::__construct($resource); $this->additional(['status' => 'success']);`.

**5.2 [W] `code.no-useless-validation`, `code.no-single-use-abstraction` — `app/Helpers/User/Visibility.php:23-33`**: подписи `Invisible/Private/Public` никто не читает, `SettingsSaveRequest.php:40` берёт только ключи. Удалить `getVisibilityOptions()`, в запросе — `Rule::in([Visibility::VISIBILITY_INVISIBLE, Visibility::VISIBILITY_PRIVATE, Visibility::VISIBILITY_VISIBLE])`; `/** @var 0|1|2 */` оставить.

**5.3 [W] `code.scenario-exists` — `Visibility.php:38-55, 70`**: набор для `VISIBILITY_INVISIBLE` не применяется никогда — цикл идёт по режимам 2 и 1. Удалить его, `getVisibilityRules()` сделать `private`, тип `array<int, array<string, string|null>>`, приведение `(string) $field` не нужно. Это приватность, поэтому порядок такой: сначала правка кода и прогон на существующих `VisibilityTest` и `Api/ProfileTest` без изменений, и только потом план тестов удаляет `VisibilityTest`. Пять веток (`свой`, три режима, удалённый) остаются покрыты в `Api/ProfileTest`.

**5.4 [W] `code.no-useless-validation` — `app/Http/Resources/Message.php:24`**: `(bool) $message->type` приводит `bool` к `bool`. Убрать; проверить, что `docs/openapi.json` не изменился, иначе оставить.

**5.5 [B] `code.reuse-first` — `app/Utils/Randomize.php`**: аналог уже есть — `$faker->boolean(int $chance)` (`vendor/fakerphp/faker/src/Faker/Provider/Miscellaneous.php:240`), параметр `$length` не передаёт никто. Заменить 0.1 → `boolean(10)`, 0.2 → `boolean(20)`, 0.5 → `boolean(50)` в `UserFactory`, `MessageFactory`, `DialogFactory`, `DialogsTableSeeder`, `MessagesTableSeeder`; класс удалить. Фабрики и класс — одним коммитом, иначе падают все тесты.

**5.6 [W] `code.comment-short-and-local`, `code.rename-not-explain`**
- `SettingsSaveRequest.php:22-24`: «An empty email means "do not change it"» стоит над `prepareForValidation()`, который приводит регистр. Перенести к `getEmail()`, а здесь написать `Emails are stored in lower case, so a taken email must be searched in lower case too.`
- `DialogsTableSeeder.php:28, 38, 41, 47, 61` и `MessagesTableSeeder.php:17, 31, 38, 46` пересказывают код — удалить.

### Группа 6. Только комментарии (`code.comment-short-and-local`)

- **6.1** Докблок `Determine if the user is authorized to make this request.` повторяет имя метода. Удалить в восьми запросах: `User/{EditSaveRequest, LoginRequest, ChangePasswordRequest}`, `Dialog/DialogIdRequest`, `Message/{SearchRequest, SendRequest, DeleteRequest, ChunkRequest}`. Ещё в двух (`RegisterRequest`, `SettingsSaveRequest`) — вместе с группами 2 и 5.
- **6.2** `app/Providers/RouteServiceProvider.php:62-68`: «These routes are typically stateless» — неправда, в группе `api` сессия. Оставить только `@return void`.
- **6.3** `app/Providers/AppServiceProvider.php:22-23` → `// after a timeout the replies get mixed up, so the worker must exit; docker starts it again`
- **6.4** `app/Services/QueueMessage/EnqueueService.php:39-40` → `// registered every time: ids left by a rollback do not mean there is a callback; the first one publishes everything`
- **6.5** `app/Services/QueueMessage/BrokerQueue.php:17-20` → `Turned on once per channel: a second time the client counts messages from one again, the broker does not.`
- **6.6** `config/queue.php:84-85` → `// seconds; without it a hung broker blocks the process; must not exceed the read timeout (3 by default)`

Риск нулевой.

## Контракт и фронтенд

`docs/openapi.json` (через `make openapi`, руками не править):

| Эндпоинт | Было в схеме | Станет |
|---|---|---|
| GET `/dialogs/{id}` | 403, 404 | 404 |
| POST `/dialogs/delete`, `/dialogs/restore` | 403 | 404 |
| POST `/messages/send` | 404 | без изменений (403 в схеме не было) |
| POST `/messages/delete` | ни 400, ни 403, ни 404 | 400, 404 |

Проверить, что у `GET /dialogs/{id}` остался 404: у `GET /profiles/{id}` с похожей цепочкой его в схеме нет. Если пропал — `@throws ModelNotFoundException`.

`../social-frontend` (отдельная задача там, здесь не менять):
- **Сломается `e2e/auth.spec.ts:76`**: для чужого диалога ждёт заголовок `Access denied`, будет `Page not found`.
- Нужен `make api-sync` (`openapi/api.json`, `src/api/schema.d.ts:666, 708, 749`).
- `src/pages/ErrorPage.tsx:14` и `ForbiddenPage` обрабатывают 403 и 404, код не ломается; ветка 403 для диалогов станет ненужной. `DialogPage.test.tsx:90` использует подмену API и пройдёт.
- `account_deleted` распознаётся по `code`, не меняется.
- При ошибке удаления или отправки тост покажет `No query results for model [App\Models\Dialog] 5` вместо `You are not allowed…`. Из интерфейса к чужому диалогу не прийти.

## Пересечение с s3-avatars

Общие файлы зоны: `UserRepository.php`, `UserRepositoryInterface.php`, `UserFactory.php`.

| Файл | Ожидание |
|---|---|
| `UserRepository.php` | **Конфликт** у `delete()`: s3 удаляет `uploadAvatar`/`deleteAvatar` прямо перед ним. Взять удаление из s3 и сигнатуры отсюда. `save()`: правки в разных строках |
| `UserRepositoryInterface.php` | **Конфликт** у `delete(User)`, та же причина и решение |
| `UserFactory.php` | Возможен в блоке `use`: здесь уходит `Randomize`, там добавлен `Storage`. После слияния `grep -rn Randomize app database` должен быть пуст |
| `Resources/{User,Owner,Partner}.php`, `Helpers/User/Avatar.php`, `E2e/Reset.php`, `config/filesystems.php` | Здесь не меняются намеренно |
| Тесты `Api/DialogTest`, `Api/ProfileTest`, `Feature/ProfileTest` | Меняют обе ветки, в основном в разных местах |
| `CLAUDE.md`, скиллы `architecture`, `storage`, `testing` | Возможны конфликты в соседних строках |

Новые тесты s3 читают пользователя через `refresh()`, поэтому переход на id их не ломает.

## Отложено до слияния s3-avatars

- `UserRepository::deleteAvatar(User)`, публичные `uploadAvatar`/`deleteAvatar`, `Avatar::getAvatarPublicPath()` — уже исправлены в той ветке.
- `app/Utils/Faker/Provider/PicsumImage.php` — `code.scenario-exists`: параметры `category`, `word`, `gray`, запасная ветка `copy()`. s3 меняет способ вызова, упрощать после слияния.
- `Resources/Owner.php:23` — переменная `$partner` вместо `$owner`; файл меняет s3.

## Отброшено

- `AddMessageDialogDto::createFromPartnerDto()`: фабрика DTO — принятый слой, а инлайн вынес бы в сервис перестановку четырёх `int`. Исключение нужно типу `?int`.
- `DialogChannel::join()`, где `$user` перезаписан `Auth::user()`: `CLAUDE.md` разрешает оба способа и просит их не переписывать.
- `MessagesController::search`, 200 с пустым списком для чужого диалога: отсутствующий диалог отвечает так же, утечки нет. Решение за пользователем, см. вопрос 1.
- `/broadcasting/auth`, 403: так отвечает Laravel, для чужого и отсутствующего диалога одинаково.
- `Auth::user()` в `DeleteService` и `MessageRepository`: модель не передаётся, `CLAUDE.md` разрешает оба способа.
- Модель в приватных методах `PublishService` и `SendService::lockDialogs()`: строка уже загружена, id дал бы лишний запрос.
- Модели в событии `MessageSent`, `Visibility`, `createFromModel()`: это не сервисы и не репозитории.
- `UNIQUE(email)` при параллельной регистрации (500 вместо 422): данные защищены индексом, а `try/catch` в `app/` запрещён.
- Проверка `dialog_id` в `Events/MessageSent.php:35`: недостижима сейчас, но три строки не дают отправить личное сообщение в чужой канал. Остаётся вместе с тестом `testSenderCopyIsRejected`.
- `LogicException` в `SendService::lockDialogs()`, `MessageIndex::toArray()`, `Dialog::getChannelName() ??`: нужны типам PHPStan.
- `User::isCurrent()` через `Auth::id()`: у несохранённой модели и гостя `null === null`, скрытие полей отключилось бы (`VisibilityTest`).
- `prepareForValidation()` с нижним регистром email: без него правило `unique` не найдёт занятый адрес.
- `Email::obfuscateEmail()` → `null`: адрес `"a@b"@c.com` проходит валидацию.
- `Rules/MatchCurrentPassword`, `NotMatchCurrentPassword`: `Rules` — слой из скилла architecture; встроенный `current_password` потребовал бы своего текста и `bail` для нестроковых значений.
- Повтор выборки партнёра в `DialogRepository` и `MessageRepository`: `code.no-forced-dedup`.
- `Avatar::getHiddenAvatar()`, `MIME_TYPES`: именованный набор рядом с соседями, инлайн ухудшит чтение.
- Неиспользуемые связи моделей, `Notifiable`, трейты `Controller`, пустые `report()`/`render()`, алиасы middleware, лишние драйверы и `config/services.php`: каркас Laravel, правила о нём не говорят.
- Лишний `with('owner')` в `chunk()` и `latestMessage.owner/partner`, лишнее чтение в `updateUpdatedAt()`: оптимизация, не правило; можно отдельной задачей.
- Миграции: нарушений нет, новая не нужна.
- `code.interface-needs-two`, `data.join-conditions`, `data.no-not-in-subquery`, `async.*`: нарушений нет.

## План правок

Группы не пересекаются по файлам `app/`, `routes/`, `config/`, `database/`, их можно делать параллельно. Комментарии файла правятся вместе с его группой.

| № | Группа | Файлы |
|---|---|---|
| 1 | Доступ, 404, блокировка | `Controllers/Api/{DialogsController,MessagesController}`, `Repositories/Dialog/*`, `Services/Message/{DeleteService,SendService}` |
| 2 | Пользователь | `Repositories/User/*`, `Controllers/Api/{ProfileController,AuthController}`, `Services/User/RegisterService`, `Dto/User/{SaveDto,RegisterDto}`, `Requests/User/RegisterRequest`, `Helpers/User/DateOfBirth`, `Models/User` |
| 3 | queue_messages | `Repositories/QueueMessage/*`, `Services/QueueMessage/PublishService` |
| 4 | Индекс и задачи | `Services/Elasticsearch/MessageIndex`, `Repositories/Message/*`, `Jobs/*`, `Commands/Elasticsearch/CreateIndex` |
| 5 | Мелкие абстракции | `Resources/{AbstractResource,Message}`, `Helpers/User/Visibility`, `Requests/User/SettingsSaveRequest`, `Utils/Randomize`, `database/factories/*`, `database/seeders/{Dialogs,Messages}TableSeeder` |
| 6 | Комментарии | 8 запросов из 6.1, `Providers/{Route,App}ServiceProvider`, `Services/QueueMessage/{EnqueueService,BrokerQueue}`, `config/queue.php` |
| 7 | После кода | `make openapi`, документы ниже, `make check` |

Правки групп 1–4 в `tests/` идут вместе с кодом группы. Код группы 5 проверяется до удаления `VisibilityTest`.
Контейнеры видят только основное дерево: `make` запускать там, переключив ветку, а не из `.worktrees`.

Документы группы 7:

| Файл | Что поправить |
|---|---|
| `CLAUDE.md:52` | чужой объект всегда 404, без оговорки об эндпоинтах с 403 |
| `.claude/rules/php/code.yaml:29` | убрать `except` у `code.pass-id-not-model` |
| `.claude/rules/php/data.yaml:7` | в `except` у `data.foreign-is-404` оставить только удалённый профиль |
| `skills/architecture/SKILL.md` | `:44` `Randomize`; `:73` проверка владельца — условие запроса; `:74` `fillDefaultAttributes`; раздел Dependency rules, пункты 3 и 8; `:184`, `:187`, `:190` — исправленные долги; список DTO — `RegisterDto` |
| `skills/storage/SKILL.md` | `:59` блокировки в отправке и удалении; `:102`, `:112`, `:127` `ShouldBeUnique`; `:177` `COLUMNS` |
| `skills/code-style/SKILL.md:90` | `AccessDeniedHttpException` не используется, чужой объект — 404 |
| `skills/testing/SKILL.md:114` | чужой объект — 404 везде (пример кода правит план тестов) |
| `agents/analyst.md:71`, `php-architect.md:72`, `php-developer.md:52, 63`, `php-reviewer.md:66`, `php-test-developer.md:67`, `qa-engineer.md:79` | коды для чужого объекта |
| `agents/qa-engineer.md:82` | `dialogs/delete` и `dialogs/restore` без `id` дают 422 |
| `agents/storage-architect.md:46, 88` | `ShouldBeUnique`, `COLUMNS` |
| `pipelines/api-docs.md:44` | ошибки сервисов: 400 и 404, без 403 |
| `docs/react-migration.md:192, 195, 196, 210, 224` | таблицы ответов |

Пути без префикса — внутри `.claude/`. `.claude/memory/analysis/*` не обновляется: это снимки кода на дату, они расходятся с кодом и сейчас, а три из них меняет `s3-avatars`. `docs/react-migration-analysis.md` описывает состояние до миграции и тоже не меняется.

## Критерии приёмки

1. Чужой и отсутствующий диалог дают 404 с сообщением одного вида: `show`, `delete`, `restore`, `send`; чужое и отсутствующее сообщение в `messages/delete` — одинаковый 404.
2. `[своё, чужое]` в `messages/delete` — 200, чужое не изменилось ни в базе, ни в индексе.
3. В `messages/delete` диалог заблокирован до изменения сообщений.
4. Удалённый профиль по-прежнему 403 `account_deleted`.
5. `grep -rnE 'function .*(User|QueueMessage|iterable|[A-Za-z]*Request) \$' app/Services app/Repositories` находит только приватные методы `PublishService` и `deleteAvatar()`.
6. После смены пароля текущая сессия жива, остальные завершены.
7. В схеме нет ответов 403, у `/messages/delete` есть 400 и 404; `make check` проходит.

## Open questions

1. `GET /messages/search` для чужого и отсутствующего диалога отвечает 200 с пустым списком: утечки нет, но `data.foreign-is-404` буквально требует 404. Ждёт ответа пользователя. До ответа поведение не меняется. Рекомендация: оставить 200 и записать это в `except` правила.
2. `../social-frontend` нужно поправить отдельной задачей (`e2e/auth.spec.ts:76`, `make api-sync`): до этого e2e-сценарий 8 падает. Кто и когда это делает?
