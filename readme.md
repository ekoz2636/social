Social: ubuntu, nginx, postgres 19, php 8.5, elk, redis, laravel 13, git
===

### Installation
1. Clone project
2. `make project-install`
3. add `127.0.0.1 social.local` into `/etc/hosts`
4. clone the `social-frontend` repository into the same parent directory, then run `make install` and `make build` in it
5. check `https://social.local`: nginx serves the React build from `../social-frontend/dist`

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

### API schema
`docs/openapi.json` is generated from the code (Scramble), commit it together with API changes. Browse it at `https://social.local/docs/api`.
- `make openapi`: regenerate the schema
- `make openapi-check`: fail if the schema is out of date
- `make check`: lint, tests and the schema check
