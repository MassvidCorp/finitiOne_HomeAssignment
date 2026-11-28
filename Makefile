.PHONY: install up down build ps logs sh fresh test test-frontend lint smoke logs-vendor sql

DC   := docker compose
APP  := $(DC) exec app
SQL  := $(DC) exec sqlserver bash -c '/opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P "$$MSSQL_SA_PASSWORD" -C'

install:       ## first run: build the PHP image, install dependencies, create the app key
	$(DC) build app
	$(DC) run --rm --no-deps app composer install --no-interaction
	$(DC) run --rm --no-deps frontend npm install
	grep -q '^APP_KEY=base64:' backend/.env || $(DC) run --rm --no-deps app php artisan key:generate --no-interaction

up:            ## start every service
	$(DC) up -d --wait

down:          ## stop every service (keeps the database volume)
	$(DC) down

build:         ## rebuild the PHP image
	$(DC) build app

ps:
	$(DC) ps -a

logs:
	$(DC) logs -f --tail=100

sh:            ## shell in the app container
	$(APP) bash

fresh:         ## rebuild the schema, seed, then rebuild the cache from the new rows
	$(APP) php artisan migrate:fresh --seed --force
	$(APP) php artisan cache:clear
	$(APP) php artisan catalog:warm

test:          ## backend test suite against marketplace_test
	$(APP) php artisan test

lint:          ## style + static analysis, backend and frontend
	$(APP) vendor/bin/pint --test
	$(APP) vendor/bin/phpstan analyse --no-progress
	$(DC) exec frontend npm run -s lint
	$(DC) exec frontend npm run -s typecheck

test-frontend: ## frontend tests, single run
	$(DC) exec frontend npx vitest run

smoke:         ## end-to-end check on the running stack: sign in, quote, order, vendor log lines
	bash scripts/smoke.sh

logs-vendor:   ## follow the simulated vendor notifications
	$(APP) bash -c 'tail -n 50 -F storage/logs/laravel.log | grep --line-buffered vendor.notified'

sql:           ## interactive sqlcmd
	$(SQL)
