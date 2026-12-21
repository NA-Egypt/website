#!/usr/bin/env bash
#
# Nightly MySQL backup.
#
# Writes a gzipped dump OUTSIDE the git repository and keeps the most recent
# $BACKUP_RETENTION_DAYS days. Backups contain personal data (users, sessions,
# WhatsApp messages) and must never be committed to git.
#
# Optional .env keys:
#   BACKUP_DIR              where dumps are written (default: $HOME/db-backups/<db name>)
#   BACKUP_RETENTION_DAYS   how many days of dumps to keep (default: 14)

set -euo pipefail
umask 077

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ENV_FILE="$SCRIPT_DIR/../.env"

if [ ! -f "$ENV_FILE" ]; then
    echo "Error: .env file not found at $ENV_FILE" >&2
    exit 1
fi

get_env_var() {
    local key=$1
    grep -E "^${key}=" "$ENV_FILE" | head -n 1 | cut -d'=' -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//" || true
}

DB_HOST=$(get_env_var "DB_HOST")
DB_PORT=$(get_env_var "DB_PORT")
DB_DATABASE=$(get_env_var "DB_DATABASE")
DB_USERNAME=$(get_env_var "DB_USERNAME")
DB_PASSWORD=$(get_env_var "DB_PASSWORD")
BACKUP_DIR=$(get_env_var "BACKUP_DIR")
BACKUP_RETENTION_DAYS=$(get_env_var "BACKUP_RETENTION_DAYS")

DB_HOST=${DB_HOST:-"127.0.0.1"}
DB_PORT=${DB_PORT:-"3306"}
BACKUP_RETENTION_DAYS=${BACKUP_RETENTION_DAYS:-14}

if [ -z "$DB_DATABASE" ] || [ -z "$DB_USERNAME" ]; then
    echo "Error: DB_DATABASE or DB_USERNAME not found in .env" >&2
    exit 1
fi

BACKUP_DIR=${BACKUP_DIR:-"$HOME/db-backups/$DB_DATABASE"}

# Refuse to write inside the git work tree.
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
mkdir -p "$BACKUP_DIR"
BACKUP_DIR="$(cd "$BACKUP_DIR" && pwd)"
case "$BACKUP_DIR/" in
    "$REPO_ROOT"/*)
        echo "Error: BACKUP_DIR ($BACKUP_DIR) is inside the repository. Choose a path outside $REPO_ROOT." >&2
        exit 1
        ;;
esac
chmod 700 "$BACKUP_DIR"

BACKUP_FILE="$BACKUP_DIR/${DB_DATABASE}-$(date '+%Y-%m-%d_%H%M%S').sql.gz"
TMP_FILE="$BACKUP_FILE.partial"

export MYSQL_PWD="$DB_PASSWORD"
trap 'unset MYSQL_PWD; rm -f "$TMP_FILE"' EXIT

echo "Starting database backup for $DB_DATABASE -> $BACKUP_FILE"

mysqldump --single-transaction --quick --routines --triggers --skip-comments \
    -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" | gzip -9 > "$TMP_FILE"

mv "$TMP_FILE" "$BACKUP_FILE"

# Remove dumps older than the retention window.
find "$BACKUP_DIR" -maxdepth 1 -type f -name "${DB_DATABASE}-*.sql.gz" -mtime +"$BACKUP_RETENTION_DAYS" -delete

echo "Backup completed: $BACKUP_FILE ($(du -h "$BACKUP_FILE" | cut -f1))"
