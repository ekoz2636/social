# Тесты: аватарки в S3 (s3-avatars)

Линтеры, все тесты и `make openapi-check` прошли: 229 тестов, 978 проверок, `docs/openapi.json` не изменился. Добавлено 14 тестов (наборы данных посчитаны отдельно). Ошибок в коде приложения тесты не нашли.

## Защита рабочих данных

`phpunit.xml` задаёт `FILESYSTEM_DRIVER=s3`, `AWS_BUCKET=social-avatars-test`, `AWS_URL=/storage` через `<server>`, поэтому переменные контейнера их не перекрывают. `tests/TestCase.php` отклоняет любой другой бакет. Проверено запуском:
- `AWS_BUCKET` и `FILESYSTEM_DRIVER` переданы в контейнер с другими значениями — тест проходит, действует `phpunit.xml`;
- в копии `phpunit.xml` указан `wrong-bucket` — `RuntimeException`;
- в копии нет `AWS_BUCKET`, имя берётся из `.env` — `RuntimeException`.

## Тесты

| Файл | Что проверяется |
|---|---|
| `Feature/S3AvatarTest` (3, настоящий бакет) | замена файла: новый читается анонимно с `Content-Type` и `Cache-Control`, старый удалён; аноним не может писать, удалять и получать список; хранилище недоступно — 500, строка и старый файл целы |
| `Feature/ProfileTest` (+4) | сохранение без аватарки; ошибка сохранения строки; откат внешней транзакции не удаляет старый файл; сбой удаления — 200 |
| `Feature/AvatarsUploadTest` (3) | URL, путь, удалённый пользователь, повтор; отсутствующий файл и код 1; ошибка записи |
| `Feature/UsersAvatarToPathTest` (1) | `up()`, `down()`, снова `up()`; `updated_at` не меняется |
| `Feature/E2eResetTest` (+2) | отказ при диске `public` и чужом бакете; файлы на подменённых дисках целы |
| `Feature/Api/DialogTest` (+1) | путь превращается в URL в `Partner` и `Owner`, оба через `messages/chunk` |
| `Feature/Api/ProfileTest` | в базе путь, в ответе прежний URL |

## Проверка, что тесты падают

В `UserRepository::save()` временно менялось удаление старого файла, запускались `S3AvatarTest` и `Feature/ProfileTest`:

| Изменение | Какой тест упал |
|---|---|
| нет вызова `deleteAvatar` | `S3AvatarTest::testUploadReplacesTheOldObject` |
| `deleteAvatar` вызван без `DB::afterCommit` | `ProfileTest::testRollbackKeepsTheOldAvatar` |

Файл восстановлен, `git diff app/` пуст.

После проверок `users` в `social_test` и бакет `social-avatars-test` пусты.

## Отличия от плана

- Добавлены тесты сверх плана: `Partner` и `Owner`, сохранение без аватарки, ошибка записи в `avatars:upload`, анонимное удаление.
- `E2eResetTest` удаляет своего пользователя и при падении.
- Нет теста на картинку по умолчанию и старый URL при замене аватарки: приложение не создаёт файлов по этим путям.

## Не проверено

- `withAvatar()`, загрузка картинки и её сбой: метод обращается к сети.
- Проверка `Avatar::isUploaded()` перед удалением старого файла.
- Успешный `e2e:reset` и очистка e2e-бакета.
- `avatars:upload` на настоящем бакете: тест использует подменённые диски.
- `/storage/` через nginx, GitHub Actions.

## Замечание

Если проверка в `e2e:reset` сломается, `E2eResetTest` дойдёт до настоящего `Cache::flush()` в Redis. Так было и раньше. В наборе `Redis database` это база 1, а не e2e. Файлы и базы данных при этом защищены.
