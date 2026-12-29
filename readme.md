Social: ubuntu, nginx, postgres 19, php 8.5, elk, redis, S3 (SeaweedFS), laravel 13, git
===

### Installation
1. clone this repository and `social-frontend` (React) into the same parent directory
2. `make project-install`
3. add `127.0.0.1 social.local` into `/etc/hosts`
4. in `social-frontend`: `make install`, then `make build`
5. check `https://social.local`: nginx serves the build from `../social-frontend/dist` and passes `/api` to Laravel

### Avatars
Avatars are kept in SeaweedFS and used through the S3 API. The service `s3-init` creates the buckets when `app` starts. Docker Compose 2.23.1 or newer is needed. Moving to AWS: `docs/aws-s3.md`.

Updating a project installed before that:
1. copy the keys `AWS_*` and `S3_ADMIN_*` from `.env.example` to `.env` and set `FILESYSTEM_DRIVER=s3`; without the keys every docker-compose command stops with an error
2. `make compose-up`, then `make composer-install`
3. `docker-compose exec app php artisan avatars:upload`: copy the avatars used in the database into the bucket, safe to repeat, the local files are kept
4. `docker-compose exec app php artisan migrate`
5. `docker-compose restart web`

Before going back to the code without S3: `docker-compose exec app php artisan migrate:rollback --step=1` (check with `migrate:status` that `users_avatar_to_path` is the last one), then set `FILESYSTEM_DRIVER=public` and, on the old code, recreate `app` and restart `web`. Avatars uploaded after the update stay only in the bucket.

### Code quality
- `make lint` runs all the checks below
- `make cs-check` / `make cs-fix`: PHP-CS-Fixer, code style (`.php-cs-fixer.php`)
- `make phpcs`: PHP_CodeSniffer, cyclomatic complexity (max 10) and nesting level (max 5) only (`phpcs.xml`)
- `make phpstan`: PHPStan level 9 with Larastan (`phpstan.neon`)
- GitHub Actions runs these checks, the tests and `openapi-check` on every push to any branch (`.github/workflows/ci.yml`)

### Tests
Tests use a separate database (`social_test`), Elasticsearch index (`messages_test`) and S3 bucket (`social-avatars-test`), the working data is not touched.
- `make test-db-install`: create the database and the index, run once and after adding migrations
- `make test`: run all tests

### Logs
Laravel sends logs to Logstash, they are kept in the Elasticsearch indices `logstash-*`. Browse them in Kibana: `http://localhost:5601/app/discover`, data view "Logs", for example `level: ERROR`.
- `make kibana-data-view`: create the data view (a part of `make project-install`)
- while Logstash is unavailable, records are written to `storage/logs/logstash-fallback-*.log`

### API schema
`docs/openapi.json` is generated from the code (Scramble), commit it together with API changes. Browse it at `https://social.local/docs/api`.
- `make openapi`: regenerate the schema
- `make openapi-check`: fail if the schema is out of date
- `make check`: lint, tests and the schema check
