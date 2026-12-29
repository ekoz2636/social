# План: аватарки в S3-совместимом хранилище (s3-avatars)

Спецификация: `.claude/output/plans/s3-avatars-spec.md`. Выводы о Laravel сделаны по коду установленной v13.49.0, о Flysystem и AWS SDK — по копии пакетов из эксперимента аналитика. Новый код не запускался.

## Цель и объём

Файлы аватарок хранятся в SeaweedFS и доступны через S3 API, в `users.avatar` лежит путь, а не URL. Ответы API и `docs/openapi.json` не меняются. Нужна одна миграция данных, схема прежняя.

## Отличия от спецификации

1. **Без `DB::afterRollBack`.** Причина — в разделе «Порядок сохранения».
2. **Цели `make s3-init` нет.** `app` и `app-e2e` ждут успешного завершения `s3-init` через `depends_on`, поэтому к `db-install` и `e2e-reset` бакеты уже готовы.
3. **Ключи `S3_ADMIN_*` видны не только хранилищу.** Весь `.env` передаётся в `app`, `queue`, `db` и другие сервисы через `env_file`, а каталог проекта смонтирован в контейнеры. Код приложения эти ключи не использует, но изоляции нет. Для локальной среды это приемлемо.
4. **`e2e:reset` удаляет все файлы e2e-бакета,** а не только упомянутые в базе: бакет теперь отдельный.
5. **`Cache-Control` хранится в объекте,** а не добавляется в nginx: так кеширование сохранится и на CloudFront.

## Переиспользование

- `App\Helpers\User\Avatar`, `UserRepository::uploadAvatar()` и `deleteAvatar()`, диск `s3` в `config/filesystems.php`, список `REQUIRED_CONFIG` в `E2e\Reset`, защита в `tests/TestCase.php`.
- Аналогов команды копирования и миграции данных нет: просмотрены `app/Console/Commands`, `database/migrations`.

## Порядок сохранения аватарки

`ProfileController` не меняется, он по-прежнему открывает транзакцию. В `UserRepository::save()`:

```php
$oldAvatar = $user->avatar;
if ($saveDto->getAvatar() !== null) {
    $user->avatar = $this->uploadAvatar($saveDto->getAvatar());
}

$user->save();

if ($user->avatar !== $oldAvatar) {
    DB::afterCommit(fn() => $this->deleteAvatar($oldAvatar));
}
```

| Сбой | Результат |
|---|---|
| Загрузка | `storeAs()` возвращает `false` → `RuntimeException` → 500. Строка и старый файл целы, причина в логе (`report`) |
| UPDATE или COMMIT | 500, старый файл цел. Новый остаётся в бакете лишним |
| Удаление старого файла | `Storage::delete()` возвращает `false`, причина в логе, клиент получает 200. Старый файл остаётся лишним |

**`DB::afterCommit`:** во вложенной транзакции ждёт внешнего коммита, при откате отбрасывается, без транзакции выполняется сразу. Все три варианта подходят.

**`DB::afterRollBack` не используем:**
- Без транзакции он молча ничего не делает.
- Laravel вызывает его и при ошибке COMMIT. Если связь оборвалась, когда PostgreSQL уже сохранил строку, будет удалён файл, на который она ссылается.
- Выигрыш — только удаление редкого лишнего файла до 2 МБ. Потерянная аватарка хуже.

Загрузка идёт до UPDATE, поэтому строка в это время не заблокирована. Тайм-аут ограничивает одну попытку 10 секундами, попыток не больше двух. Новых `try/catch` не нужно.

При двух одновременных загрузках одного пользователя один файл может остаться лишним. Это допустимо.

## Изменения (порядок реализации)

