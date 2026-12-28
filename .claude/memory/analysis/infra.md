# Инфраструктура проекта social

Статический анализ от 2026-12-28 (`master`, `e11f77b`): ничего не запускалось. Непроверенные выводы помечены «предположение».

## 1. Главное для любого агента

- PHP, Composer и `vendor/bin/*` — только в сервисе `app` (контейнер `social-app`). На хосте их нет.
- Команды запускать из корня основного дерева `/home/egor/Projects/social`: `make <цель>`, иначе `docker-compose exec -T -e XDEBUG_MODE=off app <команда>`.
- `docker-compose` на этой машине — обёртка в одну строку над `docker compose` (плагин v2). Обе формы равнозначны; Makefile использует `docker-compose`.
- Проверка перед сдачей работы: `make check` = `lint` + `test` + `openapi-check`.
- После правки PHP-кода, который исполняют воркер или WebSocket-сервер: `docker-compose restart queue reverb` (держат код в памяти).
- Рабочая БД — локальные данные пользователя. `migrate:fresh`, `db:seed`, `elasticsearch:createIndex` в сервисе `app` без подмены окружения запрещены (`docs/react-migration.md`, «Ограничения среды»).
- `.env` не читать и не печатать; правит его только пользователь (там же).

## 2. docker-compose.yml

Compose-файл один. Стенд e2e — не отдельный файл, а профиль `e2e` в нём же.

| Сервис | Контейнер | Образ / сборка | Порты хост:контейнер | depends_on | Restart |
|---|---|---|---|---|---|
| `web` | `social-nginx` | `nginx:stable` | 8081:80, 443:443 | app | always |
| `app` | `social-app` | сборка `deploy/docker/app`, тег `php-fpm` | 8082:8080 | db (healthy), redis (started) | always |
| `app-e2e` | `social-app-e2e` | `php-fpm`, профиль `e2e` | — | db (healthy), redis, elasticsearch (started) | нет |
| `queue` | `social-queue` | `php-fpm` | — | app, rabbitmq, elasticsearch | always |
| `reverb` | `social-reverb` | `php-fpm` | — (только через nginx) | app | always |
| `db` | `social-postgres` | `postgres:19` | 5433:5432 | — | always |
| `redis` | `social-redis` | `redis:latest`, `--appendonly yes` | 6379 | — | always |
| `rabbitmq` | `social-rabbitmq` | `rabbitmq:management` | 5672, 15672 (UI) | — | always |
| `elasticsearch` | `social-elasticsearch` | сборка, ES 9.6.0 | 127.0.0.1: 9200, 9300 | — | always |
| `logstash` | `social-logstash` | сборка, Logstash 9.6.0 | 127.0.0.1: 5000 tcp+udp, 9600 | elasticsearch | always |
| `kibana` | `social-kibana` | сборка, Kibana 9.6.0 | 127.0.0.1:5601 | elasticsearch | always |

Детали:
- **Healthcheck** есть только у `db` (`pg_isready`, 5s × 20). Elasticsearch, RabbitMQ и остальные зависимости ждут лишь старта контейнера, не готовности.
- **Команды:** `queue` — `php artisan queue:work --queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`; `reverb` — `php artisan reverb:start --host=0.0.0.0 --port=8080`. Job в новой очереди требует добавить её имя в `--queue`, иначе его никто не обработает.
- **Образ `php-fpm`** собирает только `app`; остальные PHP-сервисы берут готовый тег. После правки Dockerfile: `docker-compose build app`, затем пересоздать `app queue reverb` (и `app-e2e`).
- **Тома PHP-сервисов:** `.:/social` и `deploy/docker/app/php.ini`. Код виден сразу, пересборка не нужна.
- **Именованные тома:** `postgres_data` (`/var/lib/postgresql`), `elasticsearch`. У `redis` и `rabbitmq` именованных томов нет: пересоздание `rabbitmq` теряет задания в очереди.
- **Тома `web`:** `.:/social`, `${SPA_DIST:-../social-frontend/dist}:/spa:ro`, `nginx.conf`, `site.conf`, `snippets/`, `hosts`.
- **Сеть** одна: `local`, подсеть 10.213.77.0/24. Полное имя `social_local` (зависит от имени каталога); к ней как к external подключается `../social-frontend/docker-compose.yml`. Алиасы nginx: `social.local`, `e2e.social.local`.
- **Память:** ES — heap 512m, Logstash — 256m.
- **Планировщика нет:** `schedule()` в `app/Console/Kernel.php` пуст, сервиса cron/scheduler нет.

