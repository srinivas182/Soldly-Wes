#!/usr/bin/env bash
# Go-live reset (owner, 18 Dec 2026), run once on the droplet when testing is finished:
#   cd /opt/soldly && ./go-live-reset.sh
# 1. Backs up the database and the uploaded files (./backup.sh; copied to Spaces when BACKUP_S3 is set).
# 2. Runs `php artisan soldly:go-live:reset`, which shows what it will delete and keep, asks for the
#    site's address to be typed, wipes the test data and keeps head office's set-up. Runs only once.
# Before: set SOLDLY_DEMO=false and remove SOLDLY_TEST_TWO_FACTOR_CODE in .env, then ./deploy.sh <tag>
# (or restart the app), so the nightly demo reset is off.
# To undo: ./restore.sh with the backup printed below.
set -euo pipefail
cd "$(dirname "$0")"
COMPOSE=(docker compose -f compose.yml)
# Sprint 53.5: restart on the version that was deployed, never an old "latest" copy.
if [ -s .deployed ]; then export IMAGE_TAG="$(cat .deployed)"; fi

if grep -Eq '^SOLDLY_DEMO=(true|1)' .env; then
    echo "Demo mode is still on in .env (SOLDLY_DEMO=true). Turn it off and restart first." >&2
    exit 1
fi

echo "==> Backing up the database and files"
./backup.sh
BACKUP="$(ls -1t backups/nightly/db-*.dump | head -n1)"
FILES="$(ls -1t backups/nightly/files-*.tgz | head -n1)"
echo "    Database: ${BACKUP}"
echo "    Files:    ${FILES}"

echo "==> Go-live reset"
# The command signs in as the database owner itself (the "owner" connection), so it can switch off
# foreign key checks while it wipes, also once the app has its own user.
"${COMPOSE[@]}" exec app php artisan soldly:go-live:reset --backup="${BACKUP}"
