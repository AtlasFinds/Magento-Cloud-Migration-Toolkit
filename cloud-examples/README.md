# Illustrative Adobe Commerce Cloud Configuration Examples

> **IMPORTANT DISCLAIMER — ILLUSTRATIVE EXAMPLES ONLY**
>
> This project runs **Magento Open Source** locally on Docker and does **not** use a paid Adobe Commerce Cloud license. The YAML templates in this folder are **illustrative reference examples** showing how our local Docker stack (PHP 8.3, MySQL/MariaDB, Redis, OpenSearch) conceptually maps to Adobe Commerce on Cloud Infrastructure configuration files.
>
> They have **not** been deployed or verified against a live licensed Adobe Commerce Cloud environment. Before using in a licensed project, validate exact service versions, PHP extensions, disk sizing, and deployment hooks against the official Adobe Commerce on Cloud Infrastructure documentation for your target release.

## Local Docker to Cloud Mapping

| Local Docker Compose Service | Illustrative Cloud File | Purpose |
| :--- | :--- | :--- |
| `php` + `nginx` | `.magento.app.yaml.example` | PHP runtime, writable mounts (`var`, `pub/media`, `app/etc`), cron schedule, web document root (`pub/`), build/deploy/post_deploy hooks |
| `mysql`, `redis`, `opensearch` | `.magento/services.yaml.example` | Managed database, Redis cache/session service, and OpenSearch cluster definitions |
| `nginx` host/port routing | `.magento/routes.yaml.example` | Incoming HTTPS/HTTP route mapping to the Magento upstream |
| `.env` + `app/etc/env.php` | `.magento.env.yaml.example` | Environment-specific build/deploy configuration (e.g., static content deployment strategy, Redis/search settings) |
