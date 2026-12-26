#!/usr/bin/env bash
set -euo pipefail

SOURCE_DB="${MYSQL_DATABASE:-magento}"
TARGET_DB="${MYSQL_TARGET_DATABASE:-magento_target}"
DB_HOST="${MYSQL_HOST:-mysql}"
DB_USER="${MYSQL_USER:-magento}"
DB_PASS="${MYSQL_PASSWORD:-magento_local_dev}"

echo "[clone-target-db] Dumping ${SOURCE_DB} (sanitizing DEFINER clauses for Cloud compatibility)..."
mysqldump \
  --host="${DB_HOST}" \
  --user="${DB_USER}" \
  --password="${DB_PASS}" \
  --single-transaction \
  --routines \
  --triggers \
  --no-tablespaces \
  "${SOURCE_DB}" \
  | sed -E 's/DEFINER=`[^`]+`@`[^`]+`/DEFINER=CURRENT_USER/g' \
  | mysql --host="${DB_HOST}" --user="${DB_USER}" --password="${DB_PASS}" "${TARGET_DB}"

echo "[clone-target-db] Successfully cloned ${SOURCE_DB} -> ${TARGET_DB}."
