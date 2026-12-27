SHELL = /bin/sh

env-file:
	@test -f .env || cp .env.example .env

# nginx serves this directory; if Docker creates it, it belongs to root and the frontend cannot be built
spa-dist-dir:
	@mkdir -p "$${SPA_DIST:-../social-frontend/dist}"

compose-up:
	@docker-compose up -d --build --remove-orphans

composer-install:
	@docker-compose exec app composer install --no-interaction --optimize-autoloader

env-install:
	@docker-compose exec app php artisan key:generate --force
	@docker-compose up -d --no-deps app
	@docker-compose restart web

db-install:
	@docker-compose exec app bash -c "php artisan migrate && php artisan db:seed && php artisan elasticsearch:createIndex"

test-db-install:
	@docker-compose exec -T db sh -c 'psql -U "$$POSTGRES_USER" -d postgres -Atc "select 1 from pg_database where datname = '"'social_test'"'" | grep -q 1 || createdb -U "$$POSTGRES_USER" social_test'
	@docker-compose exec -T -e DB_DATABASE=social_test -e ELASTICSEARCH_MESSAGES_INDEX=messages_test app sh -c "php artisan migrate --force && php artisan elasticsearch:createIndex"

test:
	@docker-compose exec -T -e XDEBUG_MODE=off app vendor/bin/phpunit

e2e-up:
	@docker-compose exec -T db sh -c 'psql -U "$$POSTGRES_USER" -d postgres -Atc "select 1 from pg_database where datname = '"'social_e2e'"'" | grep -q 1 || createdb -U "$$POSTGRES_USER" social_e2e'
	@docker-compose --profile e2e up -d --no-build app-e2e
	@$(MAKE) --no-print-directory e2e-reset

e2e-reset:
	@docker-compose --profile e2e exec -T app-e2e php artisan e2e:reset

e2e-down:
	@docker-compose --profile e2e rm -sf app-e2e

openapi:
	@docker-compose exec -T -e XDEBUG_MODE=off app php artisan scramble:export --fail-on-unknown

openapi-check:
	@docker-compose exec -T -e XDEBUG_MODE=off app sh -c 'php artisan scramble:export --fail-on-unknown --path=/tmp/openapi.json && diff -u docs/openapi.json /tmp/openapi.json' \
		|| { echo "docs/openapi.json is out of date, run: make openapi"; exit 1; }

# the logs become available in Kibana: Discover
kibana-data-view:
	@docker-compose exec -T kibana curl -sS --fail-with-body --retry 30 --retry-delay 5 --retry-all-errors -o /dev/null \
		-X POST http://localhost:5601/api/data_views/data_view -H 'kbn-xsrf: true' -H 'Content-Type: application/json' \
		-d '{"override": true, "data_view": {"id": "logstash", "name": "Logs", "title": "logstash-*", "timeFieldName": "@timestamp"}}'

storage-link:
	@docker-compose exec app bash -c "php artisan storage:link"

create-avatars-dir:
	@docker-compose exec app bash -c "mkdir storage/app/public/images/avatars -p"

storage-permissions:
	@docker-compose exec app bash -c "chmod -R a+rwX storage bootstrap/cache"

phpstan:
	@docker-compose exec app vendor/bin/phpstan analyse --memory-limit=1G

cs-fix:
	@docker-compose exec app vendor/bin/php-cs-fixer fix --verbose

cs-check:
	@docker-compose exec app vendor/bin/php-cs-fixer check --diff --verbose

phpcs:
	@docker-compose exec app vendor/bin/phpcs

lint: cs-check phpcs phpstan

check: lint test openapi-check

project-install: env-file spa-dist-dir compose-up composer-install env-install storage-link create-avatars-dir db-install storage-permissions kibana-data-view
	@echo "Project was successfully installed."
