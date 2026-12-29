# Infrastructure of the social project

Static analysis of 2026-12-28 (`master`, `e11f77b`): nothing was run. Unverified conclusions are marked "assumption".

## 1. Essentials for any agent

- PHP, Composer and `vendor/bin/*` exist only in the `app` service (container `social-app`). They are not on the host.
- Run commands from the root of the main working tree `/home/egor/Projects/social`: `make <target>`, otherwise `docker-compose exec -T -e XDEBUG_MODE=off app <command>`.
- `docker-compose` on this machine is a one-line wrapper over `docker compose` (plugin v2). Both forms are equivalent; the Makefile uses `docker-compose`.
- Check before handing over work: `make check` = `lint` + `test` + `openapi-check`.
- After editing PHP code executed by the worker or the WebSocket server: `docker-compose restart queue reverb` (they keep the code in memory).
- The working database is the user's local data. `migrate:fresh`, `db:seed`, `elasticsearch:createIndex` in the `app` service without overriding the environment are prohibited (`docs/react-migration.md`, "Environment constraints").
- Do not read or print `.env`; only the user edits it (same source).

## 2. docker-compose.yml

There is one Compose file. The e2e stand is not a separate file but the `e2e` profile in the same one.

| Service | Container | Image / build | Ports host:container | depends_on | Restart |
|---|---|---|---|---|---|
| `web` | `social-nginx` | `nginx:stable` | 8081:80, 443:443 | app | always |
| `app` | `social-app` | build `deploy/docker/app`, tag `php-fpm` | 8082:8080 | db (healthy), redis (started), s3-init (completed) | always |
| `app-e2e` | `social-app-e2e` | `php-fpm`, profile `e2e` | — | db (healthy), redis, elasticsearch (started), s3-init (completed) | no |
| `queue` | `social-queue` | `php-fpm` | — | app, rabbitmq, elasticsearch | always |
| `reverb` | `social-reverb` | `php-fpm` | — (only through nginx) | app | always |
| `db` | `social-postgres` | `postgres:19` | 5433:5432 | — | always |
| `s3` | `social-s3` | `chrislusf/seaweedfs:4.59` | 127.0.0.1:8333 | — | always |
| `s3-init` | — | `amazon/aws-cli:2.44.9`, creates the buckets and exits | — | s3 (healthy) | no |
| `redis` | `social-redis` | `redis:latest`, `--appendonly yes` | 6379 | — | always |
| `rabbitmq` | `social-rabbitmq` | `rabbitmq:management` | 5672, 15672 (UI) | — | always |
| `elasticsearch` | `social-elasticsearch` | build, ES 9.6.0 | 127.0.0.1: 9200, 9300 | — | always |
| `logstash` | `social-logstash` | build, Logstash 9.6.0 | 127.0.0.1: 5000 tcp+udp, 9600 | elasticsearch | always |
| `kibana` | `social-kibana` | build, Kibana 9.6.0 | 127.0.0.1:5601 | elasticsearch | always |

Details:
- Only `db` (`pg_isready`, 5s × 20) and `s3` (`/healthz`, 2s × 30) have a **healthcheck**. Elasticsearch, RabbitMQ and the other dependencies are awaited only until the container starts, not until it is ready.
- **Commands:** `queue` — `php artisan queue:work --queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3`; `reverb` — `php artisan reverb:start --host=0.0.0.0 --port=8080`. A job in a new queue requires adding the queue name to `--queue`, otherwise nobody will process it.
- **The `php-fpm` image** is built only by `app`; the other PHP services take the ready tag. After editing the Dockerfile: `docker-compose build app`, then recreate `app queue reverb` (and `app-e2e`).
- **Volumes of PHP services:** `.:/social` and `deploy/docker/app/php.ini`. Code is visible immediately, no rebuild is needed.
- **Named volumes:** `postgres_data` (`/var/lib/postgresql`), `s3_data` (`/data`), `elasticsearch`. `redis` and `rabbitmq` have no named volumes: recreating `rabbitmq` loses the jobs in the queue.
- **Volumes of `web`:** `.:/social`, `${SPA_DIST:-../social-frontend/dist}:/spa:ro`, `nginx.conf`, `site.conf`, `snippets/`, `hosts`.
- There is one **network**: `local`, subnet 10.213.77.0/24. The full name is `social_local` (depends on the directory name); `../social-frontend/docker-compose.yml` connects to it as external. nginx aliases: `social.local`, `e2e.social.local`.
- **Memory:** ES — heap 512m, Logstash — 256m.
- **There is no scheduler:** `schedule()` in `app/Console/Kernel.php` is empty, there is no cron/scheduler service.

