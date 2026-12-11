# Makefile (a projekt neve az .env APP_SLUG kulcsából jön, lásd README "Új termék indítása")
# Usage: make <target>

ifneq (,$(wildcard .env))
    include .env
    export
endif

# A projekt azonosítója (kebab) és snake változata: konténernevek, DB-nevek.
# Idézőjel nélkül kell az .env-ben (APP_SLUG=my-product). Alapérték: monitoring.
APP_SLUG ?= monitoring
APP_SLUG_SNAKE := $(subst -,_,$(APP_SLUG))
PHP_CONTAINER = $(APP_SLUG)-php-container
MYSQL_CONTAINER = $(APP_SLUG)-mysql-container
# "-it" csak valódi terminálból (pl. shell/tinker interaktívan) - terminál
# nélkül (CI, Claude Code, `make ... > log`) a docker exec -t-vel "the input
# device is not a TTY" hibával leállna.
TTY_FLAGS    := $(shell [ -t 0 ] && echo -it)
DOCKER_EXEC   = docker exec $(TTY_FLAGS) $(PHP_CONTAINER)

# ---------------------------------------------------------------------------
# Docker
# ---------------------------------------------------------------------------

up: ## Start all containers
	docker compose up -d

down: ## Stop all containers
	docker compose down

build: ## Build/rebuild containers
	docker compose up -d --build

restart: ## Restart all containers
	docker compose restart

logs: ## Tail container logs
	docker compose logs -f

ps: ## Show running containers
	docker compose ps

shell: ## Open a bash shell in the PHP container
	$(DOCKER_EXEC) bash

# ---------------------------------------------------------------------------
# Composer
# ---------------------------------------------------------------------------

install: ## Run composer install
	$(DOCKER_EXEC) composer install

update: ## Run composer update
	$(DOCKER_EXEC) composer update

outdated: ## Show outdated direct dependencies
	$(DOCKER_EXEC) composer outdated --direct

# ---------------------------------------------------------------------------
# Testing
# ---------------------------------------------------------------------------
# A teljes csomaghoz 2G memória kell: az AdminNavLinksSmokeTest a lokális
# storage/sql-cache-admin-log profiler-fájljait is listázza (több tízezer fájl), a
# konténer alapértelmezett 512M-ja ezen elfogy.
test: test-tables ## Run All Test
	$(DOCKER_EXEC) php -d memory_limit=2G artisan test

# A tesztek "_test" DynamoDB-táblái (idempotens, a meglévőket nem bántja) - ugyanaz, mint a CI PHPUnit-jobjának
# előkészítő lépése (.github/workflows/tests.yml).
test-tables: ## Create the DynamoDB _test tables if missing
	$(DOCKER_EXEC) php artisan dynamodb:create-test-tables --env=testing
test-filter: ## Run a specific test (usage: make test-filter NAME=testMethodName)
	$(DOCKER_EXEC) php artisan test --filter=$(NAME)

test-file: ## Run a specific test file (usage: make test-file FILE=tests/Feature/SomeTest.php)
	$(DOCKER_EXEC) php artisan test $(FILE)

# A JS-modulok unit-tesztjei (tests/js, Vitest) - a hoston fut, mint az
# npm run build (a PHP-konténerben nincs Node).
test-js: ## Run the JS unit tests (usage: make test-js [FILE=tests/js/realtime.test.js])
	npx vitest run $(FILE)

# Ugyanaz a csomag MySQL-en (mint a CI, lásd .github/workflows/tests.yml) -
# a KÜLÖN <APP_SLUG_SNAKE>_test adatbázison (alapból monitoring_test), a -e
# felülírások miatt SOSEM a fejlesztői adatbázison. Ne használj helyette
# --env=testing-et: .env.testing nincs, így az a .env-re esne vissza.
# A DB_READ_HOST a compose service-neve (fix, lásd docker-compose.yml).
MYSQL_TEST_ENV = -e DB_CONNECTION=mysql -e DB_DATABASE=$(APP_SLUG_SNAKE)_test -e DB_READ_HOST=monitoring-mysql

