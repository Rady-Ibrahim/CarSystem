#!/bin/sh
# Restore a CarSystem MySQL backup produced by scripts/backup.sh.
# Usage: sh scripts/restore.sh [path/to/backup.sql.gz] [--yes]
# Without a path, the most recent backup in BACKUP_DIR is used.
# Env overrides: DB_CONTAINER (default carsystem_mysql), DB_DATABASE, DB_USERNAME,
#                DB_PASSWORD, BACKUP_DIR (default ./backups).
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
YES=0
FILE=""

for arg in "$@"; do
    case "$arg" in
        --yes|-y) YES=1 ;;
        *) FILE="$arg" ;;
    esac
done

if [ -z "$FILE" ]; then
    FILE="$(find "$BACKUP_DIR" -type f -name "${DB_DATABASE}_*.sql.gz" | sort | tail -n 1)"
fi

if [ -z "$FILE" ] || [ ! -f "$FILE" ]; then
    echo "ERROR: backup file not found: ${FILE:-<none>}" >&2
    exit 1
fi

if ! docker ps --format '{{.Names}}' | grep -qx "$DB_CONTAINER"; then
    echo "ERROR: MySQL container '$DB_CONTAINER' is not running. Set DB_CONTAINER to the container hosting DB_DATABASE." >&2
    exit 1
fi

if ! gzip -t "$FILE"; then
    echo "ERROR: backup file is not a valid gzip archive: $FILE" >&2
    exit 1
fi

if [ "$YES" -ne 1 ]; then
    printf "This will OVERWRITE database '%s' in container '%s' with %s.\nType 'yes' to continue: " "$DB_DATABASE" "$DB_CONTAINER" "$FILE"
    read -r CONFIRM
    [ "$CONFIRM" = "yes" ] || { echo "Aborted."; exit 1; }
fi

echo "Restoring $FILE into database '$DB_DATABASE'..."
gunzip -c "$FILE" | docker exec -i -e MYSQL_PWD="$DB_PASSWORD" "$DB_CONTAINER" \
    mysql --default-character-set=utf8mb4 -u"$DB_USERNAME" "$DB_DATABASE"

echo "Restore completed. Verify with: docker compose exec app php artisan migrate:status"