### e2e stand (`app-e2e`)
Uses `.env` but overrides `APP_ENV`, `APP_URL`, `DB_CONNECTION`, `DB_DATABASE`, `ELASTICSEARCH_MESSAGES_INDEX`, `CACHE_DRIVER`, `SESSION_*`, `REDIS_*DB`, `QUEUE_CONNECTION`. Result: DB `social_e2e`, index `messages_e2e`, Redis databases 10–12, queue `sync` (no worker needed). Shared with the working environment: the db/redis/ES servers, Reverb and the S3 storage (own bucket `social-avatars-e2e`). Playwright scenarios are in `../social-frontend`.

### PHP image (`deploy/docker/app`)
- `php:8.5-fpm-trixie`; extensions pdo_pgsql, zip, calendar, sockets, pcntl, gd, redis, xdebug, amqp; Composer 2; `WORKDIR /social`. There is no Node in the image.
- `USER` is not set: `exec` runs as root.
- `php.ini`: `memory_limit = 512M`, `xdebug.mode = debug`, `start_with_request = yes`, client port 9000. That is why the CLI needs `XDEBUG_MODE=off`. In `queue`, `reverb`, `app-e2e` it is already off.

### Optional ELK extensions
`deploy/docker/extensions/{apm-server,app-search,curator,logspout}` are stubs with their own `*-compose.yml`. The main compose file does not use them. All four refer to the `elk` network and `extensions/…` paths that do not exist in the project: they will not work without edits (assumption). Do not treat them as a working part of the system.

## 3. Makefile

Safe, for frequent use:

| Target | What it runs | Service |
|---|---|---|
| `test` | `vendor/bin/phpunit`, `XDEBUG_MODE=off`; writes only to `social_test` / `messages_test` | app |
| `cs-check` | `php-cs-fixer check --diff --verbose` | app |
| `phpcs` | `vendor/bin/phpcs` (complexity ≤ 10, nesting ≤ 5) | app |
| `phpstan` | `phpstan analyse --memory-limit=1G` (level 9) | app |
| `lint` | `cs-check` → `phpcs` → `phpstan`; stops at the first error, all at once — `make -k lint` | app |
| `openapi-check` | exports the schema to `/tmp/openapi.json` of the container and runs `diff` against `docs/openapi.json` | app |
| `check` | `lint` → `test` → `openapi-check` | app |

Change project files (a regular part of the work):

| Target | What it runs | Service |
|---|---|---|
| `cs-fix` | `php-cs-fixer fix --verbose` over the whole repository | app |
| `openapi` | `scramble:export --fail-on-unknown` → `docs/openapi.json`; commit together with the API change | app |
| `composer-install` | `composer install --no-interaction --optimize-autoloader` | app |

Change data or the environment (run deliberately):

| Target | What it runs | Service |
|---|---|---|
| `test-db-install` | creates `social_test` if missing, `migrate --force`, recreates `messages_test`. Does not touch working data; repeat after adding migrations | db, app |
| `e2e-up` | creates `social_e2e` if missing, brings up `app-e2e` (`--no-build`), then `e2e-reset` | db, app-e2e |
| `e2e-reset` | `php artisan e2e:reset`: erases and refills the e2e data | app-e2e |
| `e2e-down` | stops and removes the `app-e2e` container; the DB remains | app-e2e |
| `db-install` | `migrate` + `db:seed` + `elasticsearch:createIndex` in the **working** database | app |
| `env-install` | `key:generate --force` (changes `APP_KEY` in `.env`), recreates `app`, restarts `web` | app, web |
| `compose-up` | `up -d --build --remove-orphans` | all except e2e |
| `kibana-data-view` | POST to the Kibana API: data view `logstash` ("Logs", `logstash-*`), `override: true`, 30 retries 5 s apart | kibana |
| `storage-permissions` | `chmod -R a+rwX storage bootstrap/cache` | app |
| `env-file` | copies `.env.example` to `.env` if it does not exist | host |
| `spa-dist-dir` | creates the SPA build directory | host |
| `project-install` | full installation, see section 8 | — |

