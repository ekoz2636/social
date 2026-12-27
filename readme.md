Social: ubuntu, nginx, postgres 19, php 8.5, elk, redis, laravel 13, git
===

### Installation
1. Clone project
2. `make project-install`
3. add `127.0.0.1 social.local` into `/etc/hosts`
4. check `https://social.local`

### Code quality
- `make lint` runs all the checks below
- `make cs-check` / `make cs-fix`: PHP-CS-Fixer, code style (`.php-cs-fixer.php`)
- `make phpcs`: PHP_CodeSniffer, cyclomatic complexity (max 10) and nesting level (max 5) only (`phpcs.xml`)
- `make phpstan`: PHPStan level 9 with Larastan (`phpstan.neon`)
- GitHub Actions runs these checks and the tests on every push to any branch (`.github/workflows/ci.yml`)