### Стенд e2e (`app-e2e`)
Использует `.env`, но переопределяет `APP_ENV`, `APP_URL`, `DB_CONNECTION`, `DB_DATABASE`, `ELASTICSEARCH_MESSAGES_INDEX`, `CACHE_DRIVER`, `SESSION_*`, `REDIS_*DB`, `QUEUE_CONNECTION`. Итог: БД `social_e2e`, индекс `messages_e2e`, базы Redis 10–12, очередь `sync` (воркер не нужен). Общие с рабочей средой: серверы db/redis/ES, Reverb и каталог аватаров. Сценарии Playwright лежат в `../social-frontend`.

### PHP-образ (`deploy/docker/app`)
- `php:8.5-fpm-trixie`; расширения pdo_pgsql, zip, calendar, sockets, pcntl, gd, redis, xdebug, amqp; Composer 2; `WORKDIR /social`. Node в образе нет.
- `USER` не задан: `exec` выполняется от root.
- `php.ini`: `memory_limit = 512M`, `xdebug.mode = debug`, `start_with_request = yes`, порт клиента 9000. Поэтому для CLI нужен `XDEBUG_MODE=off`. В `queue`, `reverb`, `app-e2e` он уже выключен.

### Необязательные расширения ELK
`deploy/docker/extensions/{apm-server,app-search,curator,logspout}` — заготовки со своими `*-compose.yml`. Основной compose их не использует. Все четыре ссылаются на сеть `elk` и пути `extensions/…`, которых в проекте нет: без правки не заработают (предположение). Не считать действующей частью системы.

## 3. Makefile

Безопасные, для частого запуска:

| Цель | Что выполняет | Сервис |
|---|---|---|
| `test` | `vendor/bin/phpunit`, `XDEBUG_MODE=off`; пишет только в `social_test` / `messages_test` | app |
| `cs-check` | `php-cs-fixer check --diff --verbose` | app |
| `phpcs` | `vendor/bin/phpcs` (сложность ≤ 10, вложенность ≤ 5) | app |
| `phpstan` | `phpstan analyse --memory-limit=1G` (level 9) | app |
| `lint` | `cs-check` → `phpcs` → `phpstan`; останавливается на первой ошибке, все сразу — `make -k lint` | app |
| `openapi-check` | экспорт схемы в `/tmp/openapi.json` контейнера и `diff` с `docs/openapi.json` | app |
| `check` | `lint` → `test` → `openapi-check` | app |

Меняют файлы проекта (штатная часть работы):

| Цель | Что выполняет | Сервис |
|---|---|---|
| `cs-fix` | `php-cs-fixer fix --verbose` по всему репозиторию | app |
| `openapi` | `scramble:export --fail-on-unknown` → `docs/openapi.json`; коммитить вместе с изменением API | app |
| `composer-install` | `composer install --no-interaction --optimize-autoloader` | app |

Меняют данные или окружение (запускать осознанно):

| Цель | Что выполняет | Сервис |
|---|---|---|
| `test-db-install` | создаёт `social_test` при отсутствии, `migrate --force`, пересоздаёт `messages_test`. Рабочие данные не трогает; повторять после добавления миграций | db, app |
| `e2e-up` | создаёт `social_e2e` при отсутствии, поднимает `app-e2e` (`--no-build`), затем `e2e-reset` | db, app-e2e |
| `e2e-reset` | `php artisan e2e:reset`: стирает и заново наполняет данные e2e | app-e2e |
| `e2e-down` | останавливает и удаляет контейнер `app-e2e`; БД остаётся | app-e2e |
| `db-install` | `migrate` + `db:seed` + `elasticsearch:createIndex` в **рабочей** БД | app |
| `env-install` | `key:generate --force` (меняет `APP_KEY` в `.env`), пересоздаёт `app`, перезапускает `web` | app, web |
| `compose-up` | `up -d --build --remove-orphans` | все, кроме e2e |
| `kibana-data-view` | POST в Kibana API: data view `logstash` («Logs», `logstash-*`), `override: true`, 30 повторов по 5 с | kibana |
| `storage-link` | `php artisan storage:link` | app |
| `create-avatars-dir` | `mkdir -p storage/app/public/images/avatars` | app |
| `storage-permissions` | `chmod -R a+rwX storage bootstrap/cache` | app |
| `env-file` | копирует `.env.example` в `.env`, если его нет | хост |
| `spa-dist-dir` | создаёт каталог сборки SPA | хост |
| `project-install` | полная установка, см. раздел 8 | — |