Agents must not run without a direct request from the user: `project-install`, `db-install`, `env-install`, `compose-up`.

## 4. How to run commands

```bash
# all tests / filter / file / suite (Unit, Feature)
make test
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --filter=testName
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit tests/Feature/MessagesTest.php
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit --testsuite=Unit

# static analysis and style for individual paths
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpstan analyse --memory-limit=1G app/Services
docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/php-cs-fixer fix app/Services/Foo.php

# artisan (read) and composer
docker-compose exec -T -e XDEBUG_MODE=off app php artisan route:list
docker-compose exec -T -e XDEBUG_MODE=off app composer validate --strict

# new files — as the host uid, otherwise root will own them (assumption: the command was not tested)
docker-compose exec -T -u "$(id -u):$(id -g)" -e XDEBUG_MODE=off app php artisan make:migration name

# logs and state
docker-compose ps
docker-compose logs --tail=100 app queue reverb

# check the nginx configuration before a restart
docker-compose exec -T web nginx -t
```

- Migrations: `make test-db-install` applies them to the test DB. For the working database — `docker-compose exec app php artisan migrate` with the user's consent.
- Before running your own command with an overridden DB (`-e DB_DATABASE=…`), make sure the override works: `… app php artisan tinker --execute='echo DB::connection()->getDatabaseName();'`. A config cache would cancel it, so do not run `config:cache` locally.
- Not allowed on the host: `php`, `composer`, `vendor/bin/*`, `artisan`, `phpunit`.
- Not allowed: `docker-compose down -v`, deleting volumes, `prune` — this loses the working database.

What to restart after changes:

| Changed | Action |
|---|---|
| PHP code for HTTP | nothing |
| PHP code of jobs, events, their dependencies | `docker-compose restart queue reverb` |
| `.env` | `docker-compose up -d app queue reverb` — recreation is needed, `restart` will not reread the variables |
| nginx config | `docker-compose restart web` (`reload` may not see the replacement of an individually mounted file) |
| Logstash pipeline or template | `docker-compose restart logstash` |
| PHP Dockerfile | `docker-compose build app`, then `up -d app queue reverb` |

## 5. CI/CD (GitHub Actions)

There is no deployment. There are no `pull_request` events: checks run on push to any branch, the user merges branches into `master` locally (`docs/superpowers/specs/2026-12-26-ci-design.md`).

| Workflow | Triggers | Job | Contents |
|---|---|---|---|
| `ci.yml` | push to any branch, manual | `lint` (10 min) | `composer validate --strict`, php-cs-fixer, phpcs, phpstan. Linters run even if the previous one failed |
| | | `tests` (15 min) | services `postgres:19` and Elasticsearch 9.6.0; `.env` from `.env.example`, `key:generate`, `migrate`, `elasticsearch:createIndex`, phpunit, comparison of `docs/openapi.json` |
| `audit.yml` | push that changes `composer.lock`, Monday 06:00 UTC, manual | `composer` (5 min) | `composer audit --locked --abandoned=report` |

- Shared setup: `.github/actions/setup/action.yml` — `setup-php` 8.5, Composer cache, `composer install`. CI does not use docker-compose and `deploy/docker/app/Dockerfile`: add a new PHP extension in both places (and to `ext-*` in `composer.json`).
- The PostgreSQL and Elasticsearch versions are written both in compose/Dockerfile and in `ci.yml` — change them together.
- There is no Redis, RabbitMQ or Logstash in CI: `phpunit.xml` sets cache and sessions to `array`, queue to `sync`, log and broadcast to `null`. A test with real Redis or RabbitMQ will fail in CI.
- The OpenAPI comparison is in `tests` because Scramble reads column types from the DB after migrations. Locally it also depends on the state of the working database.
- A new variable needed by tests must be in `.env.example`: CI creates `.env` from it.

## 6. deploy/ and nginx

`deploy/` contains only `deploy/docker/` — the configuration of the local environment. The repository has no scripts, manifests or description of a production deployment; the certificate is self-signed, `display_errors = On`, Xdebug is in the image — not ready for production.

