DOCKER_COMPOSE = docker compose
PHP = $(DOCKER_COMPOSE) exec app php
COMPOSER = $(DOCKER_COMPOSE) exec app composer

.PHONY: up down logs install migrate consume test lint console

up:
	$(DOCKER_COMPOSE) up -d --build

down:
	$(DOCKER_COMPOSE) down

logs:
	$(DOCKER_COMPOSE) logs -f --tail=100

install:
	$(COMPOSER) install --prefer-dist --no-interaction

migrate:
	$(PHP) bin/console doctrine:migrations:migrate --no-interaction

consume:
	$(PHP) bin/console messenger:consume async -vv --time-limit=3600

test:
	$(PHP) vendor/bin/phpunit

lint:
	$(COMPOSER) lint
	$(PHP) bin/console lint:container

console:
	$(PHP) bin/console
