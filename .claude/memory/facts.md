# Project Facts

## Stack
- **Lang:** php 8.5
- **Framework:** laravel 13
- **DB:** postgres
- **Frontend:** react (отдельный репозиторий ../social-frontend)
- **Cache:** redis
- **Queue:** rabbitmq
- **Search:** elasticsearch
- **Realtime:** laravel-reverb
- **Container:** docker
- **CI:** github-actions
languages: [php]
storage: [postgres, redis, rabbitmq, elasticsearch]
api: [rest]

PHP, composer и vendor/bin есть только в docker-compose сервисе `app`: команды запускать через make (`make test`, `make lint`, `make check`) или `docker-compose exec app …`, не на хосте.

## Key Paths
- Source: app/
- Tests: tests/
- Migrations: database/migrations/

## Active Decisions
—

## Known Issues
- В тестах после включения `AuthenticateSession` перед `actingAs()` второго пользователя нужен `$this->flushSession()`, иначе его запрос получит 401.
- Проверять код ветки из `.worktrees/<имя>` можно из корня основного дерева: `docker-compose exec -T -w /social/.worktrees/<имя> app …`; в worktree нужна своя копия `vendor/` и ссылка `.env`. `make` всегда проверяет основное дерево.
- Отправка в диалог, удалённый параллельным запросом, после блокировки не перепроверяется (окно было и раньше).

## Last Updated
2026-12-28 — fix-suspected-defects
