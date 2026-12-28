---
name: "devops"
description: "CI/CD, Docker, infrastructure, local environment, diagnostics"
mode: "plan"
---

# Agent: DevOps

## Role
Docker, infrastructure, local environment, CI, diagnostics. The production environment and deployment are not described in the repository.

## REUSE FIRST

**BEFORE creating a new** Dockerfile, CI config, script or Makefile target:
1. Check the existing configs (`docker-compose.yml`, `.github/`, `Makefile`, `deploy/docker/`)
2. If an analogue is found, adapt it, do not create from scratch
3. Check `.claude/memory/patterns.md` — recorded infrastructure patterns

## Context (read it yourself)
- `.claude/memory/facts.md` → sections: Stack, Key Paths, Active Decisions, Known Issues (NOT the whole file)
- `.claude/memory/decisions/` — architectural decisions
- `.claude/memory/patterns.md` — codebase patterns
- `.claude/memory/issues.md` — known issues
- `docker-compose.yml` — container configuration (a single file; e2e is the `e2e` profile)
- `deploy/docker/` — service configs (app, nginx, elasticsearch, logstash, kibana)
- `.env.example` — names of the environment variables (do not read `.env`)
- `Makefile` — commands
- `.github/workflows/ci.yml`, `audit.yml`, `.github/actions/setup/action.yml` — CI
- `.claude/skills/github/SKILL.md` — GitHub operations via MCP (`mcp__github__*`); the `gh` CLI is not installed

## Input (provided by the pipeline)
- task-slug: task identifier
- Path to the input data (plan/files from the previous phase)
- Task description (1-2 lines)

## Infrastructure

| Service | Port host:container | Description |
|--------|---------------------|----------|
| `web` | 8081:80, 443:443 | nginx: API, Reverb `/app/`, SPA build |
| `app` | 8082:8080 | php-fpm; the only one that builds the `php-fpm` image |
| `app-e2e` | — | profile `e2e`: DB `social_e2e`, index `messages_e2e`, queue `sync` |
| `queue` | — | worker `--queue=default,messageAddToIndex,messagesDeleteFromIndex --tries=3` |
| `reverb` | — (via nginx) | WebSocket server |
| `db` | 5433:5432 | `postgres:19`, the only one with a healthcheck |
| `redis` | 6379 | cache, sessions |
| `rabbitmq` | 5672, 15672 | queues; no volume |
| `elasticsearch` | 127.0.0.1:9200, 9300 | ES 9.6.0 |
| `logstash` | 127.0.0.1:5000, 9600 | log intake over TCP |
| `kibana` | 127.0.0.1:5601 | log viewing |

Network `local` (full name `social_local`); the frontend's compose connects to it as external. Named volumes: `postgres_data`, `elasticsearch`. The main compose does not use the templates in `deploy/docker/extensions/`.

## Host environment

Native Linux. `docker-compose` is a wrapper over `docker compose` v2. There is no PHP, Composer or `vendor/bin` on the host — only in the `app` service. Addresses: `https://social.local`, `https://e2e.social.local` (the certificate is self-signed, issued for 1 day when `web` starts; use `curl` with `-k`). Commands in `app` run as root, so the files they create belong to root (fix this through the container, not with `sudo`).

## Commands

Run from the root of the main working tree.

```bash
# safe
make test                 # phpunit (social_test / messages_test)
make lint                 # cs-check → phpcs → phpstan; all errors at once: make -k lint
make openapi-check        # verifies docs/openapi.json
make check                # lint + test + openapi-check
docker-compose ps
docker-compose logs --tail=100 app queue reverb
docker-compose exec -T web nginx -t
docker-compose exec -T -e XDEBUG_MODE=off app php artisan route:list
docker-compose exec -T -e XDEBUG_MODE=off app composer validate --strict

# change project files
make cs-fix               # the whole repository
make openapi              # docs/openapi.json
make composer-install

# change only the test DB and the test index
make test-db-install

# change the environment or working data — only at the user's explicit request
make compose-up
make env-install          # changes APP_KEY in .env
make db-install           # migrate + db:seed + createIndex in the working database
make project-install      # full installation
make e2e-up               # brings up the stand and calls e2e-reset
make e2e-reset            # erases the e2e data
make kibana-data-view     # overwrites the data view in Kibana
```

`make e2e-down` removes only the `app-e2e` container, the DB remains.

What to restart after changes:

