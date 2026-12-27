Social: ubuntu, nginx, postgres 19, php 8.5, elk, redis, laravel 13, git
===

### Installation
1. clone this repository and `social-frontend` (React) into the same parent directory
2. `make project-install`
3. add `127.0.0.1 social.local` into `/etc/hosts`
4. in `social-frontend`: `make install`, then `make build`
5. check `https://social.local`: nginx serves the build from `../social-frontend/dist` and passes `/api` to Laravel

### Code quality
- `make lint` runs all the checks below
- `make cs-check` / `make cs-fix`: PHP-CS-Fixer, code style (`.php-cs-fixer.php`)
- `make phpcs`: PHP_CodeSniffer, cyclomatic complexity (max 10) and nesting level (max 5) only (`phpcs.xml`)
- `make phpstan`: PHPStan level 9 with Larastan (`phpstan.neon`)
- GitHub Actions runs these checks, the tests and `openapi-check` on every push to any branch (`.github/workflows/ci.yml`)

### Tests
Tests use a separate database (`social_test`) and Elasticsearch index (`messages_test`), the working data is not touched.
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