```
deploy/docker/
  app/            Dockerfile, php.ini
  nginx/          entrypoint.sh, nginx.conf, site.conf, hosts, snippets/{common,spa,reverb,security-headers}.conf
  elasticsearch/  Dockerfile, config/elasticsearch.yml, nodes/ (old data, 81 MB, not in git)
  logstash/       Dockerfile, config/logstash.yml, pipeline/logstash.conf, templates/logstash.json
  kibana/         Dockerfile, config/kibana.yml
  extensions/     unused stubs
```

nginx:
- `entrypoint.sh` issues a self-signed certificate for 1 day on every start, so `curl` needs `-k`.
- Port 80 (host 8081) → 301 to https. There are two servers on 443: `social.local` (default, upstream `app:9000`) and `e2e.social.local` (`app-e2e:9000`).
- Upstreams are set through variables with `resolver 127.0.0.11`: nginx starts while `app-e2e` and `reverb` are stopped, only their addresses return 502.
- `client_max_body_size 5M`; for Reverb `REVERB_MAX_REQUEST_SIZE` is 1000000.
- `add_header` inside a `location` cancels inherited headers: include `security-headers.conf` again there.

Routing (`snippets/spa.conf`):

| Path | Where |
|---|---|
| `/api…`, `/broadcasting…`, `/docs/api`, `/docs/api.json` | Laravel, `/social/public/index.php` |
| `/app/` | Reverb (WebSocket), `reverb:8080` |
| `/storage/images/avatars/` | the S3 bucket, GET and HEAD only |
| `/images/` | files from `/social/public`, cache 1 day |
| `/assets/` | SPA build, `immutable` for a year |
| `/profile/view`, `/dialog` | 301 to the new addresses |
| everything else | `/spa` → `index.html` (`no-cache`) |

A new backend route outside `/api` and `/broadcasting` will not reach Laravel without editing `spa.conf`: nginx will serve the SPA.

The SPA is built in `../social-frontend` (`make build`) and is visible without restarting nginx. Do not delete the `dist` directory: the mount will break until `restart web`. The frontend copies the API schema from `docs/openapi.json` of this repository.

## 7. Logs

Laravel → channel `logstash` (`config/logging.php`) → `App\Utils\Logstash\Logger` → TCP `LOGSTASH_HOST:LOGSTASH_PORT`, one JSON line per record (`LogstashFormatter`) → `pipeline/logstash.conf` (input tcp 5000, `json_lines`, no filters) → Elasticsearch, indices `logstash-YYYY.MM.dd` → Kibana, data view "Logs".

- `LOG_CHANNEL` selects the channel; if the variable is missing — `stack` → `daily` (`storage/logs/laravel.log`, 14 days).
- **Logstash unavailable:** `FallbackGroupHandler` writes the record to `storage/logs/logstash-fallback-YYYY-MM-DD.log` (14 days, permissions 0666). The application does not crash. There is no automatic resend to Elasticsearch.
- Connection and write timeouts are 2 s each: while Logstash is unavailable, logging may slow down a request (assumption).
- The `context` and `extra` fields have the type `flattened` (`templates/logstash.json`): records with different types of the same key are not rejected.
- There is no rotation of the `logstash-*` indices: neither ILM nor curator is configured in the main compose file.
- Logstash accepts only TCP, although 5000/udp is published too.
- The logger behavior is pinned by the test `tests/Unit/Utils/Logstash/LoggerTest.php`.
- Where to look: Kibana `http://localhost:5601/app/discover` (for example, `level: ERROR`), then the fallback file. Process starts and crashes — `docker-compose logs <service>`; nginx errors — `/var/log/nginx/error.log` in `web`.
- There is no APM and there are no metrics.

## 8. Installation from scratch

1. Clone `social` and `social-frontend` into the same parent directory.
2. `make project-install`: `env-file` → `spa-dist-dir` → `compose-up` → `composer-install` → `env-install` → `db-install` → `storage-permissions` → `kibana-data-view`.
3. Add `127.0.0.1 social.local` to `/etc/hosts` of the host.
4. In `social-frontend`: `make install`, `make build`.
5. Open `https://social.local`.
6. Separately for tests: `make test-db-install`, then `make test`. This is not part of `project-install`.

