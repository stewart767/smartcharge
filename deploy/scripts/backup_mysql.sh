#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="/var/backups/smartcharge/mysql"
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
DB_NAME="${DB_DATABASE:-smart_charge}"
RETENTION_DAYS=30

mkdir -p "${BACKUP_DIR}"

mysqldump --single-transaction --routines --triggers "${DB_NAME}" | gzip > "${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.sql.gz"

find "${BACKUP_DIR}" -type f -name "*.sql.gz" -mtime +"${RETENTION_DAYS}" -delete

echo "Backup completed: ${BACKUP_DIR}/${DB_NAME}_${TIMESTAMP}.sql.gz"
