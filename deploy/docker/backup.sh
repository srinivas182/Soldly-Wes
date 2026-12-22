#!/usr/bin/env bash
# Nightly backup on the droplet (Sprint 22.3), run by cron (see install-cron.sh):
#   ./backup.sh
# Saves the database and the uploaded files (photos, documents, logos) to backups/nightly, keeps
# 14 nightly and 8 weekly copies, and, when BACKUP_S3_BUCKET is set in .env, copies them to a
# DigitalOcean Spaces bucket in Sydney so a lost droplet does not lose the data. Writes the result
# to backups/last-backup.json, which the app's /health page reports.
set -euo pipefail
cd "$(dirname "$0")"

COMPOSE=(docker compose -f compose.yml)
# Sprint 53.5: restart on the version that was deployed, never an old "latest" copy.
if [ -s .deployed ]; then export IMAGE_TAG="$(cat .deployed)"; fi
STAMP="$(date -u +%Y%m%d-%H%M)"
DIR=backups/nightly
mkdir -p "$DIR" backups/weekly
env_value() { grep -E "^$1=" .env | tail -n1 | cut -d= -f2- | tr -d '"'; }

status() { # ok, message
    printf '{"ok":%s,"finished_at":"%s","message":"%s"}\n' "$1" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$2" > backups/last-backup.json
}
STEP="starting"
trap 'status false "backup failed at line $LINENO ($STEP)"' ERR

# Stop before filling the disk: a full disk would take the site down too.
STEP="disk space check"
USED="$(df -P . | awk 'NR==2 {gsub("%",""); print $5}')"
[ "$USED" -lt 90 ] || { status false "disk ${USED} percent full, backup skipped"; exit 1; }

DB_FILE="$DIR/db-$STAMP.dump"
FILES_FILE="$DIR/files-$STAMP.tgz"

STEP="database dump"
"${COMPOSE[@]}" exec -T pgsql sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$DB_FILE"
# The uploaded files live in storage/app; caches, sessions and logs are left out. tar exits 1
# when a file changes while it is read (an upload during the backup): that copy is still good.
STEP="uploaded files"
rc=0
"${COMPOSE[@]}" exec -T app tar czf - --warning=no-file-changed -C /app/storage app > "$FILES_FILE" || rc=$?
[ "$rc" -le 1 ] || { status false "uploaded files copy failed (tar exit $rc)"; exit 1; }
STEP="tidy up"

# A dump smaller than 10 KB means something went wrong.
[ "$(stat -c %s "$DB_FILE")" -gt 10240 ] || { status false "database dump too small"; exit 1; }

# Sundays: keep a weekly copy too.
if [ "$(date -u +%u)" = 7 ]; then
    cp "$DB_FILE" "$FILES_FILE" backups/weekly/
fi
# Keep 14 nightly and 8 weekly copies. `|| true`: ls fails when a folder has no copies yet (the
# weekly folder until the first Sunday), which must not mark a good backup as failed.
{ ls -1t "$DIR"/db-*.dump 2>/dev/null || true; } | tail -n +15 | xargs -r rm -f
{ ls -1t "$DIR"/files-*.tgz 2>/dev/null || true; } | tail -n +15 | xargs -r rm -f
{ ls -1t backups/weekly/db-*.dump 2>/dev/null || true; } | tail -n +9 | xargs -r rm -f
{ ls -1t backups/weekly/files-*.tgz 2>/dev/null || true; } | tail -n +9 | xargs -r rm -f

STEP="off-site copy"
BUCKET="$(env_value BACKUP_S3_BUCKET || true)"
if [ -n "${BUCKET:-}" ]; then
    docker run --rm -v "$PWD/$DIR:/backup:ro" \
        -e AWS_ACCESS_KEY_ID="$(env_value BACKUP_S3_KEY)" -e AWS_SECRET_ACCESS_KEY="$(env_value BACKUP_S3_SECRET)" \
        amazon/aws-cli --endpoint-url "$(env_value BACKUP_S3_ENDPOINT || echo https://syd1.digitaloceanspaces.com)" \
        s3 cp /backup/ "s3://$BUCKET/soldsolo/" --recursive --exclude '*' --include "db-$STAMP.dump" --include "files-$STAMP.tgz" --only-show-errors
    status true "saved and copied to $BUCKET"
else
    status true "saved on the droplet only (set BACKUP_S3_BUCKET to copy off the droplet)"
fi
echo "Backup $STAMP done."
