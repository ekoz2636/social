# rules-fix: атака на планы `rules-fix-app.md` и `rules-fix-tests.md`

## Повторная атака, 2026-12-30

Проверены правки по 14 замечаниям и то, что они могли сломать. Нарушений `block` не осталось.

| # | Было | Состояние |
|---|---|---|
| 1 | BLOCK | Исправлено: `MessageIndex::add()` на id в обоих планах; `MessageIndexTest` переписывается на настоящие строки, `testForeignDeletedMessageStaysInTheIndex` сначала индексирует, потом удаляет |
| 2 | BLOCK | Исправлено: Т, «Что добавить», 9; порядок, шаг 1; критерий «падает без `lockForUpdate()`» |
| 3 | BLOCK | Исправлено: Т, «Что добавить», 8, с активным чужим сообщением; вопрос снят |
| 4 | BLOCK | Исправлено: кейс остаётся без проверок лога. Условие `UNFINISHED` из А 3.1 он ловит: строка уже `failed`, номер попытки тот же |
| 5 | BLOCK | Исправлено: наборы «поля нет», `''`, «свой email» |
| 6 | BLOCK | Исправлено по существу: фабрики правит А, критерий в Т поправлен. Осталась описка: строка 3 плана Т всё ещё называет `database/factories/` своей зоной |
| 7 | WARN | Исправлено: `VisibilityTest` удаляется после прогона правок приватности. Осталась ссылка на него в А, «Отброшено» (`isCurrent()`): после удаления она никуда не ведёт |
| 8 | WARN | Исправлено: `DateOfBirthTest` удаляется, замена через HTTP названа для профиля и регистрации |
| 9 | WARN | Исправлено: `testSenderCopyIsRejected` остаётся |
| 10, 11 | WARN | Сняты, записаны в «Отброшено» |
| 12 | WARN | Исправлено: А 1.6. Scramble понимает `@throws` для обоих исключений (400 и 404) |
| 13 | WARN | Исправлено: таблица документов полная, решение по `memory/analysis` записано |
| 14 | WARN | Исправлено: запрещён только `if`, выбирающий между наборами |

Вопросы закрыты пользователем: `messages/search` остаётся 200 с пустым списком, оба теста расписания остаются. Планы совпадают с новыми `except` у `data.foreign-is-404` и `tests.no-trivial`.

Проверка из worktree возможна: `vendor` — настоящий каталог, а не ссылка, поэтому автозагрузка берёт `app/` и `tests/` ветки `rules-fix`.

Осталось:
- две описки из № 6 и № 7, на код и тесты не влияют;
- `../social-frontend`: `e2e/auth.spec.ts`, сценарий 8, и `make api-sync` — кто и когда, решает пользователь. На правки здесь не влияет.

---

Ниже — первая атака, для истории. Её вердикт был BLOCK.

Режим `plan`. Код проверен чтением, тесты не запускались. А — план `app/`, Т — план тестов.

## Находки

