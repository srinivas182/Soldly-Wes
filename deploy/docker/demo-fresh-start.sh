#!/usr/bin/env bash
# Fresh start for the demo (Sprint 51.10, owner 21 Dec 2026: "keep only HQ, reset all other").
# Removes every account that isn't head office (testers' sign-ups, their agencies, listings and files).
# Head office's sign-ins, passwords and two-step login stay.
#
#   cd /opt/soldly && ./demo-fresh-start.sh                          # lists the accounts that would be removed; changes nothing
#   cd /opt/soldly && ./demo-fresh-start.sh soldsolo.com.au          # backs up, removes them and rebuilds the demo agencies
#   cd /opt/soldly && ./demo-fresh-start.sh soldsolo.com.au --empty  # backs up, removes them, and builds NO demo agencies
#
# --empty (Sprint 52.5, owner 21 Dec 2026: "delete Northbank, keep only HQ"): Northbank and Geelong are not built,
# SOLDLY_DEMO_WORLD=false is written to .env so neither the 3am rebuild nor a deploy brings them back, and testers
# start from an empty site. Demo mode stays on: nothing is really sent and the test two-step code still works.
# To have the demo agencies again: remove SOLDLY_DEMO_WORLD=false from .env and run this without --empty.
# To undo: ./restore.sh with the backup below.
set -euo pipefail
cd "$(dirname "$0")"
COMPOSE=(docker compose -f compose.yml)
# Sprint 53.5: restart on the version that was deployed, never an old "latest" copy.
if [ -s .deployed ]; then export IMAGE_TAG="$(cat .deployed)"; fi

if [ "$#" -eq 0 ]; then
    "${COMPOSE[@]}" exec app php artisan soldly:demo:reset --list-real
    echo
    echo "To remove these and rebuild the demo:        ./demo-fresh-start.sh <the site's address>"
    echo "To remove these and keep only head office:   ./demo-fresh-start.sh <the site's address> --empty"
    exit 0
fi

EMPTY=""
if [ "${2:-}" = "--empty" ]; then
    EMPTY="--empty"
fi

echo "==> Backing up the database and files"
./backup.sh
echo "    Database: $(ls -1t backups/nightly/db-*.dump | head -n1)"
echo "    Files:    $(ls -1t backups/nightly/files-*.tgz | head -n1)"

if [ -n "$EMPTY" ]; then
    echo "==> No demo agencies from now on (SOLDLY_DEMO_WORLD=false in .env)"
    if grep -qE '^SOLDLY_DEMO_WORLD=' .env; then
        sed -i 's/^SOLDLY_DEMO_WORLD=.*/SOLDLY_DEMO_WORLD=false/' .env
    else
        printf '\nSOLDLY_DEMO_WORLD=false\n' >> .env
    fi
    # The containers read .env when they start, so the app, queue and scheduler pick up the change.
    "${COMPOSE[@]}" up -d
    echo "==> Removing every account except head office; no demo agencies"
else
    echo "==> Removing the real accounts and rebuilding the demo"
fi
"${COMPOSE[@]}" exec app php artisan soldly:demo:reset --force --include-real --confirm="$1" $EMPTY