| № | Файл | Что сделать |
|---|---|---|
| 1 | `.env` | Дописать ключи из шага 2 со случайными секретами из букв и цифр. `FILESYSTEM_DRIVER` пока не менять. Нужно до правки compose |
| 2 | `.env.example` | Блок ключей, см. ниже |
| 3 | `docker-compose.yml`, `deploy/docker/s3/init.sh` | `s3`, `s3-init`, volume, `depends_on`, e2e |
| 4 | `deploy/docker/nginx/site.conf`, `snippets/spa.conf` | `/storage/` проксируется в бакет |
| 5 | `Makefile` | Убрать `storage-link` и `create-avatars-dir`, в том числе из `project-install` |
| 6 | `composer.json`, `composer.lock` | `docker-compose exec -T app composer require league/flysystem-aws-s3-v3:^3.0`; обновлений других пакетов быть не должно |
| 7 | `config/filesystems.php` | Диск `s3` |
| 8 | `database/migrations/2026_12_29_180000_users_avatar_to_path.php` | Миграция данных |
| 9 | `app/Helpers/User/Avatar.php` | Добавить `isUploaded()` и `getUrl()`, удалить `getAvatarPublicPath()` |
| 10 | `app/Repositories/User/UserRepository.php`, `UserRepositoryInterface.php` | Новый порядок. `uploadAvatar()` возвращает путь, `deleteAvatar(string $avatar)` удаляет только загруженные. Оба становятся `private` и уходят из интерфейса: других вызовов нет |
| 11 | `app/Http/Resources/{User,Partner,Owner}.php` | `Avatar::getUrl($….->avatar)`; в `User` ветка `trashed()` остаётся |
| 12 | `database/factories/UserFactory.php` | `withAvatar()` пишет в `Storage` |
| 13 | `app/Console/Commands/Avatars/Upload.php` | Команда `avatars:upload` |
| 14 | `app/Console/Commands/E2e/Reset.php` | Проверка бакета, очистка |
| 15 | `phpunit.xml`, `tests/` | См. «Тесты» |
| 16 | `.github/workflows/ci.yml` | Хранилище в job `tests` |
| 17 | `docs/aws-s3.md`, `readme.md`, скиллы storage, architecture и testing, `.claude/memory/` | Документация и запись решения |

### Инфраструктура

`.env.example` (значения только для локальной среды, порт открыт лишь на `127.0.0.1`):

```dotenv
FILESYSTEM_DRIVER=s3
# SeaweedFS from docker-compose, for AWS see docs/aws-s3.md
AWS_ACCESS_KEY_ID=social-local
AWS_SECRET_ACCESS_KEY=social-local-secret
AWS_DEFAULT_REGION=us-east-1
# the same name is in deploy/docker/nginx/site.conf
AWS_BUCKET=social-avatars
AWS_ENDPOINT=http://s3:8333
AWS_USE_PATH_STYLE_ENDPOINT=true
AWS_URL=/storage
S3_ADMIN_ACCESS_KEY=social-local-admin
S3_ADMIN_SECRET_KEY=social-local-admin-secret
```

`docker-compose.yml`:

