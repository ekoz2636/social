# Реализация: аватарки в S3 (s3-avatars)

Шаги 1–14, 16, 17 плана выполнены, шаг 8 (миграция) был готов. Остался шаг 15: `phpunit.xml` и `tests/`.

## Публичные методы

- `Avatar::isUploaded(string $avatar): bool` — путь с префиксом `images/avatars/`.
- `Avatar::getUrl(string $avatar): string` — путь превращает в URL через `Storage::url()`, остальное возвращает как есть. Используют `User`, `Partner`, `Owner`.
- `Avatar::getAvatarPublicPath()` удалён.
- `UserRepository::uploadAvatar()` и `deleteAvatar(string $avatar)` теперь `private`, из интерфейса убраны.
- `UserRepository::save()`: загрузка → `save()` → удаление старого файла в `DB::afterCommit`.
- `avatars:upload` (`App\Console\Commands\Avatars\Upload`): с диска `public` на диск `s3`, оба указаны явно. Итог `Copied: N, already in the bucket: N, missing: N.`, код 1 при отсутствующих, `RuntimeException` при неудачной записи.
- `E2e\Reset`: ещё два обязательных условия — `filesystems.default` = `s3` и `filesystems.disks.s3.bucket` = `social-avatars-e2e`. Удаляются все файлы `images/avatars` на диске по умолчанию.

## Что сделать в шаге 15

1. `phpunit.xml`: `FILESYSTEM_DRIVER=s3`, `AWS_BUCKET=social-avatars-test`, `AWS_URL=/storage`. Пока этого нет, тесты берут `FILESYSTEM_DRIVER` из окружения контейнера (`public`), а бакет из `.env` — рабочий.
2. `tests/TestCase.php`: защита `filesystems.disks.s3.bucket === 'social-avatars-test'`. В `CLAUDE.md` и скилле testing она уже описана.
3. `E2eResetTest`: `ALLOWED` и `wrongConfigs()`. Сейчас тест проходит, но новые условия не проверяет.
4. Остальное — раздел «Тесты» плана.

`AvatarsUploadTest`: команда обращается к двум дискам, `TestCase` подменяет только диск по умолчанию. Нужны `Storage::fake('public')` и `Storage::fake('s3')`.

## Проверено запуском

- Диск `s3` на `social-avatars-test`: запись, чтение, список, удаление. Анонимный GET отдаёт `image/jpeg` и `public, max-age=2592000`.
- Аноним: PUT, DELETE, список — 403; отсутствующий файл — 404.
- Хранилище недоступно: `storeAs()` и `delete()` возвращают `false`, причина в логе. Закрытый порт — сразу, недоступный адрес — около 8 с, зависший сервер — 20 с. Для теста подходит `http://127.0.0.1:1`.
- Пустой `AWS_ENDPOINT` SDK обрабатывает так же, как отсутствующий.

## Не проверено

`avatars:upload`, `withAvatar()`, `e2e:reset` с бакетом, миграция, запуск `app` с `depends_on: s3-init`, GitHub Actions.