Агентам без прямой просьбы пользователя не запускать: `project-install`, `db-install`, `env-install`, `compose-up`.

## 4. Как запускать команды

```bash
# все тесты / фильтр / файл / набор (Unit, Feature)
make test
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter=testName
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/MessagesTest.php
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --testsuite=Unit

# статический анализ и стиль по отдельным путям
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpstan analyse --memory-limit=1G app/Services
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/php-cs-fixer fix app/Services/Foo.php

# artisan (чтение) и composer
docker-compose exec -T -e XDEBUG_MODE=off app php artisan route:list
docker-compose exec -T -e XDEBUG_MODE=off app composer validate --strict

# новые файлы — от uid хоста, иначе владельцем будет root (предположение: команда не проверялась)
docker-compose exec -T -u "$(id -u):$(id -g)" -e XDEBUG_MODE=off app php artisan make:migration name

# логи и состояние
docker-compose ps
docker-compose logs --tail=100 app queue reverb

# проверка конфигурации nginx до перезапуска
docker-compose exec -T web nginx -t
```

- Миграции: `make test-db-install` применяет их к тестовой БД. Для рабочей — `docker-compose exec app php artisan migrate` с согласия пользователя.
- Перед своей командой с подменой БД (`-e DB_DATABASE=…`) убедиться, что подмена действует: `… app php artisan tinker --execute='echo DB::connection()->getDatabaseName();'`. Кэш конфигурации её отменил бы, поэтому `config:cache` локально не выполнять.
- Нельзя на хосте: `php`, `composer`, `vendor/bin/*`, `artisan`, `phpunit`.
- Нельзя: `docker-compose down -v`, удаление томов, `prune` — это потеря рабочей БД.

Что перезапускать после изменений:

| Изменено | Действие |
|---|---|
| PHP-код для HTTP | ничего |
| PHP-код job'ов, событий, их зависимостей | `docker-compose restart queue reverb` |
| `.env` | `docker-compose up -d app queue reverb` — нужно пересоздание, `restart` переменные не перечитает |
| Конфиг nginx | `docker-compose restart web` (`reload` может не увидеть замену одиночно смонтированного файла) |
| Pipeline или шаблон Logstash | `docker-compose restart logstash` |
| Dockerfile PHP | `docker-compose build app`, затем `up -d app queue reverb` |

## 5. CI/CD (GitHub Actions)

Деплоя нет. Событий `pull_request` нет: проверка идёт на push в любую ветку, ветки пользователь сливает в `master` локально (`docs/superpowers/specs/2026-12-26-ci-design.md`).

| Workflow | Триггеры | Job | Содержание |
|---|---|---|---|
| `ci.yml` | push в любую ветку, вручную | `lint` (10 мин) | `composer validate --strict`, php-cs-fixer, phpcs, phpstan. Линтеры выполняются, даже если предыдущий упал |
| | | `tests` (15 мин) | сервисы `postgres:19` и Elasticsearch 9.6.0; `.env` из `.env.example`, `key:generate`, `migrate`, `elasticsearch:createIndex`, phpunit, сверка `docs/openapi.json` |
| `audit.yml` | push с изменением `composer.lock`, понедельник 06:00 UTC, вручную | `composer` (5 мин) | `composer audit --locked --abandoned=report` |

- Общая подготовка: `.github/actions/setup/action.yml` — `setup-php` 8.5, кэш Composer, `composer install`. CI не использует docker-compose и `deploy/docker/app/Dockerfile`: новое PHP-расширение добавлять в оба места (и в `ext-*` в `composer.json`).
- Версии PostgreSQL и Elasticsearch записаны и в compose/Dockerfile, и в `ci.yml` — менять вместе.
- Redis, RabbitMQ и Logstash в CI нет: `phpunit.xml` задаёт кэш и сессии `array`, очередь `sync`, лог и broadcast `null`. Тест с реальным Redis или RabbitMQ в CI упадёт.
- Сверка OpenAPI стоит в `tests`, потому что Scramble читает типы колонок из БД после миграций. Локально она тоже зависит от состояния рабочей БД.
- Новая переменная, нужная тестам, должна быть в `.env.example`: из него CI создаёт `.env`.

## 6. deploy/ и nginx

`deploy/` содержит только `deploy/docker/` — конфигурацию локального окружения. Скриптов, манифестов и описания production-деплоя в репозитории нет; сертификат самоподписанный, `display_errors = On`, Xdebug в образе — для production не готово.

