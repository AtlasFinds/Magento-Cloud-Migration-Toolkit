# Magento Cloud Migration Toolkit

A practical, engineering-focused portfolio project that simulates migrating a **self-hosted Magento 2 (Open Source)** store to **Adobe Commerce Cloud**—complete with a local Dockerized store stack, deterministic fictional e-commerce fixtures, toggleable real-world migration hazards, a **standalone PHP 8.3 migration assessment & validation CLI**, automated tests, and annotated illustrative Cloud deployment configs.

> **License Note:** This project uses **Magento Open Source** locally on Docker and does **not** require a paid Adobe Commerce Cloud license. All Adobe Commerce Cloud YAML templates under [`cloud-examples/`](cloud-examples/) are clearly marked as **illustrative examples**.

---

## Architecture Overview

```mermaid
flowchart LR
    subgraph LocalStore["Local Self-Hosted Store (Docker Compose)"]
        Nginx["Nginx Web Server"]
        PHP["PHP-FPM 8.3 (Magento Open Source)"]
        MySQL[("MySQL 8.0 (Source & Target DBs)")]
        Redis[("Redis 7.2 (Cache & Sessions)")]
        OpenSearch[("OpenSearch 2.12 (Search Index)")]
        Codebase["Magento Files (app/, composer.json)"]

        Nginx --> PHP
        PHP --> MySQL
        PHP --> Redis
        PHP --> OpenSearch
        PHP --- Codebase
    end

    subgraph Toolkit["Migration Toolkit (Standalone PHP 8.3 CLI)"]
        StaticCheck["Static Code & Config Analyzer"]
        InfraAudit["DB, Redis & OpenSearch Auditor"]
        Reconciler["Data Snapshot & Reconciliation Engine"]
        SmokeTest["HTTP & REST API Smoke Validator"]
        Reporter["Report Generator (CLI / JSON / Markdown)"]

        StaticCheck --> Reporter
        InfraAudit --> Reporter
        Reconciler --> Reporter
        SmokeTest --> Reporter
    end

    subgraph Outputs["Deliverables & Reference"]
        Report["Readiness & Parity Reports"]
        CloudConfigs["Illustrative Cloud Configs (YAML Templates)"]
    end

    StaticCheck -.->|"Reads files"| Codebase
    InfraAudit -.->|"Read-only SQL"| MySQL
    InfraAudit -.->|"Config & health check"| Redis
    InfraAudit -.->|"Cluster & index check"| OpenSearch
    Reconciler -.->|"Counts & checksums"| MySQL
    SmokeTest -.->|"HTTP / REST checks"| Nginx
    Reporter --> Report
    StaticCheck -.->|"Maps findings to"| CloudConfigs
```

### Why the Toolkit Is Standalone

The migration CLI under [`toolkit/`](toolkit/) has **zero dependency on Magento's runtime bootstrap** and mounts the store codebase **read-only** (`/workspace/store:ro`) while connecting to MySQL via a **least-privilege read-only user** (`migration_auditor`). This lets it safely audit broken or offline stores and act as a deterministic CI/CD quality gate (returning exit code `1` on any `FAIL`).

---

## What the Toolkit Checks

| Area | Command | Real-World Adobe Commerce Cloud Migration Risks Checked |
| :--- | :--- | :--- |
| **Composer & Code** | `audit:code` | Missing `composer.lock`, EOL PHP constraints, unpinned `*`/`dev-` deps, read-only filesystem writes (`app/`, `vendor/`, `pub/static/`), hardcoded `/var/www/` paths, direct `mysqli`/`PDO` calls |
| **Magento Config** | `audit:code` | Split config (`app/etc/config.php`) for DB-less build SCD, Redis session offloading (`session.save=redis`), Redis cache/page-cache DB separation, hardcoded `localhost` DB bindings |
| **Database (Galera)** | `audit:infra` | Non-InnoDB tables (e.g., MyISAM), tables missing Primary Keys (Galera Cluster blockers), explicit `DEFINER` views/triggers/routines, operational table bloat (`quote`, `cron_schedule`), `Update on Save` indexers |
| **Redis & OpenSearch** | `audit:infra` | Redis reachability, `maxmemory`/eviction policy, OpenSearch cluster health (`green`/`yellow` vs `red`), Magento catalog search index presence |
| **Data Parity** | `snapshot:capture`, `snapshot:diff` | Deterministic entity counts, SHA-256 record-level digests (with PII emails hashed, never stored raw), and aggregate totals across **products, inventory, customers, and orders** |
| **Post-Cutover Smoke** | `validate:smoke` | Built-in `/health_check.php` (DB + Redis), storefront HTTP 200 & exception detection, live catalog search (OpenSearch), and public Magento REST API responsiveness |

---

## Quickstart

### Prerequisites

- **Docker** (Docker Desktop, OrbStack, or Colima) with **6–8 GB RAM** allocated (multi-arch `arm64`/`amd64` images included).
- Free **Adobe Commerce Marketplace Access Keys** (only required for `make install-magento` to download Magento Open Source from `repo.magento.com`; unit tests run without keys).

### 1. Run Automated Toolkit Unit Tests Immediately (No Magento Keys Needed)

```bash
make toolkit-install
make test
make stan
```

### 2. Boot the Local Store & Seed Fictional Data

```bash
cp .env.example .env
# Add your free MAGENTO_REPO_PUBLIC_KEY and MAGENTO_REPO_PRIVATE_KEY to .env

make up
make install-magento
make seed
```

### 3. Live Interview Demo Walkthrough (Before -> Fix -> Parity -> Smoke)

```bash
# 1. Inject realistic self-hosted migration blockers (read-only FS write, MyISAM keyless table, DEFINER view, realtime indexer)
make inject-hazards

# 2. Run the full readiness audit -> exits non-zero (BLOCKED) and writes reports/readiness-report.md + .json
make audit

# 3. Remediate the blockers and re-run -> exits 0 (READY)
make remediate-hazards
make audit

# 4. Simulate a database migration (cloning source -> magento_target while stripping DEFINERs) and prove 100% parity
make snapshot-source
make clone-target-db
make snapshot-target
make diff

# 5. Demonstrate drift detection by mutating 1 stock record in magento_target -> snapshot:diff pinpoints the exact SKU
make demo-drift
make snapshot-target
make diff

# 6. Run live storefront, OpenSearch, and REST API smoke checks
make smoke
```

---

## Repository Structure

```text
├── docker-compose.yml            # Nginx, PHP-FPM 8.3, MySQL 8.0, Redis 7.2, OpenSearch 2.12, Toolkit CLI
├── Makefile                      # One-command workflows for store setup, demos, audits, and tests
├── docker/                       # Container images & configs (including least-privilege auditor DB init)
├── store/                        # Local Magento Open Source bootstrap scripts + demo hazard module
├── fixtures/                     # Deterministic fictional catalog, customers, inventory, orders & hazard SQL
├── toolkit/                      # Standalone PHP 8.3 / Symfony Console CLI + PHPUnit + PHPStan
├── cloud-examples/               # Illustrative Adobe Commerce Cloud YAML templates (clearly marked)
├── docs/migration-runbook.md     # End-to-end cutover & validation runbook
└── .github/workflows/ci.yml      # Automated CI running Composer validate, PHPStan, PHPUnit, and JSON lint
```
