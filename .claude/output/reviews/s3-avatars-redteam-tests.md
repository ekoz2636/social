# Red team: тесты аватарок в S3 (s3-avatars), повторная проверка

Проверены исправления из коммита `4e4845e` и все тесты ветки (`git diff origin/master...s3-avatars -- tests`). Тесты не запускались: выводы сделаны по коду, результаты запусков и мутаций взяты из отчёта автора `s3-avatars-tests-php.md`.

## Прежние замечания

Все шесть исправлены, новых нет.

| # | Важность | Замечание | Что сделано | Чем проверяется теперь |
|---|---|---|---|---|
| 1 | block | `testNewAvatarReplacesTheOldFile` повторял тест на настоящем бакете | Удалён | `S3AvatarTest::testUploadReplacesTheOldObject`; автор подтвердил мутацией: без `deleteAvatar` тест падает |
| 2 | block | `testOnlyStoragePathsAreDeleted` не ловил удаление проверки `isUploaded()` | Удалён вместе с провайдером | Ничем. Это допустимо: по таким путям приложение файлов не создаёт. Указано в отчёте автора |
| 3 | block | `Partner` проверялся через два адреса | Оставлен один запрос | `/api/messages/chunk` проверяет `Partner.php:30` и `Owner.php:30` |
| 4 | block | Внешний URL `picsum.photos` в тесте миграции | Строка удалена | Ветку «значение не подходит» проверяет `/images/default_ava.png` |
| 5 | warn | Две загрузки в одном тесте | Осталась часть с откатом, имя теперь `testRollbackKeepsTheOldAvatar` | Автор подтвердил мутацией: без `DB::afterCommit` тест падает. Удаление после коммита — `S3AvatarTest` |
| 6 | warn | Тест `withAvatar()` вопреки скиллу testing | Удалён | Ничем: ветка нужна только сидеру |

## Не сломали ли что-то исправления

- **Код приложения:** `app/`, `database/`, `config/` и `phpunit.xml` коммит не менял.
- **Лишнее в тестах:** неиспользуемые импорты `DataProvider` и `Storage` удалены, оставшиеся импорты и вспомогательные методы `ProfileTest` используются.
- **Число тестов:** было 233, стало 229. Это совпадает с удалённым: два теста и один тест с двумя наборами данных.
- **Вывод встроенных URL** (`Avatar.php:36`) по-прежнему проверяет `Api\ProfileTest::testDeleteAndRestore`.

## Карта тестов

| case | branch (file:line) | verdict | rule |
|---|---|---|---|
| `S3AvatarTest::testUploadReplacesTheOldObject` | `UserRepository.php:25`, `:32-33`, `:83`; настройки объекта `config/filesystems.php` | keep | – |
| `S3AvatarTest::testAnonymousCanOnlyRead` | политика бакета, `deploy/docker/s3/init.sh` | keep: проверка доступа, критерий приёмки | – |
| `S3AvatarTest::testUnavailableStorageKeepsTheOldAvatar` | `UserRepository.php:74` | keep: защита от потери данных | – |
| `ProfileTest::testSaveWithoutAvatarKeepsTheFile` | `UserRepository.php:25` и `:32`, ветка «нет» | keep | – |
| `ProfileTest::testFailedSaveKeepsTheOldAvatar` | `ProfileController.php:46`, откат транзакции | keep: упадёт, если убрать транзакцию из контроллера | – |
| `ProfileTest::testRollbackKeepsTheOldAvatar` | `UserRepository.php:33` | keep: упадёт, если убрать `afterCommit` | – |
| `ProfileTest::testFailedDeletionOfTheOldAvatarIsNotAnError` | `UserRepository.php:84`, сбой удаления | keep: упадёт, если включить `throw` у диска `s3` | – |
| `AvatarsUploadTest::testCopiesUsedAvatars` | `Upload.php:32`, `:49`, `:63` | keep: повторный запуск — это сам сценарий | – |
| `AvatarsUploadTest::testMissingFileDoesNotStopTheOthers` | `Upload.php:39`, `:53` | keep | – |
| `AvatarsUploadTest::testFailedWriteStopsTheCommand` | `Upload.php:59` | keep: защита от потери данных | – |
| `UsersAvatarToPathTest::testUpAndDown` | миграция `:15`, `:23` | keep: проверяется последовательность | – |
| `E2eResetTest`, `default disk` | `Reset.php:26`, `:38` | keep: защита рабочих файлов | – |
| `E2eResetTest`, `bucket` | `Reset.php:27`, `:38` | keep: защита рабочих файлов | – |
| `Api\DialogTest::testUploadedAvatarsAreUrls` | `Partner.php:30`, `Owner.php:30` | keep | – |
| `Api\ProfileTest::testPublicProfile`, `testPrivateProfile` (изменены данные) | `User.php:37` | keep | – |

## Ветки без теста, замечаниями не считаются

- **`Reset.php:60`, успешная очистка e2e-бакета.** Команда дальше выполняет `Cache::flush()`, `migrate:fresh` и пересоздаёт индекс, на тестовой базе её запускать нельзя.
- **`UserFactory.php:56-66`, `withAvatar()`.** Метод обращается к сети и нужен только сидеру.
- **`UserRepository.php:83`, ветка «нет».** Без проверки результат для пользователя не меняется.

## Verdict: PASS
