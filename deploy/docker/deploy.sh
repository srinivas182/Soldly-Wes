#!/usr/bin/env bash
# Runs on the droplet (Sprint 18.7), called by GitHub Actions after the image is pushed:
#   ./deploy.sh <image tag>
# Backs up the database, pulls the new image, runs migrations, restarts the app and checks
# /health. If the new version doesn't come up healthy, it goes back to the previous image.
set -euo pipefail
cd "$(dirname "$0")"

TAG="${1:?usage: deploy.sh <image tag>}"
PREVIOUS="$(cat .deployed 2>/dev/null || echo '')"
COMPOSE=(docker compose -f compose.yml)
DOMAIN="$(grep -E '^SOLDLY_PLATFORM_DOMAIN=' .env | cut -d= -f2- | tr -d '"')"

log() { printf '\n==> %s\n' "$*"; }

log "Backing up the database"
mkdir -p backups
if "${COMPOSE[@]}" ps --status running pgsql | grep -q pgsql; then
    "${COMPOSE[@]}" exec -T pgsql sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "backups/pre-${TAG:0:12}.dump"
    ls -1t backups/*.dump | tail -n +15 | xargs -r rm -f   # keep the last 14
fi

log "Pulling image ${TAG}"
export IMAGE_TAG="$TAG"
"${COMPOSE[@]}" pull app
"${COMPOSE[@]}" up -d --wait --wait-timeout 120 pgsql redis   # a fresh database takes a while to start

log "Running migrations"
"${COMPOSE[@]}" run --rm --no-deps app php artisan migrate --force
# Takes the untouched agency starter home page off the main site (Sprint 29.2; it was Sprint 19.6's starter).
"${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:site:starter
# HQ's starter Academy courses, the first time only (Sprint 41.1).
"${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:academy:starter

# Every Australian suburb, the first time (Sprint 29.9). A failed download never stops the deploy.
"${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:suburbs:refresh --if-short || true

# The demo world is built on the first deploy, and on every deploy if asked.
if grep -qE '^SOLDLY_DEMO=true' .env && { [ -z "$PREVIOUS" ] || grep -qE '^RESET_DEMO_ON_DEPLOY=true' .env; }; then
    log "Rebuilding the demo world"
    "${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:demo:reset --force
fi

log "Starting the new version"
"${COMPOSE[@]}" up -d --remove-orphans

healthy() {
    for _ in $(seq 1 30); do
        if curl -fsS --max-time 5 "https://${DOMAIN}/health" >/dev/null 2>&1 \
            || "${COMPOSE[@]}" exec -T app curl -fsS --max-time 5 http://127.0.0.1:8000/health >/dev/null 2>&1; then
            return 0
        fi
        sleep 4
    done
    return 1
}

# Nightly backups and the monthly restore test (Sprint 22.3).
if [ -x ./install-cron.sh ] && command -v crontab >/dev/null; then
    ./install-cron.sh || echo "Could not install the backup schedule; run ./install-cron.sh by hand."
fi

if healthy; then
    echo "$TAG" > .deployed
    docker image prune -af --filter "until=168h" >/dev/null 2>&1 || true
    log "Deployed ${TAG}"
    exit 0
fi

log "Health check failed"
"${COMPOSE[@]}" logs --tail 80 app || true
if [ -n "$PREVIOUS" ]; then
    log "Rolling back to ${PREVIOUS}"
    export IMAGE_TAG="$PREVIOUS"
    "${COMPOSE[@]}" up -d --remove-orphans
    echo "Database backup from before this deploy: backups/pre-${TAG:0:12}.dump"
fi
exit 1
