.PHONY: install up down build ps logs sh fresh test test-frontend lint ai-check smoke logs-vendor sql

# Optional shortcuts for developing on macOS/Linux/WSL, with the source mounted. Running the app needs
# only `docker compose up` (README).
DC   := docker compose -f compose.yaml -f compose.dev.yaml
APP  := $(DC) exec app
SQL  := $(DC) exec sqlserver bash -c '/opt/mssql-tools18/bin/sqlcmd -S localhost -U sa -P "$$MSSQL_SA_PASSWORD" -C'

install:       ## first run: build the images, install dependencies on the host mount, create the app key
	$(DC) build
	test -f backend/.env || cp backend/.env.example backend/.env
	$(DC) run --rm --no-deps app composer install --no-interaction
	$(DC) run --rm --no-deps frontend npm install
	grep -q '^APP_KEY=base64:' backend/.env || $(DC) run --rm --no-deps app php artisan key:generate --no-interaction

up:            ## start every service
	$(DC) up -d --wait

down:          ## stop every service (keeps the database volume)
	$(DC) down

build:         ## rebuild the images
	$(DC) build

ps:
	$(DC) ps -a

logs:
	$(DC) logs -f --tail=100

sh:            ## shell in the app container
	$(APP) bash

fresh:         ## rebuild the schema, seed, then clear the cache
	$(APP) php artisan migrate:fresh --seed --force
	$(APP) php artisan cache:clear

test:          ## backend test suite against marketplace_test
	$(APP) php artisan test

lint:          ## style + static analysis, backend and frontend
	$(APP) vendor/bin/pint --test
	$(APP) vendor/bin/phpstan analyse --no-progress
	$(DC) exec frontend npm run -s lint
	$(DC) exec frontend npm run -s typecheck

test-frontend: ## frontend tests, single run
	$(DC) exec frontend npx vitest run

ai-check:      ## the agents' role guard, and the dependency map against the code
	bash .claude/hooks/guard.test.sh
	.claude/tools/ctx check

smoke:         ## end-to-end check on the running stack: sign in, quote, order, vendor log lines
	$(APP) smoke

logs-vendor:   ## follow the simulated vendor notifications
	$(APP) bash -c 'tail -n 50 -F storage/logs/laravel.log | grep --line-buffered vendor.notified'

sql:           ## interactive sqlcmd
	$(SQL)
