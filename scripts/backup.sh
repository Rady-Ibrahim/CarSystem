#!/bin/sh
# Daily MySQL backup for CarSystem.
# Usage: sh scripts/backup.sh
# Env overrides: DB_CONTAINER (default carsystem_mysql), DB_DATABASE, DB_USERNAME,
#                DB_PASSWORD, BACKUP_DIR (default ./backups), BACKUP_RETENTION_DAYS (default 14).
set -eu

ROOT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
cd "$ROOT_DIR"

if [ -f .env ]; then
    set -a
    # shellcheck disable=SC1091
    . ./.env
    set +a
fi

DB_CONTAINER="${DB_CONTAINER:-carsystem_mysql}"
DB_DATABASE="${DB_DATABASE:-carsystem}"
DB_USERNAME="${DB_USERNAME:-root}"
DB_PASSWORD="${DB_PASSWORD:-}"
BACKUP_DIR="${BACKUP_DIR:-$ROOT_DIR/backups}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
FILE="$BACKUP_DIR/${DB_DATABASE}_${TIMESTAMP}.sql.gz"

if ! docker ps --format '{{.Names}}' | grep -qx "$DB_CONTAINER"; then
    echo "ERROR: MySQL container '$DB_CONTAINER' is not running. Set DB_CONTAINER to the container hosting DB_DATABASE." >&2
    exit 1
fi

mkdir -p "$BACKUP_DIR"
TMP_FILE="${FILE}.tmp"

echo "Backing up database '$DB_DATABASE' from container '$DB_CONTAINER' -> $FILE"
docker exec -e MYSQL_PWD="$DB_PASSWORD" "$DB_CONTAINER" \
    mysqldump --single-transaction --routines --triggers --quick \
    --default-character-set=utf8mb4 \
    -u"$DB_USERNAME" "$DB_DATABASE" | gzip -9 > "$TMP_FILE"

if [ ! -s "$TMP_FILE" ]; then
    rm -f "$TMP_FILE"
    echo "ERROR: backup file is empty." >&2
    exit 1
fi

mv "$TMP_FILE" "$FILE"
echo "Backup written: $FILE ($(wc -c < "$FILE" | tr -d ' ') bytes)"

find "$BACKUP_DIR" -type f -name "${DB_DATABASE}_*.sql.gz" -mtime +"$BACKUP_RETENTION_DAYS" -print -delete || true
