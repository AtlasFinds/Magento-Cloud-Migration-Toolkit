#!/usr/bin/env bash
set -euo pipefail

ACTION="${1:-}"
if [[ "${ACTION}" != "enable" && "${ACTION}" != "disable" ]]; then
  echo "Usage: $0 <enable|disable>"
  exit 1
fi

DB_HOST="${MYSQL_HOST:-mysql}"
DB_NAME="${MYSQL_DATABASE:-magento}"
DB_USER="${MYSQL_USER:-magento}"
DB_PASS="${MYSQL_PASSWORD:-magento_local_dev}"

cd /var/www/html

if [[ "${ACTION}" == "enable" ]]; then
  echo "[toggle-hazards] Installing demo hazard module Acme_LegacyExport into app/code/..."
  mkdir -p app/code/Acme/LegacyExport
  cp -R /opt/custom-modules/Acme_LegacyExport/. app/code/Acme/LegacyExport/

  echo "[toggle-hazards] Injecting MyISAM table without PK & explicit DEFINER view..."
  mysql --host="${DB_HOST}" --user="${DB_USER}" --password="${DB_PASS}" "${DB_NAME}" < /opt/fixtures/scripts/inject-hazards.sql

  echo "[toggle-hazards] Switching one indexer to Update on Save (realtime)..."
  php bin/magento indexer:set-mode realtime cataloginventory_stock || true

  echo "[toggle-hazards] Hazards enabled. Run 'make audit' to inspect detected blockers."
else
  echo "[toggle-hazards] Removing demo hazard module from app/code/..."
  rm -rf app/code/Acme/LegacyExport

  echo "[toggle-hazards] Remediating DB hazards (InnoDB + Primary Key, drop DEFINER view)..."
  mysql --host="${DB_HOST}" --user="${DB_USER}" --password="${DB_PASS}" "${DB_NAME}" < /opt/fixtures/scripts/remediate-hazards.sql || true

  echo "[toggle-hazards] Restoring indexers to Update by Schedule..."
  php bin/magento indexer:set-mode schedule || true

  echo "[toggle-hazards] Hazards remediated. Run 'make audit' to confirm readiness."
fi
