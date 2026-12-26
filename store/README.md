# Local Self-Hosted Magento Open Source Store

This directory holds the local **Magento Open Source** store that represents an existing self-hosted Magento 2 deployment before migrating to Adobe Commerce Cloud.

## Why `store/src/` Is Not Committed

Magento Open Source packages are downloaded via Composer from `https://repo.magento.com/` using free Adobe Commerce Marketplace access keys. Keeping `store/src/` ignored in Git keeps this portfolio repository clean, fast to clone, and free of third-party vendor bloat while tracking our custom demo module (`store/custom-modules/`) and deterministic bootstrap scripts (`store/scripts/`).

## Prerequisites

1. Create a free Adobe account and generate **Access Keys** at:
   `https://commercemarketplace.adobe.com/customer/accessKeys/`
2. Copy `.env.example` to `.env` in the repository root and set:
   ```dotenv
   MAGENTO_REPO_PUBLIC_KEY=<your-public-key>
   MAGENTO_REPO_PRIVATE_KEY=<your-private-key>
   ```
3. Start the Docker stack and bootstrap Magento:
   ```bash
   make up
   make install-magento
   ```

## What `install-magento.sh` Configures

- Installs Magento Open Source (`2.4.7-p3` by default) via `composer create-project`.
- Configures **MySQL 8.0**, **OpenSearch 2.12**, and **Redis 7.2** (DB 0 default cache, DB 1 full-page cache, DB 2 sessions).
- Sets indexers to **Update by Schedule** (`bin/magento indexer:set-mode schedule`).
- Exports non-sensitive deployment configuration into `app/etc/config.php` (`bin/magento app:config:dump`), matching Adobe Commerce Cloud's split-configuration workflow.
- Disables `Magento_TwoFactorAuth` strictly in this local Docker sandbox so local admin/API demos work without SMTP setup.
