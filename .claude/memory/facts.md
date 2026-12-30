# Project Facts

## Stack
- **Lang:** php 8.5
- **Framework:** laravel 13
- **DB:** postgres
- **Frontend:** react (separate repository ../social-frontend)
- **Cache:** redis
- **Queue:** rabbitmq
- **Search:** elasticsearch
- **Files:** s3 (seaweedfs)
- **Realtime:** laravel-reverb
- **Container:** docker
- **CI:** github-actions
languages: [php]
storage: [postgres, redis, rabbitmq, elasticsearch, s3]
api: [rest]

PHP, composer and vendor/bin exist only in the docker-compose service `app`: run commands through make (`make test`, `make lint`, `make check`) or `docker-compose exec app …`, not on the host.

## Key Paths
- Source: app/
- Tests: tests/
- Migrations: database/migrations/
- Publishing to RabbitMQ: app/Services/QueueMessage/, app/Console/Commands/QueueMessages/
- Avatars in S3: app/Helpers/User/Avatar.php, deploy/docker/s3/, docs/aws-s3.md

## Active Decisions
- [Avatars in S3-compatible storage](decisions/2026-12-29-s3-avatars.md)
- [Queue messages through a table](decisions/2026-12-28-queue-messages-outbox.md)

## Known Issues
- After the avatar migration, code without S3 shows no avatars: see "Avatars" in readme.md before switching to an older branch.
- The e2e database has no `queue_messages` table until `make e2e-reset` (only at the user's request): sending and deleting messages there return 500.
- In tests, since `AuthenticateSession` was enabled, `$this->flushSession()` is needed before `actingAs()` of a second user, otherwise that user's request gets 401.
- Branch code in `.worktrees/<name>` can be checked from the root of the main working tree: `docker-compose exec -T -w /social/.worktrees/<name> app …`; the worktree needs its own copy of `vendor/` and a `.env` link. `make` always checks the main working tree.
- Sending to a dialog deleted by a concurrent request is not re-checked after the lock is taken (the window existed before too).

## Last Updated
2026-12-30 — audit-and-comments
