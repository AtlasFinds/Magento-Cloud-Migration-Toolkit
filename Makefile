.PHONY: help up down logs install-magento toolkit-install seed inject-hazards remediate-hazards clone-target-db demo-drift audit snapshot-source snapshot-target diff smoke test test-integration stan

COMPOSE := docker compose
TOOLKIT := $(COMPOSE) run --rm toolkit
TOOLKIT_NO_DEPS := $(COMPOSE) run --rm --no-deps toolkit

help: ## Show available targets
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'

up: ## Start local Nginx, PHP-FPM, MySQL, Redis, and OpenSearch containers
	$(COMPOSE) up -d --build

down: ## Stop containers (preserve volumes)
	$(COMPOSE) down

logs: ## Tail container logs
	$(COMPOSE) logs -f

install-magento: ## Install Magento Open Source into store/src using free Adobe Marketplace keys
	$(COMPOSE) exec php bash /opt/store-scripts/install-magento.sh

toolkit-install: ## Install Composer dependencies for the standalone migration toolkit
	$(TOOLKIT_NO_DEPS) composer install --no-interaction --prefer-dist

seed: ## Seed deterministic fictional catalog, inventory, customers, and orders
	$(COMPOSE) exec php php /opt/fixtures/scripts/seed-store.php

inject-hazards: ## Inject realistic self-hosted migration blockers for demo purposes
	$(COMPOSE) exec php bash /opt/store-scripts/toggle-hazards.sh enable

remediate-hazards: ## Remediate injected migration hazards and verify Cloud readiness
	$(COMPOSE) exec php bash /opt/store-scripts/toggle-hazards.sh disable

clone-target-db: ## Simulate DB migration by cloning source DB into magento_target (stripping DEFINERs)
	$(COMPOSE) exec php bash /opt/store-scripts/clone-target-db.sh

demo-drift: ## Deliberately mutate one record in magento_target to prove drift detection
	$(COMPOSE) exec mysql mysql -umagento -p$${MYSQL_PASSWORD:-magento_local_dev} magento_target -e "UPDATE cataloginventory_stock_item SET qty = qty - 3 WHERE item_id = 1 LIMIT 1;"

audit: ## Run static code, config, DB, Redis, and OpenSearch readiness audits
	$(TOOLKIT) bin/migrate-toolkit audit:all --format=console --markdown=/workspace/reports/readiness-report.md --json=/workspace/reports/readiness-report.json

snapshot-source: ## Capture deterministic entity snapshot from the source database
	$(TOOLKIT) bin/migrate-toolkit snapshot:capture --database=magento --output=/workspace/reports/source-snapshot.json

snapshot-target: ## Capture deterministic entity snapshot from the simulated target database
	$(TOOLKIT) bin/migrate-toolkit snapshot:capture --database=magento_target --output=/workspace/reports/target-snapshot.json

diff: ## Reconcile source and target snapshots (counts + canonical checksums)
	$(TOOLKIT) bin/migrate-toolkit snapshot:diff /workspace/reports/source-snapshot.json /workspace/reports/target-snapshot.json --markdown=/workspace/reports/reconciliation-report.md

smoke: ## Run HTTP storefront and Magento REST API post-migration smoke checks
	$(TOOLKIT) bin/migrate-toolkit validate:smoke

test: ## Run automated PHPUnit unit test suite inside the toolkit container (no DB/Magento required)
	$(TOOLKIT_NO_DEPS) vendor/bin/phpunit --testsuite Unit

test-integration: ## Run live integration tests against Docker Redis and OpenSearch
	$(COMPOSE) run --rm -e MCMT_RUN_INTEGRATION=1 toolkit vendor/bin/phpunit --testsuite Integration

stan: ## Run PHPStan static analysis on the toolkit codebase
	$(TOOLKIT_NO_DEPS) vendor/bin/phpstan analyse --memory-limit=512M
