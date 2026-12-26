#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

if [[ -f "app/etc/env.php" ]]; then
  echo "[install-magento] Magento is already installed in /var/www/html."
  exit 0
fi

if [[ -z "${MAGENTO_REPO_PUBLIC_KEY:-}" || -z "${MAGENTO_REPO_PRIVATE_KEY:-}" ]]; then
  echo "[install-magento] ERROR: Set MAGENTO_REPO_PUBLIC_KEY and MAGENTO_REPO_PRIVATE_KEY in .env"
  echo "Get free Adobe Commerce Marketplace access keys at: https://commercemarketplace.adobe.com/customer/accessKeys/"
  exit 1
fi

export COMPOSER_ALLOW_SUPERUSER=1
export COMPOSER_MEMORY_LIMIT=-1

echo "[install-magento] Configuring Composer auth for repo.magento.com..."
composer config --global http-basic.repo.magento.com "${MAGENTO_REPO_PUBLIC_KEY}" "${MAGENTO_REPO_PRIVATE_KEY}"

if [[ ! -f "composer.json" ]]; then
  echo "[install-magento] Downloading Magento Open Source ${MAGENTO_VERSION:-2.4.7-p3}..."
  composer create-project \
    --repository-url=https://repo.magento.com/ \
    "magento/project-community-edition=${MAGENTO_VERSION:-2.4.7-p3}" \
    . \
    --no-interaction
fi

echo "[install-magento] Running bin/magento setup:install..."
php -d memory_limit=2G bin/magento setup:install \
  --base-url="${MAGENTO_BASE_URL:-http://localhost:8080/}" \
  --db-host="${MYSQL_HOST:-mysql}" \
  --db-name="${MYSQL_DATABASE:-magento}" \
  --db-user="${MYSQL_USER:-magento}" \
  --db-password="${MYSQL_PASSWORD:-magento_local_dev}" \
  --admin-firstname="${MAGENTO_ADMIN_FIRSTNAME:-Admin}" \
  --admin-lastname="${MAGENTO_ADMIN_LASTNAME:-Architect}" \
  --admin-email="${MAGENTO_ADMIN_EMAIL:-admin@example.test}" \
  --admin-user="${MAGENTO_ADMIN_USER:-admin}" \
  --admin-password="${MAGENTO_ADMIN_PASSWORD:-Admin12345!}" \
  --backend-frontname="${MAGENTO_BACKEND_FRONTNAME:-admin}" \
  --language=en_US \
  --currency=USD \
  --timezone=America/New_York \
  --use-rewrites=1 \
  --search-engine=opensearch \
  --opensearch-host=opensearch \
  --opensearch-port=9200 \
  --opensearch-index-prefix=magento2 \
  --opensearch-enable-auth=0 \
  --opensearch-timeout=15 \
  --cache-backend=redis \
  --cache-backend-redis-server=redis \
  --cache-backend-redis-port=6379 \
  --cache-backend-redis-db=0 \
  --page-cache=redis \
  --page-cache-redis-server=redis \
  --page-cache-redis-port=6379 \
  --page-cache-redis-db=1 \
  --session-save=redis \
  --session-save-redis-host=redis \
  --session-save-redis-port=6379 \
  --session-save-redis-db=2 \
  --session-save-redis-log-level=4

echo "[install-magento] Configuring local development defaults and split config..."
php bin/magento module:disable Magento_TwoFactorAuth Magento_AdminAdobeImsTwoFactorAuth || true
php bin/magento config:set catalog/search/engine opensearch
php bin/magento indexer:set-mode schedule
php bin/magento app:config:dump
php -d memory_limit=2G bin/magento setup:static-content:deploy -f en_US
php bin/magento indexer:reindex
php bin/magento cache:flush

echo "[install-magento] Setting www-data permissions for PHP-FPM runtime directories..."
mkdir -p var generated pub/static pub/media
chown -R www-data:www-data var generated pub/static pub/media app/etc
chmod -R u+w var generated pub/static pub/media

echo "[install-magento] Installation complete. Storefront: ${MAGENTO_BASE_URL:-http://localhost:8080/}"