| # | Уровень | Место в плане | Проблема | Правило | Доказательство | Как исправить |
|---|---|---|---|---|---|---|
| 1 | BLOCK | Т, пункт Б: «Предлагаю `MessageIndex::add()` не менять»; А 4.1 | Планы противоречат друг другу. А переводит `add()` на id, Т предлагает оставить модели, и переписывание `MessageIndexTest` в его таблицу и порядок не внесено. По плану Т правка 4.1 сломает `setUp()` этого теста | `code.pass-id-not-model`, решение пользователя «id всем» | `app/Services/Elasticsearch/MessageIndex.php:42`; `tests/Feature/MessageIndexTest.php:27-32,74-85`: сообщения с id 1–5 не сохранены в базе | Принять А 4.1. В Т убрать предложение и внести `MessageIndexTest`: пользователи, диалоги и сообщения в базе, очистка в `tearDown()`, ожидания по реальным id. Туда же перестановка «сначала индекс, потом удаление» в `testForeignDeletedMessageStaysInTheIndex`: в Т этот тест помечен «без правок» |
| 2 | BLOCK | Т, «Что добавить» и «Порядок правок»; А, группа 1: «Новое: блокировка при удалении» | У теста на блокировку нет владельца: А его требует, в Т его нет ни в таблице, ни в списке, ни в порядке. Без него правку гонки 1.4 можно потерять незаметно | `tests.likely-input-covered`; `tests.realistic` (гонки сохраняются) | Гонка настоящая: `DeleteService.php:54` читает без блокировки, `DialogRepository.php:119-124` читает последнее сообщение и затем пишет. Готовый приём — `MessageSendLockTest.php` (`beforeExecuting` и второе соединение) | Добавить кейс `messages/delete`: в момент `update "messages"` строка своего диалога заблокирована, после запроса свободна |
| 3 | BLOCK | Т, «Что добавить», пункты 1–7 | Кейс «своё + чужое активное → 200, чужое не тронуто» упомянут только в разделе А и оставлен открытым вопросом 3. В А это уже решение (1.3) и критерий приёмки 2 | `tests.likely-input-covered`, `data.owner-in-every-write` | `testForeignDeletedMessageKeepsItsDeletedAt` берёт удалённое чужое сообщение: его отсеивает soft delete, а не новый фильтр `owner_id`. Если фильтр убрать, этот тест не упадёт | Внести кейс пунктом 8: ответ 200, своё удалено, чужое цело в базе и в индексе. Вопрос 3 снять: ответ следует из правила |
| 4 | BLOCK | Т, `QueueMessagesTest::testFailureIsNotLoggedByTheProcessThatHasLostTheMessage` — «удалить: проверяет только лог» | Утверждение неверно. Кейс проверяет и строку: `last_error` остаётся `Another process`. Это единственная проверка условия по `status` в `finishAttempt()`, а А 3.1 меняет именно это условие | `tests.likely-input-covered`; `tests.one-branch-one-case` (названный дубль проверяет другое) | `QueueMessageRepository.php:152`. В `testLateProcessDoesNotOverwriteNewerAttempt` у попыток разные номера (1 и 2), срабатывает условие по `attempts`. Здесь номер тот же (5), отличается только статус | Оставить, убрать лишь проверки лога и переименовать, например `testFinishedMessageIsNotOverwrittenByTheLateProcess` |
| 5 | BLOCK | Т, `ProfileValidationTest::testEmailIsNotChangedWithoutNewValue` — убрать `''` и `null`, «та же ветка» | Ветка другая. `''` превращается в `null` и проходит через `nullable`, а отсутствующее поле до правила `email` не доходит. Если убрать `nullable`, сохранение настроек с пустым email даст 422, а оставшиеся наборы не упадут. Кейс регрессионный | `tests.one-branch-one-case` (except: регрессионный тест), `tests.likely-input-covered` | `SettingsSaveRequest.php:41,47`; `ConvertEmptyStringsToNull` в `app/Http/Kernel.php`; комментарий `An empty email means "do not change it"` | Три набора: `''`, поля нет, свой email. Убрать только `null` |
| 6 | BLOCK | А 5.6 и группа 5 (`database/factories/*`); Т, раздел `database/factories/` — «Правок нет», и критерий «файлы, которые меняет только `s3-avatars`, не изменены» | Планы противоречат друг другу. А удаляет `Randomize` и правит три фабрики, Т объявляет фабрики своей зоной и запрещает менять `UserFactory`. Если удалить класс, не поправив фабрику, упадут все тесты | `code.reuse-first`; задача «два плана должны работать вместе» | `UserFactory.php:10,23`, `DialogFactory.php:9`, `MessageFactory.php:9`. `s3-avatars` тоже использует `Randomize` в `UserFactory` и добавляет `use …\Storage` через строку от удаляемого импорта | Отдать фабрики плану А и поправить раздел и критерий в Т. Конфликт ограничен блоком `use`. После слияния проверить `grep -rn Randomize app database` |
| 7 | WARN | А 5.3 и «Отброшено» (`isCurrent()`); Т, порядок, шаг 1 | А опирается на `VisibilityTest` («должен пройти без правок»), а Т удаляет его первым шагом. Код приватности меняется, когда части проверок уже нет | `tests.one-branch-one-case` | `tests/Unit/User/VisibilityTest.php`; замена в `Api/ProfileTest` покрывает те же пять веток, но её Т тоже переписывает | Удалить файл после того, как группа 5 прошла на старых тестах. В А ссылаться на `Api/ProfileTest` |
| 8 | WARN | А 2.3: «`DateOfBirthTest` остаётся верным, добавить случай `null`»; Т удаляет этот файл | Противоречие: кейс добавляется в удаляемый файл | `tests.one-branch-one-case` | `null` уже проверяет `testEditSaveEmptyDateOfBirth`, успех — `testEditSave` | Файл удалить, строку в А снять |
| 9 | WARN | Т, `Unit/Events/MessageSentTest` (два `LogicException`); А, «Отброшено» | Планы оценивают проверку `dialog_id` по-разному. А оставляет её ради защиты от отправки личного сообщения в чужой канал, Т удаляет её единственный тест как нереальный. Тест добавлен тем же коммитом e1293fc, который Т считает регрессионным | `code.scenario-exists` (защита и тест живут вместе), `tests.realistic` (доступ сохраняется) | `app/Events/MessageSent.php:35`; `issues.md`, строка про `MessageSent`. `Api/MessageSentTest` не упадёт, если убрать проверку | Оставить один `testSenderCopyIsRejected`, остальные два удалить |
| 10 | WARN | А 1.6 (`createFromPartnerDto`) | Лишняя правка. Фабрика DTO — принятый слой, и сам план вводит такой же одноразовый `RegisterDto::createFromRequest()`. Инлайн выносит в сервис перестановку четырёх `int`, где легко ошибиться. Исключение нужно типу `?int`: по этой же причине план оставляет другие `LogicException` | `code.no-single-use-abstraction` (except: DTO) | `AddMessageDialogDto.php:32-40`; `architecture/SKILL.md`, «Data between layers»; А, «Отброшено» | Снять правку |
| 11 | WARN | А 5.5 (`DialogChannel`) | Правка не следует из правила: `code.no-useless-validation` говорит о проверке и преобразовании значений. Выбор между параметром и `Auth::user()` проект разрешает и просит не переписывать | `CLAUDE.md`, Code Style, последний пункт; `rules/README.md`: при конфликте главнее `CLAUDE.md` | `app/Broadcasting/DialogChannel.php:25-26` | Снять |
| 12 | WARN | А, «Контракт»: `/messages/delete` «без изменений» | Код ответа меняется на 404, но ни 404, ни 400 в схеме нет. Для `dialogs/*` план добавляет `@throws` по этой же причине | `architecture/SKILL.md`, Transactions: «add `@throws` to the action» | `docs/openapi.json`: у `/messages/delete` только 200, 401, 422; `MessagesController.php:83` | Добавить `@throws` для 404 и 400, внести `MessagesController` в группу 1 и проверить результат `make openapi` |
| 13 | WARN | А, «Документы группы 7» | Список неполный: после правок останутся ссылки на удалённое и старое правило о 403 | `CLAUDE.md`, раздел Skills (скиллы описывают текущий код) | `architecture/SKILL.md:44` (`Randomize`), `:74` (`fillDefaultAttributes`); `storage/SKILL.md:112` (в плане 113), `:177` (`COLUMNS`); `storage-architect.md:46,88`; `php-reviewer.md:66`; `php-test-developer.md:67`, `qa-engineer.md:79` названы. Снимки `.claude/memory/analysis/{api-contracts,architecture,storage,php-patterns,testing-patterns}.md` тоже устарели | Дополнить список; для `memory/analysis` решить явно: обновить или оставить как снимок |
| 14 | WARN | Т, критерий «в телах тестов нет `if`» | Критерий невыполним: в тестах гонок, которые Т оставляет, `if` стоит в обработчике SQL | `tests.merge-similar` запрещает `if`, который смешивает два теста, а не любой | `MessageSendLockTest.php`, `QueueMessagesTest::testMessageTakenByParallelProcessIsNotClaimed` | «Нет `if`, выбирающего между наборами данных» |

