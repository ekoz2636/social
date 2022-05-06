SHELL = /bin/sh

compose-up:
	@docker-compose up -d --build --remove-orphans

composer-install:
	@docker-compose exec app composer install --no-interaction --optimize-autoloader

env-install:
	@docker-compose exec app bash -c "cp .env.example .env && php artisan key:generate && php artisan config:cache"

db-install:
	@docker-compose exec app bash -c "php artisan migrate && php artisan db:seed && php artisan elasticsearch:createIndex 'App\Message'"

storage-link:
	@docker-compose exec app bash -c "php artisan storage:link"

create-avatars-dir:
	@docker-compose exec app bash -c "mkdir storage/app/public/images/avatars -p"

npm-install:
	@docker-compose exec app bash -c "npm install"

npm-build:
	@docker-compose exec app bash -c "npm run prod"

project-install: compose-up composer-install env-install storage-link create-avatars-dir db-install npm-install npm-build
	@echo "Project was successfully installed."