```yaml
  s3:
    container_name: social-s3
    image: chrislusf/seaweedfs:4.59
    command: mini -dir=/data -s3.config=/etc/seaweedfs/s3.json -s3.autoCreateBucket=false -s3.port.iceberg=0 -s3.port.lance=0 -master.telemetry=false -webdav=false -admin.ui=false
    ports:
      - 127.0.0.1:8333:8333
    volumes:
      - s3_data:/data
    configs:
      - source: s3
        target: /etc/seaweedfs/s3.json
    healthcheck:
      test: ["CMD", "curl", "-fsS", "-o", "/dev/null", "http://127.0.0.1:8333/healthz"]
      interval: 2s
      timeout: 3s
      retries: 30
    networks:
      - local
    restart: always

  # creates the buckets and exits, safe to repeat
  s3-init:
    image: amazon/aws-cli:2.44.9
    entrypoint: ["bash", "/init.sh"]
    environment:
      AWS_ACCESS_KEY_ID: ${S3_ADMIN_ACCESS_KEY}
      AWS_SECRET_ACCESS_KEY: ${S3_ADMIN_SECRET_KEY}
      AWS_DEFAULT_REGION: us-east-1
      AWS_ENDPOINT_URL_S3: http://s3:8333
      BUCKETS: social-avatars social-avatars-test social-avatars-e2e
    volumes:
      - ./deploy/docker/s3/init.sh:/init.sh:ro
    networks:
      - local
    depends_on:
      s3:
        condition: service_healthy

configs:
  s3:
    content: |
      {"identities":[
        {"name":"admin","credentials":[{"accessKey":"${S3_ADMIN_ACCESS_KEY:?copy the S3 keys from .env.example to .env}","secretKey":"${S3_ADMIN_SECRET_KEY:?copy the S3 keys from .env.example to .env}"}],"actions":["Admin","Read","Write","List"]},
        {"name":"app","credentials":[{"accessKey":"${AWS_ACCESS_KEY_ID:?copy the S3 keys from .env.example to .env}","secretKey":"${AWS_SECRET_ACCESS_KEY:?copy the S3 keys from .env.example to .env}"}],"actions":["Read:social-avatars*","Write:social-avatars*","List:social-avatars*","WriteAcp:social-avatars*"]}]}
```

- В `volumes` добавить `s3_data`.
- `app` и `app-e2e`: в `depends_on` добавить `s3-init` с `condition: service_completed_successfully`.
- `app-e2e`: в `environment` добавить `FILESYSTEM_DRIVER: s3` и `AWS_BUCKET: social-avatars-e2e`.

`deploy/docker/s3/init.sh` — взять черновик `init.sh` аналитика без изменений логики: `head-bucket`, иначе `create-bucket`, затем `put-bucket-policy` только с `s3:GetObject`.

nginx: в `site.conf` перед `include spa.conf` задать `set $s3_bucket social-avatars;` и `social-avatars-e2e` для e2e-сервера. В `spa.conf`:

```nginx
# avatars, their names are random
location /storage/ {
    limit_except GET { deny all; }
    set $s3_upstream s3:8333;
    set $args "";
    rewrite ^/storage/(.+)$ /$s3_bucket/$1 break;
    proxy_pass http://$s3_upstream;
    proxy_set_header Cookie "";
    proxy_set_header Authorization "";
    proxy_intercept_errors on;
    # the storage answers 403 to a request for the list of files
    error_page 403 404 =404 @not_found;
    access_log off;
}

location @not_found {
    return 404;
}
```

### PHP

Диск `s3`, к существующим ключам:

```php
'endpoint' => env('AWS_ENDPOINT'),
'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
// a failed write or deletion returns false, the reason goes to the log
'report' => true,
// AWS buckets have ACLs disabled by default and reject "private", which Flysystem sends
'options' => ['ACL' => 'bucket-owner-full-control', 'CacheControl' => 'public, max-age=2592000'],
// an upload runs inside a database transaction
'http' => ['connect_timeout' => 2, 'timeout' => 10],
'retries' => 1,
```

`throw` не включать: иначе сбой удаления после коммита станет ошибкой 500.

`Avatar`:

```php
public static function isUploaded(string $avatar): bool
{
    return \str_starts_with($avatar, self::getAvatarRelativePath() . '/');
}

public static function getUrl(string $avatar): string
{
    return self::isUploaded($avatar) ? Storage::url($avatar) : $avatar;
}
```

`UserFactory::withAvatar()`: `PicsumImage::image(null, 640, 480)` скачивает файл во временный каталог, `Storage::putFile(Avatar::getAvatarRelativePath(), $image)` сохраняет его, затем `unlink($image)`. Если скачать не удалось (не строка) — аватарка по умолчанию. Если `putFile()` вернул `false` — `RuntimeException`.

`E2e\Reset`: в `REQUIRED_CONFIG` добавить `'filesystems.default' => 's3'` и `'filesystems.disks.s3.bucket' => 'social-avatars-e2e'`. Тело `deleteUploadedAvatars()` заменить на `Storage::delete(Storage::files(Avatar::getAvatarRelativePath()))`, комментарий обновить.