## Проверено, возражений нет

- **Гонка 1.4** есть, правка верна: после `FOR UPDATE` следующий запрос видит закоммиченное сообщение. Новой взаимоблокировки нет: удаление держит одну строку `dialogs`, отправка берёт свои по порядку id до записи.
- **Сессия после смены пароля.** `AuthenticateSession` после ответа берёт хеш из `$request->user()`, поэтому `Auth::setUser()` нужен.
- **Утечка в `messages/delete`.** После 1.3 чужое и неизвестное сообщение дают один код и один текст. У диалогов текст отличается только id из запроса.
- **Ожидающие строки `queue_messages`.** Свойства задач не меняются. Снятие `ShouldBeUnique` на `unserialize` не влияет; блокировку берёт только `PendingDispatch`.
- **3.1.** Пара «id и номер попытки» достаточна, если условие по `UNFINISHED` остаётся (см. № 4).
- **3.2.** Окно остаётся, данные защищает уникальный индекс.
- **`RegisterDto`** — слой из `except`, не лишняя абстракция.
- **CSRF.** Удаление трёх кейсов допустимо: сравнение и `Sec-Fetch-Site` — код фреймворка, `cross-site` → 419 проверяет `../social-frontend/e2e/auth.spec.ts`, а `testWithoutToken` и `testTokenFromCookie` остаются.
- **`TimestampsTraitTest`, `UserFactoryTest`, `DateOfBirthTest`** удалить можно. `VisibilityTest` — с порядком из № 7, `MessageSentTest` — кроме одного кейса (№ 9).
- **`UserRepository::deleteAvatar(User)`** отложен обоснованно: в `s3-avatars` метод приватный и принимает строку.

К сведению ведущего: до правки в `../social-frontend` там упадёт `e2e/auth.spec.ts`, сценарий 8 (ждёт `Access denied`). Репозиторий вне зоны задачи, о поломке нужно сказать пользователю.

## Questions

Вопросов, меняющих план, нет. Прежние два (`messages/search`, тесты расписания) решены.

## Verdict: PASS