# Böngészőtesztek (Laravel Dusk) a docker-compose selenium konténerével. A
# .env.dusk.local-t a .env.example + tests/Browser/env/local.env-ből építi
# (make dusk-env), így nem marad le a .env.example új kulcsaitól. A Dusk a
# futás idejére a .env helyére teszi, és a végén visszaállítja - külön
# <APP_SLUG_SNAKE>_dusk (alapból monitoring_dusk) adatbázis, 2-3-as Redis DB és "_dusk" DynamoDB
# táblák, a fejlesztői adatokhoz nem nyúl. Az S3-at igénylő tesztekhez (profilkép)
# a nem verziózott tests/Browser/env/local.s3.env adja a hozzáférést, ha létezik.
dusk-env: ## Build .env.dusk.local from .env.example + tests/Browser/env/local.env
	tests/Browser/env/build-env.sh .env.dusk.local tests/Browser/env/local.env $(wildcard tests/Browser/env/local.s3.env)

test-dusk: dusk-env ## Run the Dusk browser tests (usage: make test-dusk [FILE=tests/Browser/LoginTest.php])
	docker compose up -d monitoring-selenium
	docker exec $(MYSQL_CONTAINER) mysql -uroot -p$(DB_PASSWORD) -e "CREATE DATABASE IF NOT EXISTS $(APP_SLUG_SNAKE)_dusk CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
	$(DOCKER_EXEC) php artisan dynamodb:create-test-tables --env=dusk.local
	$(DOCKER_EXEC) php artisan dusk $(FILE)

test-mysql: test-tables ## Run all tests on MySQL (<slug>_test DB, like CI)
	docker exec $(MYSQL_CONTAINER) mysql -uroot -p$(DB_PASSWORD) -e "CREATE DATABASE IF NOT EXISTS $(APP_SLUG_SNAKE)_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
	docker exec $(TTY_FLAGS) $(MYSQL_TEST_ENV) $(PHP_CONTAINER) php -d memory_limit=2G artisan test $(FILE)

# ---------------------------------------------------------------------------
# Code Quality
# ---------------------------------------------------------------------------

pint: ## Run Laravel Pint (code style fixer)
	$(DOCKER_EXEC) ./vendor/bin/pint

pint-dry: ## Run Laravel Pint in dry-run mode
	$(DOCKER_EXEC) ./vendor/bin/pint --test

stan: ## Run static analysis (Larastan, phpstan.neon + phpstan-baseline.neon)
	$(DOCKER_EXEC) ./vendor/bin/phpstan analyse --memory-limit=2G --no-progress

# ---------------------------------------------------------------------------
# Laravel
# ---------------------------------------------------------------------------

migrate: ## Run the database migrations
	$(DOCKER_EXEC) php artisan migrate

cache-clear: ## Clear all Laravel caches
	$(DOCKER_EXEC) php artisan config:clear
	$(DOCKER_EXEC) php artisan cache:clear
	$(DOCKER_EXEC) php artisan route:clear

optimize: ## Optimize
	$(DOCKER_EXEC) php artisan optimize:clear

queue: ## Start queue listener
	$(DOCKER_EXEC) php artisan queue:listen --queue=mail,default,audit-logs,external --tries=1

tinker: ## Open Laravel Tinker
	$(DOCKER_EXEC) php artisan tinker

# ---------------------------------------------------------------------------
# Help
# ---------------------------------------------------------------------------

help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "\033[36m%-15s\033[0m %s\n", $$1, $$2}'

.DEFAULT_GOAL := help
.PHONY: up down build restart logs ps shell install update outdated test test-tables test-filter test-file test-js dusk-env test-dusk test-mysql pint pint-dry stan migrate cache-clear optimize queue tinker help