```
deploy/docker/
  app/            Dockerfile, php.ini
  nginx/          entrypoint.sh, nginx.conf, site.conf, hosts, snippets/{common,spa,reverb,security-headers}.conf
  elasticsearch/  Dockerfile, config/elasticsearch.yml, nodes/ (старые данные, 81 МБ, не в git)
  logstash/       Dockerfile, config/logstash.yml, pipeline/logstash.conf, templates/logstash.json
  kibana/         Dockerfile, config/kibana.yml
  extensions/     неиспользуемые заготовки
```

nginx:
- `entrypoint.sh` при каждом старте выпускает самоподписанный сертификат на 1 день, поэтому `curl` нужен с `-k`.
- Порт 80 (хост 8081) → 301 на https. На 443 два сервера: `social.local` (default, upstream `app:9000`) и `e2e.social.local` (`app-e2e:9000`).
- Upstream заданы переменными с `resolver 127.0.0.11`: nginx стартует при остановленных `app-e2e` и `reverb`, 502 отдают только их адреса.
- `client_max_body_size 5M`; у Reverb `REVERB_MAX_REQUEST_SIZE` 1000000.
- `add_header` внутри `location` отменяет унаследованные заголовки: там заново подключать `security-headers.conf`.

Маршрутизация (`snippets/spa.conf`):

| Путь | Куда |
|---|---|
| `/api…`, `/broadcasting…`, `/docs/api`, `/docs/api.json` | Laravel, `/social/public/index.php` |
| `/app/` | Reverb (WebSocket), `reverb:8080` |
| `/storage/`, `/images/` | файлы из `/social/public`, кэш 30 дней и 1 день |
| `/assets/` | сборка SPA, `immutable` на год |
| `/profile/view`, `/dialog` | 301 на новые адреса |
| остальное | `/spa` → `index.html` (`no-cache`) |

Новый backend-маршрут вне `/api` и `/broadcasting` до Laravel не дойдёт без правки `spa.conf`: nginx отдаст SPA.

SPA собирается в `../social-frontend` (`make build`) и видна без перезапуска nginx. Каталог `dist` не удалять: монтирование отвалится до `restart web`. Схему API фронтенд копирует из `docs/openapi.json` этого репозитория.

## 7. Логи

Laravel → канал `logstash` (`config/logging.php`) → `App\Utils\Logstash\Logger` → TCP `LOGSTASH_HOST:LOGSTASH_PORT`, одна JSON-строка на запись (`LogstashFormatter`) → `pipeline/logstash.conf` (вход tcp 5000, `json_lines`, фильтров нет) → Elasticsearch, индексы `logstash-YYYY.MM.dd` → Kibana, data view «Logs».

- Канал выбирает `LOG_CHANNEL`; если переменной нет — `stack` → `daily` (`storage/logs/laravel.log`, 14 дней).
- **Logstash недоступен:** `FallbackGroupHandler` пишет запись в `storage/logs/logstash-fallback-YYYY-MM-DD.log` (14 дней, права 0666). Приложение не падает. Автоматической досылки в Elasticsearch нет.
- Таймауты соединения и записи по 2 с: пока Logstash недоступен, логирование может замедлять запрос (предположение).
- Поля `context` и `extra` имеют тип `flattened` (`templates/logstash.json`): записи с разными типами одного ключа не отклоняются.
- Ротации индексов `logstash-*` нет: в основном compose не настроены ни ILM, ни curator.
- Logstash принимает только TCP, хотя опубликован и 5000/udp.
- Поведение логгера закреплено тестом `tests/Unit/Utils/Logstash/LoggerTest.php`.
- Где смотреть: Kibana `http://localhost:5601/app/discover` (например, `level: ERROR`), затем fallback-файл. Старт и падения процессов — `docker-compose logs <сервис>`; ошибки nginx — `/var/log/nginx/error.log` в `web`.
- APM и метрик нет.

## 8. Установка с нуля

1. Клонировать `social` и `social-frontend` в один родительский каталог.
2. `make project-install`: `env-file` → `spa-dist-dir` → `compose-up` → `composer-install` → `env-install` → `storage-link` → `create-avatars-dir` → `db-install` → `storage-permissions` → `kibana-data-view`.
3. Добавить `127.0.0.1 social.local` в `/etc/hosts` хоста.
4. В `social-frontend`: `make install`, `make build`.
5. Открыть `https://social.local`.
6. Для тестов отдельно: `make test-db-install`, затем `make test`. В `project-install` это не входит.

