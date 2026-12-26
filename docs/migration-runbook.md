# Self-Hosted Magento 2 to Adobe Commerce Cloud — Migration Assessment & Cutover Runbook

This runbook pairs with the **Magento Cloud Migration Toolkit** CLI to enforce repeatable engineering gates before, during, and after a migration.

## Phase 1: Discovery & Pre-Migration Readiness Gate

1. **Run offline code & config checks** (`audit:code`):
   - Confirm `composer.json` and `composer.lock` are committed and PHP 8.2/8.3 compatible.
   - Verify `app/etc/config.php` has exported split configuration (`bin/magento app:config:dump`) so Cloud build-phase Static Content Deployment can run without database access.
   - Audit `app/code/` for read-only filesystem writes (`app/`, `vendor/`, `pub/static/`), hardcoded `/var/www/` paths, and direct `mysqli`/`PDO` calls bypassing `ResourceConnection`.
2. **Run live infrastructure & database checks** (`audit:infra`):
   - Convert all non-InnoDB tables (e.g., MyISAM) to **InnoDB**.
   - Add explicit **Primary Keys** to any keyless tables (required by MariaDB Galera Cluster).
   - Identify views, triggers, and stored routines with explicit `DEFINER` clauses so they are stripped/rewritten during `mysqldump`.
   - Prune bloated operational tables (`quote`, `cron_schedule`, `report_event`) to shorten cutover dump/import time.
   - Switch indexers to **Update by Schedule** (`bin/magento indexer:set-mode schedule`).
   - Confirm Redis offloading (separated logical DBs for default cache, page cache, and sessions) and OpenSearch cluster/index health.

## Phase 2: Pre-Cutover Baseline Snapshot

1. Put the source store into maintenance mode (or freeze catalog/order writes during the cutover window).
2. Capture a deterministic, PII-hashed baseline snapshot from the source DB:
   ```bash
   make snapshot-source
   ```
3. Dump the source database with `--single-transaction --routines --triggers` while rewriting `DEFINER` clauses to `CURRENT_USER` (see `store/scripts/clone-target-db.sh`), and import into the target database.

## Phase 3: Post-Import Data Reconciliation

1. Capture a snapshot from the target database:
   ```bash
   make snapshot-target
   ```
2. Run record-level parity diffing (entity counts + SHA-256 record digests + aggregate totals):
   ```bash
   make diff
   ```
3. Do **not** proceed to DNS/traffic cutover unless exit code is `0` (`PARITY VERIFIED`).

## Phase 4: Post-Migration Smoke Validation

1. Reindex (`bin/magento indexer:reindex`) and flush caches (`bin/magento cache:flush`).
2. Run automated storefront, OpenSearch, health check, and REST API probes:
   ```bash
   make smoke
   ```
3. Review generated Markdown/JSON reports in `reports/` as cutover sign-off artifacts.
