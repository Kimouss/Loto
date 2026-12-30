COMPOSE = docker compose
PHP = $(COMPOSE) exec -T php
CONSOLE = $(PHP) bin/console
COMPOSER = $(PHP) composer
NPM = $(PHP) npm
ARCHIVE ?= archive/fdj_2026-12-17
WORLD ?= archive/monde_2026-12-17
COUNTRY ?= *
IMPORT = $(CONSOLE) --no-debug app:import:csv
# The JIT compiler makes the replay of the 3.5 million draws of the world several times faster.
STATISTICS = $(PHP) php -d memory_limit=1536M -d opcache.enable_cli=1 -d opcache.jit_buffer_size=128M -d opcache.jit=tracing bin/console --no-debug app:statistics:warm

.DEFAULT_GOAL := help

install: network build start dependencies assets database ## Build and initialise the application

network: ## Check that the shared docker-stack network is available

	@docker network inspect dipli >/dev/null

build: network ## Build the application images

	$(COMPOSE) build --pull

start: network ## Start the web and PHP services

	$(COMPOSE) up -d --remove-orphans

stop: ## Stop the application services

	$(COMPOSE) stop

down: ## Remove application containers (keeps shared database data)

	$(COMPOSE) down --remove-orphans

restart: down start ## Restart the application services

dependencies: composer-install npm-install ## Install PHP and JavaScript dependencies

composer-install: ## Install the locked PHP dependencies

	$(COMPOSER) install --no-interaction --prefer-dist

npm-install: ## Install the locked JavaScript dependencies

	$(NPM) ci

assets: ## Install Symfony assets and build the frontend

	$(CONSOLE) assets:install public --no-interaction
	$(NPM) run build

database: database-init database-migrate database-test-migrate ## Initialise databases and apply migrations

database-init: ## Create the application and test databases on the shared PostgreSQL service

	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) --env=test doctrine:database:create --if-not-exists

database-migrate: ## Apply application migrations

	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

database-test-migrate: ## Apply migrations to the test database

	$(CONSOLE) --env=test doctrine:migrations:migrate --no-interaction --allow-no-migration

database-reset: ## Drop and recreate only the application databases (destructive)

	$(CONSOLE) doctrine:database:drop --if-exists --force
	$(CONSOLE) --env=test doctrine:database:drop --if-exists --force
	$(MAKE) database

import: import-loto import-euromillions import-superloto import-extraloto import-keno import-eurodreams import-crescendo statistics ## Import all bundled French draws, except Amigo

# --no-debug keeps using a stale container after a code change, hence cache-clear.
# The older loto_201911.csv holds the draw of 2019-11-04, which FDJ no longer publishes.
import-loto: cache-clear

	@for file in $(ARCHIVE)/loto_*.csv archive/loto_201911.csv; do $(IMPORT) $$file || exit 1; done

import-euromillions: cache-clear

	@for file in $(ARCHIVE)/euromillions_*.csv; do $(IMPORT) $$file || exit 1; done

import-superloto: cache-clear

	@for file in $(ARCHIVE)/superloto_*.csv; do $(IMPORT) $$file || exit 1; done

import-extraloto: cache-clear

	@for file in $(ARCHIVE)/grandloto_*.csv $(ARCHIVE)/lotonoel_*.csv; do $(IMPORT) $$file || exit 1; done

import-keno: cache-clear

	@for file in $(ARCHIVE)/keno_*.csv; do $(IMPORT) $$file || exit 1; done

import-eurodreams: cache-clear

	@for file in $(ARCHIVE)/eurodreams_*.csv; do $(IMPORT) $$file || exit 1; done

import-crescendo: cache-clear

	@for file in $(ARCHIVE)/crescendo_*.csv; do $(IMPORT) $$file || exit 1; done

import-amigo: cache-clear ## Import the Amigo draws (more than a million)

	@for file in $(ARCHIVE)/amigo_*.csv; do $(IMPORT) $$file || exit 1; done
	$(STATISTICS)

import-world: cache-clear ## Import the foreign draws, except Quick Draw (COUNTRY=belgique for a single country)

	@for file in $(WORLD)/$(COUNTRY)/*.csv; do case $$file in */quick_draw_*) continue;; esac; $(IMPORT) $$file || exit 1; done
	$(STATISTICS)

import-quickdraw: cache-clear ## Import the New York Quick Draw (more than a million draws)

	@for file in $(WORLD)/usa_new_york/quick_draw_*.csv; do $(IMPORT) $$file || exit 1; done
	$(STATISTICS)

update: cache-clear ## Download FDJ archives, import missing draws and update predictions (GAME=loto or DOWNLOAD_ONLY=1)

	$(CONSOLE) --no-debug app:fdj:update $(foreach game,$(GAME),--game=$(game)) $(if $(filter 1,$(DOWNLOAD_ONLY)),--download-only)

statistics: cache-clear ## Compute the worldwide statistics and the forecasts

	$(STATISTICS)

test: database-test-migrate ## Run PHPUnit against the dedicated test database

	$(PHP) env APP_ENV=test vendor/bin/phpunit

lint: ## Check PHP syntax

	$(PHP) sh -lc 'find src tests migrations -name "*.php" -print0 | xargs -0 -n1 php -l'

cache-clear: ## Clear the Symfony cache, for the site and for the --no-debug commands

	$(CONSOLE) --no-debug cache:clear --no-warmup
	$(CONSOLE) cache:clear --no-warmup

npm_dev: ## Build the frontend for development

	$(NPM) run dev

npm-watch: ## Rebuild frontend assets on source changes

	$(NPM) run watch

help: ## Show available commands

	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[32m%-24s\033[0m %s\n", $$1, $$2}'

.PHONY: install network build start stop down restart dependencies composer-install npm-install assets database database-init database-migrate database-test-migrate database-reset import import-loto import-euromillions import-superloto import-extraloto import-keno import-eurodreams import-crescendo import-amigo import-world import-quickdraw update statistics test lint cache-clear npm_dev npm-watch help