Specifics:
- `db:seed` creates 50 users with avatars from the internet (`UserFactory::withAvatar()`, provider `PicsumImage`): network access is needed.
- `queue` and `reverb` start in `compose-up`, before `vendor/` appears, and restart in a loop until `composer-install` finishes (assumption).
- After generating the key, `env-install` recreates only `app`; `queue` and `reverb` keep the `APP_KEY` from the template until `docker-compose up -d queue reverb` after installation.

## 9. Environment variables (.env.example, names only)

| Group | Variables |
|---|---|
| Application | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` |
| Logs | `LOG_CHANNEL`, `LOGSTASH_HOST`, `LOGSTASH_PORT` |
| PostgreSQL | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (the last three create the DB in the `db` service) |
| Cache and sessions | `CACHE_DRIVER`, `SESSION_DOMAIN`, `SESSION_DRIVER`, `SESSION_LIFETIME` |
| Queue | `QUEUE_CONNECTION`, `QUEUE_FAILED_DRIVER`, `RABBITMQ_QUEUE`, `RABBITMQ_HOST`, `RABBITMQ_PORT`, `RABBITMQ_USER`, `RABBITMQ_PASSWORD`, `RABBITMQ_VHOST` |
| Redis | `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` |
| Mail | `MAIL_DRIVER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` |
| Broadcast | `BROADCAST_CONNECTION`, `REVERB_APP_ID`, `REVERB_APP_KEY` (public, equal to the frontend's `VITE_REVERB_APP_KEY`), `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` |
| Search | `ELASTICSEARCH_HOST` |
| Files | `FILESYSTEM_DRIVER`, `AWS_*`, `S3_ADMIN_*` |
| Debugging | `DOCKER_XDEBUG_REMOTE_HOST` (passed to `app` as `XDEBUG_REMOTE_HOST`) |

Used but missing from `.env.example` (they have default values): `ELASTICSEARCH_MESSAGES_INDEX`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_SESSION_DB`, `SPA_DIST` (compose and Makefile).

## 10. Risks and pitfalls

- **Files owned by root.** Commands in `app` run as root. Currently root owns `.phpunit.result.cache`, `bootstrap/cache/{packages,services}.php`, `public/storage`, `storage/app` and the fallback log. Such files may not be editable from the host; fix them through the container, not through `sudo`.
- **Storage permissions.** php-fpm and the worker run as different users. On `Permission denied` — `make storage-permissions`.
- **Worktree.** Do not run `make` and `docker-compose` in `.worktrees/*`: the compose project name is taken from the directory, `exec` will not find the services, and `up` will collide with the fixed `container_name` values and ports. Containers see the code of the main working tree, so `make test` there will not check the worktree branch.
- **`elasticsearch:createIndex` deletes the index** and refills it from the DB. It is not "create if missing".
- **`e2e:reset`** is protected by a configuration check and will refuse to work outside `app-e2e`; `migrate:fresh` has no such protection.
- **Tests** with a wrong DB or index fail before the first query (`tests/TestCase.php`). Do not bypass the check. In `phpunit.xml` use `<server>`, not `<env>`: the container passes `.env` through `$_SERVER`.
- **Occupied host ports:** 443, 8081, 8082, 5433, 6379, 5672, 15672, 9200, 9300, 5000, 9600, 5601. PostgreSQL from the host — 5433, inside the network — `db:5432`.
- **Open ports.** db, redis, rabbitmq, web, app listen on all host interfaces; Redis is started without a password in the command, security is disabled in Elasticsearch (but it is bound to 127.0.0.1).
- **8082:8080 on `app`** looks like a legacy leftover: the image runs only php-fpm on 9000 (assumption).
- **Floating tags** `redis:latest`, `rabbitmq:management`, `nginx:stable`: the version may change on a new pull.
- **`SPA_DIST` in `.env`** will be read by compose, but not by the `spa-dist-dir` target: it takes the variable only from the shell environment.
- **Long operations:** `project-install`, `compose-up` (build with pecl), `db-install` (downloading avatars), `kibana-data-view` (pauses up to 2.5 min), the first ELK start. Tests are fast: about 5 s according to a note in `docs/react-migration.md`.
- **`docs/react-migration.md`** describes intermediate states in places (port 8444, the old interface). In case of a discrepancy, trust `docker-compose.yml` and `deploy/`.