Особенности:
- `db:seed` создаёт 50 пользователей с аватарами из интернета (`UserFactory::withAvatar()`, провайдер `PicsumImage`): нужна сеть и готовый каталог аватаров.
- `queue` и `reverb` стартуют в `compose-up`, раньше появления `vendor/`, и до конца `composer-install` перезапускаются по кругу (предположение).
- `env-install` после генерации ключа пересоздаёт только `app`; `queue` и `reverb` остаются с `APP_KEY` из шаблона до `docker-compose up -d queue reverb` после установки.

## 9. Переменные окружения (.env.example, только имена)

| Группа | Переменные |
|---|---|
| Приложение | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` |
| Логи | `LOG_CHANNEL`, `LOGSTASH_HOST`, `LOGSTASH_PORT` |
| PostgreSQL | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (последние три создают БД в сервисе `db`) |
| Кэш и сессии | `CACHE_DRIVER`, `SESSION_DOMAIN`, `SESSION_DRIVER`, `SESSION_LIFETIME` |
| Очередь | `QUEUE_CONNECTION`, `QUEUE_FAILED_DRIVER`, `RABBITMQ_QUEUE`, `RABBITMQ_HOST`, `RABBITMQ_PORT`, `RABBITMQ_USER`, `RABBITMQ_PASSWORD`, `RABBITMQ_VHOST` |
| Redis | `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` |
| Почта | `MAIL_DRIVER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` |
| Broadcast | `BROADCAST_CONNECTION`, `REVERB_APP_ID`, `REVERB_APP_KEY` (публичный, равен `VITE_REVERB_APP_KEY` фронтенда), `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` |
| Поиск | `ELASTICSEARCH_HOST` |
| Файлы | `FILESYSTEM_DRIVER` |
| Отладка | `DOCKER_XDEBUG_REMOTE_HOST` (передаётся в `app` как `XDEBUG_REMOTE_HOST`) |

Используются, но в `.env.example` отсутствуют (есть значения по умолчанию): `ELASTICSEARCH_MESSAGES_INDEX`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_SESSION_DB`, `SPA_DIST` (compose и Makefile).

## 10. Риски и ловушки

- **Файлы от root.** Команды в `app` идут от root. Сейчас root владеет `.phpunit.result.cache`, `bootstrap/cache/{packages,services}.php`, `public/storage`, `storage/app` и fallback-логом. С хоста такие файлы могут не поддаться правке; исправлять через контейнер, не через `sudo`.
- **Права storage.** php-fpm и воркер работают под разными пользователями. При `Permission denied` — `make storage-permissions`.
- **Worktree.** В `.worktrees/*` не запускать `make` и `docker-compose`: имя compose-проекта берётся из каталога, `exec` не найдёт сервисы, а `up` столкнётся с фиксированными `container_name` и портами. Контейнеры видят код основного дерева, поэтому `make test` там не проверит ветку worktree.
- **`elasticsearch:createIndex` удаляет индекс** и заполняет его заново из БД. Это не «создать, если нет».
- **`e2e:reset`** защищён проверкой конфигурации и вне `app-e2e` откажется работать; `migrate:fresh` такой защиты не имеет.
- **Тесты** при чужой БД или индексе падают до первого запроса (`tests/TestCase.php`). Проверку не обходить. В `phpunit.xml` использовать `<server>`, не `<env>`: контейнер передаёт `.env` через `$_SERVER`.
- **Занятые порты хоста:** 443, 8081, 8082, 5433, 6379, 5672, 15672, 9200, 9300, 5000, 9600, 5601. PostgreSQL с хоста — 5433, внутри сети — `db:5432`.
- **Открытые порты.** db, redis, rabbitmq, web, app слушают на всех интерфейсах хоста; Redis запущен без пароля в команде, в Elasticsearch безопасность отключена (но он привязан к 127.0.0.1).
- **8082:8080 у `app`**, похоже, наследие: образ запускает только php-fpm на 9000 (предположение).
- **Плавающие теги** `redis:latest`, `rabbitmq:management`, `nginx:stable`: версия может смениться при новом pull.
- **`SPA_DIST` в `.env`** прочитает compose, но не цель `spa-dist-dir`: она берёт переменную только из окружения shell.
- **Долгие операции:** `project-install`, `compose-up` (сборка с pecl), `db-install` (скачивание аватаров), `kibana-data-view` (паузы до 2,5 мин), первый старт ELK. Тесты быстрые: около 5 с по записи в `docs/react-migration.md`.
- **`docs/react-migration.md`** местами описывает промежуточные состояния (порт 8444, старый интерфейс). При расхождении верить `docker-compose.yml` и `deploy/`.
