# social

[![CI](https://github.com/ekoz2636/social/actions/workflows/ci.yml/badge.svg)](https://github.com/ekoz2636/social/actions/workflows/ci.yml)

The API of a small social network: profiles with privacy settings, dialogs, private messages with full-text search and real-time delivery. The web client is a separate React application, [social-frontend](https://github.com/ekoz2636/social-frontend).

This is a personal project. It runs locally in Docker and has no production.

**Stack:** PHP 8.5, Laravel 13, PostgreSQL 19, RabbitMQ, Elasticsearch, Redis, Laravel Reverb, S3 API (SeaweedFS), Docker Compose, GitHub Actions.

## Architecture

```mermaid
flowchart LR
    browser[Browser] --> nginx
    nginx --> app[Laravel API]
    nginx --> reverb[Reverb, WebSocket]
    nginx --> s3[(S3 storage)]
    app --> pg[(PostgreSQL)]
    app --> redis[(Redis)]
    app -->|avatars| s3
    app -->|search| es[(Elasticsearch)]
    app -->|after commit| mq[[RabbitMQ]]
    scheduler[Scheduler] -->|retries| mq
    scheduler --> pg
    mq --> worker[Queue worker]
    worker -->|index| es
    worker -->|new message| reverb
```

nginx also serves the build of the React client. Logs go through Logstash to Elasticsearch and are read in Kibana.

## Key decisions

### A message is not lost when RabbitMQ is down
Jobs used to be published right after the commit. With the broker down, the message was saved, but the client got an error, and the search index and the receiver never heard of it.

Now the job is written to the `queue_messages` table in the same transaction as the data (a transactional outbox). It is published right after the commit, and a scheduled command retries what failed: 5 attempts, with pauses of 1, 2, 5 and 30 minutes.

The price is at-least-once delivery: consumers must tolerate duplicates.
Code: [`app/Services/QueueMessage`](app/Services/QueueMessage).

### No duplicate jobs in the queue table
A partial unique index in PostgreSQL covers the queue name and the hash of the job, but only for unfinished rows. The same job cannot wait twice, and it can be queued again once the first one is done.

### Parallel sends do not deadlock
Each participant has their own copy of a dialog, so sending a message changes two rows. They are always locked in the order of their ids. Without that, two people writing to each other at the same moment could block each other or create two copies of the dialog.
Code: [`SendService`](app/Services/Message/SendService.php).

### Avatars are stored through the S3 API
The database keeps a path, not a URL, so the storage can be changed by settings and a copy of the files. The old file is deleted only after the commit. SeaweedFS keeps the project free to run; the setup has not been tested on AWS itself.

### Tests use real services
More than 150 tests run against real PostgreSQL, Elasticsearch and S3 storage, each with its own test database, index and bucket. The tests refuse to start on the working ones. PHPStan runs at level 9 without a baseline.

## How it was built

I started the project in 2020 on Laravel and MongoDB. MongoDB did not suit the architecture and brought more problems than benefits, so in 2022 I moved to MySQL (Percona) and created this repository. That version already had private messages with search in Elasticsearch, jobs in RabbitMQ and a Vue interface. Everything before December 2026 was written without AI.

In December 2026 I worked on it with Claude Code:
- upgraded it to Laravel 13 and PHP 8.5;
- moved the database from MySQL to PostgreSQL;
- replaced the Vue interface with React and split the application into two repositories;
- moved avatars from the local disk to S3 storage;
- added the queue table, the row locks and most of the tests described above.

I set the requirements and made the design choices, for example to publish right after the commit instead of only by cron, which would delay the chat by up to a minute. Claude Code wrote code under the rules in [`CLAUDE.md`](CLAUDE.md), and CI checks every push.

## Installation
1. clone this repository and `social-frontend` (React) into the same parent directory
2. `make project-install`
3. add `127.0.0.1 social.local` into `/etc/hosts`
4. in `social-frontend`: `make install`, then `make build`
5. check `https://social.local`: nginx serves the build from `../social-frontend/dist` and passes `/api` to Laravel

## Avatar storage
Avatars are kept in SeaweedFS and used through the S3 API. The service `s3-init` creates the buckets when `app` starts. Docker Compose 2.23.1 or newer is needed. Moving to AWS: [`docs/aws-s3.md`](docs/aws-s3.md).

Updating a project installed before that:
1. copy the keys `AWS_*` and `S3_ADMIN_*` from `.env.example` to `.env` and set `FILESYSTEM_DRIVER=s3`; without the keys every docker-compose command stops with an error
2. `make compose-up`, then `make composer-install`
3. `docker-compose exec app php artisan avatars:upload`: copy the avatars used in the database into the bucket, safe to repeat, the local files are kept
4. `docker-compose exec app php artisan migrate`
5. `docker-compose restart web`

Before going back to the code without S3: `docker-compose exec app php artisan migrate:rollback --step=1` (check with `migrate:status` that `users_avatar_to_path` is the last one), then set `FILESYSTEM_DRIVER=public` and, on the old code, recreate `app` and restart `web`. Avatars uploaded after the update stay only in the bucket.

## Checks
- `make lint` runs all the checks below
- `make cs-check` / `make cs-fix`: PHP-CS-Fixer, code style (`.php-cs-fixer.php`)
- `make phpcs`: PHP_CodeSniffer, cyclomatic complexity (max 10) and nesting level (max 5) only (`phpcs.xml`)
- `make phpstan`: PHPStan level 9 with Larastan (`phpstan.neon`)
- GitHub Actions runs these checks, the tests and `openapi-check` on every push to any branch (`.github/workflows/ci.yml`)

## Tests
Tests use a separate database (`social_test`), Elasticsearch index (`messages_test`) and S3 bucket (`social-avatars-test`), the working data is not touched.
- `make test-db-install`: create the database and the index, run once and after adding migrations
- `make test`: run all tests

## Logs
Laravel sends logs to Logstash, they are kept in the Elasticsearch indices `logstash-*`. Browse them in Kibana: `http://localhost:5601/app/discover`, data view "Logs", for example `level: ERROR`.
- `make kibana-data-view`: create the data view (a part of `make project-install`)
- while Logstash is unavailable, records are written to `storage/logs/logstash-fallback-*.log`

## API schema
`docs/openapi.json` is generated from the code (Scramble), commit it together with API changes. Browse it at `https://social.local/docs/api`.
- `make openapi`: regenerate the schema
- `make openapi-check`: fail if the schema is out of date
- `make check`: lint, tests and the schema check
