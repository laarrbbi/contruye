#!/usr/bin/env bash
#
# Nightly backup: the database and the private files (transfer and Bizum
# receipts, lesson attachments). Orders and invoices are records the business
# is legally required to keep; a receipt is the only proof a bank transfer or
# Bizum payment happened.
#
#   deploy/backup.sh
#   deploy/backup.sh --database <label>
#       the database only, as predeploy-<label>-<time>.sql.gz: deploy.sh takes
#       it right before the migrations, labelled with the release it replaces
#
# cron (as the deploy user):
#   30 2 * * * /var/www/construye/deploy/backup.sh >> /var/log/construye-backup.log 2>&1
#
# Environment overrides:
#   BACKUP_DIR=/var/backups/construye     where archives are written
#   KEEP_DAYS=30                     local retention
#   BACKUP_RSYNC_TARGET=user@host:/backups/construye
#       copy every archive off this machine. A backup on the server it backs
#       up does not survive the failure it is for: set this before go-live.
#
# Restoring is rehearsed by deploy/restore-drill.sh. An untested backup is not
# a backup.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
API="$ROOT/api"
DEST="${BACKUP_DIR:-/var/backups/construye}"
KEEP_DAYS="${KEEP_DAYS:-30}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"

env_get() {
  { grep -E "^$1=" "$API/.env" || true; } | tail -n1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/; s/^'"'"'(.*)'"'"'$/\1/'
}

DB_HOST="$(env_get DB_HOST)"
DB_PORT="$(env_get DB_PORT)"
DB_DATABASE="$(env_get DB_DATABASE)"
DB_USERNAME="$(env_get DB_USERNAME)"
# Via the environment, never the command line, where `ps` would show it.
export MYSQL_PWD="$(env_get DB_PASSWORD)"

umask 077   # archives hold personal data and payment proofs: the directory too, from the start
mkdir -p "$DEST"

MODE="${1:-}"
if [ "$MODE" = "--database" ]; then
  LABEL="${2:-}"
  [[ "$LABEL" =~ ^[A-Za-z0-9._-]+$ ]] || { echo "Usage: deploy/backup.sh --database <label> (letters, digits, . _ -)" >&2; exit 2; }
  DB_FILE="$DEST/predeploy-$LABEL-$STAMP.sql.gz"
elif [ -n "$MODE" ]; then
  echo "Usage: deploy/backup.sh [--database <label>]" >&2; exit 2
else
  DB_FILE="$DEST/db-$STAMP.sql.gz"
fi
FILES_FILE="$DEST/files-$STAMP.tar.gz"
# A dump or an archive cut short leaves nothing behind that looks like a backup.
trap 'rm -f "$DB_FILE.part" "$FILES_FILE.part"' EXIT

# --single-transaction: a consistent snapshot without locking InnoDB tables,
# so the site keeps taking orders while this runs.
mysqldump --single-transaction --routines --triggers --no-tablespaces \
  -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USERNAME" "$DB_DATABASE" \
  | gzip -9 > "$DB_FILE.part"

# A dump that stops early still gzips cleanly; the last line proves it finished.
# Checked before it gets its name: an incomplete one never becomes the latest
# backup, the one restore-drill.sh picks.
if ! gunzip -c "$DB_FILE.part" | tail -n1 | grep -q 'Dump completed'; then
  echo "$(date -u +%FT%TZ) ERROR the database dump is incomplete; nothing was kept." >&2
  exit 1
fi
mv "$DB_FILE.part" "$DB_FILE"

if [ "$MODE" = "--database" ]; then
  echo "$(date -u +%FT%TZ) OK $(du -h "$DB_FILE" | cut -f1) database, before the deploy: $DB_FILE"
  exit 0
fi

tar -czf "$FILES_FILE.part" -C "$API/storage/app" private
mv "$FILES_FILE.part" "$FILES_FILE"

find "$DEST" -maxdepth 1 -type f \( -name 'db-*.sql.gz' -o -name 'predeploy-*.sql.gz' -o -name 'files-*.tar.gz' \) -mtime "+$KEEP_DAYS" -delete
# What a run killed outright (no EXIT trap) left half-written; a day old, so
# never the file a run going on right now is writing.
find "$DEST" -maxdepth 1 -type f -name '*.part' -mtime +0 -delete

if [ -n "${BACKUP_RSYNC_TARGET:-}" ]; then
  rsync -a "$DEST/" "$BACKUP_RSYNC_TARGET/"
  echo "$(date -u +%FT%TZ) OK $(du -h "$DB_FILE" | cut -f1) database, $(du -h "$FILES_FILE" | cut -f1) files, copied off-site"
else
  echo "$(date -u +%FT%TZ) OK $(du -h "$DB_FILE" | cut -f1) database, $(du -h "$FILES_FILE" | cut -f1) files"
  echo "$(date -u +%FT%TZ) WARNING no off-site copy: BACKUP_RSYNC_TARGET is not set, and a backup on this server does not survive its loss." >&2
fi