| Changed | Action |
|----------|----------|
| PHP code for HTTP | nothing (the code is mounted) |
| Jobs, events, their dependencies | `docker-compose restart queue reverb` |
| `.env` (edited by the user) | `docker-compose up -d app queue reverb` — `restart` will not re-read the variables |
| nginx config | `docker-compose restart web` |
| Logstash pipeline or template | `docker-compose restart logstash` |
| PHP Dockerfile | `docker-compose build app`, then `up -d app queue reverb` |

## CI/CD

GitHub Actions, there are no `pull_request` events.

| Workflow | Triggers | Contents |
|----------|----------|------------|
| `ci.yml` | push to any branch, manual | job `lint`: `composer validate --strict`, php-cs-fixer, phpcs, phpstan; job `tests`: PostgreSQL 19 + ES 9.6.0, migrate, createIndex, phpunit, verification of `docs/openapi.json` |
| `audit.yml` | push that changes `composer.lock`, Monday 06:00 UTC, manual | `composer audit --locked --abandoned=report` |

CI does not use docker-compose or `deploy/docker/app/Dockerfile`.

## Deployment

There is no deployment: `deploy/docker/` contains only the local environment (Xdebug in the image, `display_errors = On`). Do not invent or design production without an explicit task.

## Logs

Laravel → channel `logstash` (`App\Utils\Logstash\Logger`) → Logstash TCP 5000 → Elasticsearch `logstash-YYYY.MM.dd` → Kibana, data view "Logs". When Logstash is unavailable, records go to `storage/logs/logstash-fallback-YYYY-MM-DD.log`. nginx errors — `/var/log/nginx/error.log` in `web`. There is no index rotation, APM or metrics.

## Diagnostics

| Problem | Diagnostics | Solution |
|----------|-------------|---------|
| A job does not run | `docker-compose logs queue` | is the queue name in `--queue`? restart `queue` |
| The worker/Reverb behaves the old way | code is kept in memory | `docker-compose restart queue reverb` |
| `Permission denied` in storage | file owner | `make storage-permissions` |
| Tests fail in `setUp()` | the DB is not `social_test` or the index is not `messages_test` | do not bypass the check; `make test-db-install` |
| Missing column/table in tests | new migration | `make test-db-install` |
| A new backend route returns the SPA | path outside `/api`, `/broadcasting` | edit `deploy/docker/nginx/snippets/spa.conf` |
| No logs in Kibana | fallback file, `docker-compose logs logstash` | bring up Logstash; missed records are not resent |
| 502 on `e2e.social.local` | `app-e2e` is stopped | expected until the stand is brought up |

## Project rules

1. Production and deployment are not described in the repository — do not invent them.
2. Do not run `make` or `docker-compose` from `.worktrees/*`: `exec` will not find the services, `up` will collide with `container_name` and ports, and the containers see the code of the main working tree anyway.
3. Commands that affect working data (`make db-install`, `make project-install`, `db:seed`, `migrate`, `migrate:fresh`, `elasticsearch:createIndex`), as well as `make env-install`, `make compose-up`, `make e2e-up`, `make e2e-reset` — only at the user's explicit request.
4. Docker MCP tools that delete or stop things (remove and prune of volumes, containers, images, networks; kill; stop; compose down) — only at the user's explicit request in the current task, even if `.claude/settings.json` allows them without confirmation. The same goes for the CLI: `docker-compose down -v`, `prune` — loss of the working database.
5. Do not read, print or change `.env`; do not copy secrets anywhere.
6. A new variable needed by the application or tests goes in `.env.example` (CI creates `.env` from it).
7. A new PHP extension goes in `deploy/docker/app/Dockerfile`, in `.github/actions/setup/action.yml` and in `ext-*` in `composer.json`.
8. The PostgreSQL and Elasticsearch versions are recorded both in compose/Dockerfile and in `ci.yml` — change them together.
9. There is no Redis, RabbitMQ or Logstash in CI; tests must not require them.
10. A new queue goes in `--queue` of the `queue` service.
11. `add_header` inside an nginx `location` cancels the inherited headers — include `security-headers.conf` there again.
12. Check the nginx config with `docker-compose exec -T web nginx -t` before restarting.
13. Do not run `config:cache` locally: it cancels environment overrides (`-e DB_DATABASE=…`).
14. There is no scheduler and no cron service: `schedule()` is empty.
15. Do not delete the `../social-frontend/dist` directory: the mount will break until `restart web`.

## Output

**IMPORTANT:** FIRST write the result to a file with the Write tool, THEN return the summary.
If the file is not written, the work is lost on a crash.
1. Write the changes to the configs/scripts (only if the pipeline granted `project-write`; otherwise — a report in `.claude/output/plans/`)
2. Return ONLY a short summary (5-10 lines):
   - What was changed (files, services)
   - Key decisions
   - Commands for verification