## Миграция и копирование

Миграция, класс `UsersAvatarToPath`:

```php
private const string UPLOADED_URL = '^(https?://[^/]+)?/storage/images/avatars/[^/]+$';

// up
DB::table('users')
    ->whereRaw('avatar ~ ?', [self::UPLOADED_URL])
    ->update(['avatar' => DB::raw("substring(avatar from 'images/avatars/.+$')")]);

// down
DB::table('users')
    ->where('avatar', 'like', 'images/avatars/%')
    ->update(['avatar' => DB::raw("'/storage/' || avatar")]);
```

- Выражения проверены запросом `SELECT` без таблиц: относительный и абсолютный URL дают путь, готовый путь и `/images/default_ava.png` не затрагиваются.
- `DB::table` охватывает удалённых пользователей и не меняет `updated_at`. Повторный запуск безопасен.
- Откат делает все URL относительными, даже бывшие абсолютные. Для фронтенда это равнозначно.
- Файлы миграция не трогает, поэтому на тестовой, e2e- и пустой базе ей ничего не нужно.

Команда `avatars:upload` копирует с диска `public` на диск `s3`, указанные явно, поэтому работает и до переключения `FILESYSTEM_DRIVER`:
1. Берёт `User::withTrashed()` с `avatar like '%images/avatars/%'`, то есть и старые URL, и новые пути. Имя файла — `basename()`.
2. Файл уже в бакете → пропуск. Имена случайные, содержимое по одному имени не меняется.
3. Нет ни в бакете, ни на диске → `warn` с путём, работа продолжается.
4. Иначе `putFileAs()`; при `false` — `RuntimeException`. Команду можно запустить снова.
5. Итог: `Copied: N, already in the bucket: N, missing: N.` Код 1, если есть отсутствующие. Локальные файлы не удаляются.

## Окружения

| Среда | Бакет | Откуда ключи |
|---|---|---|
| Локальная | `social-avatars` | `.env` |
| Тесты | `social-avatars-test` из `phpunit.xml` | `.env` |
| e2e | `social-avatars-e2e` из compose | `.env` |
| GitHub Actions | `social-avatars-test` из `phpunit.xml` | `.env.example` |
| Новый клон | `social-avatars` | `make env-file` копирует `.env.example`, дальше `make project-install` как раньше |

- **Старый `.env`:** любая команда docker-compose остановится с текстом `copy the S3 keys from .env.example to .env`. В `readme.md` описать обновление: ключи, `FILESYSTEM_DRIVER=s3`, `make compose-up`, `make composer-install`, `avatars:upload`, `migrate`.
- **CI, job `tests`:** добавить `AWS_ENDPOINT: http://127.0.0.1:8333` в `env` и шаг `docker compose run --rm s3-init` сразу после создания `.env`. Он сам запустит `s3` и дождётся готовности.

## Тесты

`phpunit.xml`: `FILESYSTEM_DRIVER=s3`, `AWS_BUCKET=social-avatars-test`, `AWS_URL=/storage`.

Защита в `TestCase`: рядом с базой и индексом проверять `filesystems.disks.s3.bucket === 'social-avatars-test'`. Она срабатывает до первого обращения к файлам. `Storage::fake()` остаётся для всех.

**Настоящий бакет** — только новый `tests/Feature/S3AvatarTest.php`: после `parent::setUp()` вызвать `Storage::forgetDisk('s3')`, свои объекты удалять в `tearDown()`.
- Загрузка через API: URL `/storage/images/avatars/…`, анонимный GET отдаёт файл с верными `Content-Type` и `Cache-Control`, старый объект удалён.
- Анонимные PUT и список — 403.
- Хранилище недоступно (`endpoint` = `http://127.0.0.1:1`, снова `forgetDisk`): 500, строка не изменилась, старый объект цел.

