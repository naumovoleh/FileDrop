.DEFAULT_GOAL := help
.PHONY: help setup up down restart logs status test test-integration lint shell cleanup publish

help:
	@echo make help - Show this command list
	@echo make setup - Build and start FileDrop from a clean checkout
	@echo make up - Start FileDrop using the existing image
	@echo make down - Stop FileDrop and keep the data volumes
	@echo make restart - Restart the four long-running services
	@echo make logs - Follow recent service logs until Ctrl+C
	@echo make status - Show all services including setup jobs
	@echo make test - Run the default PHPUnit suite
	@echo make test-integration - Run the RabbitMQ integration suite
	@echo make lint - Check PHP style without changing files
	@echo make shell - Open a shell in the running PHP container
	@echo make cleanup - Remove expired files and retry pending deletions
	@echo make publish - Send pending deletion requests to RabbitMQ

setup:
	docker compose up -d --build

up:
	docker compose up -d

down:
	docker compose down

restart:
	docker compose restart --no-deps mysql rabbitmq php scheduler

logs:
	docker compose logs --follow --tail 100

status:
	docker compose ps -a

test:
	docker compose run --rm php php artisan test

test-integration:
	docker compose run --rm php php artisan test tests/Integration

lint:
	docker compose run --rm php vendor/bin/pint --test

shell:
	docker compose exec --user www-data php sh

cleanup:
	docker compose exec --user www-data php php artisan documents:cleanup

publish:
	docker compose exec --user www-data php php artisan notifications:publish
