#!/usr/bin/env bash
# Fresh start for the demo (Sprint 51.10, owner 21 Dec 2026: "keep only HQ, reset all other").
# Removes every account that isn't head office (testers' sign-ups, their agencies, listings and files) and
# rebuilds the demo agencies from scratch. Head office's sign-ins, passwords and two-step login stay.
#
#   cd /opt/soldly && ./demo-fresh-start.sh                  # lists the accounts that would be removed; changes nothing
#   cd /opt/soldly && ./demo-fresh-start.sh soldsolo.com.au  # backs up, then removes them and rebuilds the demo
#
# Demo mode stays on, so the nightly rebuild keeps working afterwards. To undo: ./restore.sh with the backup below.
set -euo pipefail
cd "$(dirname "$0")"
COMPOSE=(docker compose -f compose.yml)

if [ "$#" -eq 0 ]; then
    "${COMPOSE[@]}" exec app php artisan soldly:demo:reset --list-real
    echo
    echo "To remove these and rebuild the demo: ./demo-fresh-start.sh <the site's address>"
    exit 0
fi

echo "==> Backing up the database and files"
./backup.sh
echo "    Database: $(ls -1t backups/nightly/db-*.dump | head -n1)"
echo "    Files:    $(ls -1t backups/nightly/files-*.tgz | head -n1)"

echo "==> Removing the real accounts and rebuilding the demo"
"${COMPOSE[@]}" exec app php artisan soldly:demo:reset --force --include-real --confirm="$1"