**`Storage::fake`:**
- `ProfileTest`: ошибка сохранения строки (`User::saved()` бросает исключение) — старый файл цел; сбой удаления (на месте старого файла каталог) — 200; `/images/default_ava.png` и старый URL не приводят к удалению файлов.
- `Api\ProfileTest`: в базе путь `images/avatars/other.jpg`, в ответе прежний URL.
- `AvatarsUploadTest`: относительный и абсолютный URL, путь, удалённый пользователь, повторный запуск, отсутствующий файл и код 1.
- `UsersAvatarToPathTest`: `up()`, повторный `up()`, `down()` на своих строках.
- `E2eResetTest`: в `ALLOWED` добавить e2e-бакет, в `wrongConfigs()` — чужой бакет и диск `public`.

## Проверка и перенос рабочих данных

До ревью:
1. `docker-compose run --rm s3-init` создаёт только новый сервис `s3` и бакеты, работающие контейнеры не затрагивает.
2. `make test-db-install`, `make check`. `docs/openapi.json` не меняется.
3. До переноса сайт продолжает работать: старые URL отдаются без изменений, `app` и nginx держат прежние настройки. Если `web` перезапустить раньше копирования, аватарки пропадут.

После успешного ревью (разрешено пользователем):
1. Дамп таблицы `users` в `storage/app/` (в `.gitignore`), права 600: внутри хеши паролей.
2. `avatars:upload`, ожидается `Copied: 50`.
3. `FILESYSTEM_DRIVER=s3` в `.env`, затем `docker-compose up -d --no-deps app`. Без `--no-deps` пересоздастся и `db`, потому что `.env` изменился.
4. `docker-compose restart web`.
5. `migrate:status`: ожидает только эта миграция. Затем `migrate`.
6. Снова `avatars:upload`: `Copied: 0` или файлы, загруженные за время переноса.
7. Все 50 адресов отвечают 200 по HTTPS, загрузка новой аватарки работает.

**Откат:** `migrate:rollback --step=1`, `FILESYSTEM_DRIVER=public`, вернуть прежний код и nginx, пересоздать `app`, перезапустить `web`. Аватарки, загруженные после переноса, останутся только в бакете.

## Переход на AWS

Меняются только настройки: в коде нет ничего специфичного для SeaweedFS, а в базе хранятся пути.

| Ключ | Значение на AWS |
|---|---|
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION` | из AWS |
| `AWS_BUCKET` | своё имя: в AWS оно уникально глобально |
| `AWS_ENDPOINT` | пусто |
| `AWS_USE_PATH_STYLE_ENDPOINT` | `false` |
| `AWS_URL` | адрес CloudFront, обязательно: с пустым значением URL будут неверными |

Кроме настроек нужно создать бакет, IAM-пользователя и CloudFront и скопировать объекты через `aws s3 sync` в локальный каталог и обратно. Это войдёт в `docs/aws-s3.md` вместе с пунктами из спецификации. Там же совет хранить ключи AWS в `aws configure --profile`: экспортированные в shell, они подменят ключи SeaweedFS. На настоящем AWS решение не проверялось.

## Риски

- Ошибка `s3-init` не даст `docker-compose up` запустить `app`. Причина будет видна сразу, а не при первой загрузке.
- `make compose-up` после правки `.env` пересоздаст `db`, `queue`, `scheduler` и `reverb`. Данные лежат в volume.
- CI скачивает ещё около 1,3 ГБ образов.
- Не проверено запуском: диск с `CacheControl`, `retries` и `http`; `depends_on` с `s3-init`; GitHub Actions.

## Вопросы пользователю

1. **Можно ли до ревью запустить `s3` и установить пакет в контейнере `app`?** Рекомендую да: появятся новый контейнер и volume, рабочие данные не затрагиваются. Иначе тесты на настоящем бакете пройдут только в CI.
2. **Можно ли добавить тестовый бакет в строку о тестах в `CLAUDE.md`?** Рекомендую да, иначе описание защиты будет неполным.
