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
# Sprint 53.5 (22 Dec 2026): every later restart keeps this version. The fresh-start script restarted
# the site without a version and Docker fell back to an old "latest" copy, so testers saw old pages.
# The version goes in .env (Docker Compose reads it for IMAGE_TAG) and the new image is also "latest".
IMAGE_REPO="ghcr.io/srinivas182/soldly-wes"
docker tag "${IMAGE_REPO}:${TAG}" "${IMAGE_REPO}:latest" || true
remember_version() {
    if grep -qE '^IMAGE_TAG=' .env; then
        sed -i "s/^IMAGE_TAG=.*/IMAGE_TAG=$1/" .env
    else
        printf '\n# The running version, set by deploy.sh (Sprint 53.5)\nIMAGE_TAG=%s\n' "$1" >> .env
    fi
}
remember_version "$TAG"
"${COMPOSE[@]}" up -d --wait --wait-timeout 120 pgsql redis   # a fresh database takes a while to start

log "Running migrations"
"${COMPOSE[@]}" run --rm --no-deps app php artisan migrate --force --database=owner   # as the database owner (agency lock, 49.2b)
# Takes the untouched agency starter home page off the main site (Sprint 29.2; it was Sprint 19.6's starter).
"${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:site:starter
# HQ's starter Academy courses, the first time only (Sprint 41.1).
"${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:academy:starter

# Every Australian suburb, the first time (Sprint 29.9). A failed download never stops the deploy.
"${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:suburbs:refresh --if-short || true

# The demo world is built on the first deploy, and on every deploy if asked.
# Not when the demo has no demo agencies (SOLDLY_DEMO_WORLD=false, Sprint 52.5): testers start from an empty site.
if grep -qE '^SOLDLY_DEMO=true' .env && ! grep -qE '^SOLDLY_DEMO_WORLD=false' .env && { [ -z "$PREVIOUS" ] || grep -qE '^RESET_DEMO_ON_DEPLOY=true' .env; }; then
    log "Rebuilding the demo world"
    # Refuses (and the deploy carries on) once real accounts are on the site (Sprint 48.6).
    "${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:demo:reset --force || echo "Demo rebuild skipped."
fi
# Sprint 48.8: a demo sign-in for every agency role; only adds what is missing, never resets.
if grep -qE '^SOLDLY_DEMO=true' .env && ! grep -qE '^SOLDLY_DEMO_WORLD=false' .env; then
    "${COMPOSE[@]}" run --rm --no-deps app php artisan soldly:demo:accounts || echo "Demo accounts skipped."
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

# What the deploy log shows about the server after each deploy: backups, disk, cron, containers and
# the launch checklist. Read-only and never fails the deploy; no secrets are printed.
server_check() {
    set +e
    log "Server check"
    # The backups folder is also mounted into the database container, which can leave it owned by
    # root; the nightly backup (run by this user) then can't write. Give it back to this user.
    if [ ! -w backups ] || [ -n "$(find backups ! -user "$(id -u)" -print -quit 2>/dev/null)" ]; then
        "${COMPOSE[@]}" exec -T -u root pgsql chown -R "$(id -u):$(id -g)" /backups \
            && echo "Backups folder given back to $(id -un) so the nightly backup can write."
    fi
    echo "Demo mode: $(grep -qE '^SOLDLY_DEMO=true' .env && echo ON || echo off); nightly demo reset: $(grep -qE '^SOLDLY_DEMO_NIGHTLY_RESET=false' .env && echo paused || echo 'on when demo mode is on')"
    echo "Last backup: $(cat backups/last-backup.json 2>/dev/null || echo 'none yet')"
    echo "Backup log (last lines):"; tail -n 12 backups/backup.log 2>/dev/null | sed 's/^/  /'
    echo "Disk:"; df -h . | sed 's/^/  /'
    echo "Backups folder: $(du -sh backups 2>/dev/null | cut -f1)"
    echo "Docker disk use:"; docker system df 2>/dev/null | sed 's/^/  /'
    echo "Backup schedule: $(crontab -l 2>/dev/null | grep -c 'soldsolo-backups') line(s) in cron"
    echo "Containers:"; "${COMPOSE[@]}" ps --format '  {{.Service}}: {{.Status}}'
    echo "Scheduler (last lines):"; "${COMPOSE[@]}" logs --tail 8 --no-log-prefix scheduler 2>/dev/null | sed 's/^/  /'
    "${COMPOSE[@]}" exec -T app php artisan soldly:launch:check
    # No good backup in the last day: start one now in the background (skipped if the disk is
    # over 90% full, as backup.sh does). /health shows the result within the hour.
    if ! grep -q '"ok":true' backups/last-backup.json 2>/dev/null \
        || [ -z "$(find backups/last-backup.json -mmin -1440 2>/dev/null)" ]; then
        used="$(df -P . | awk 'NR==2 {gsub("%",""); print $5}')"
        if [ "${used:-100}" -lt 90 ]; then
            echo "No good backup in the last day: starting one now."
            setsid nohup ./backup.sh >> backups/backup.log 2>&1 < /dev/null &
        else
            echo "No good backup in the last day, and the disk is ${used}% full: free space first."
        fi
    fi
    set -e
}

if healthy; then
    echo "$TAG" > .deployed
    # Old app images filled the disk (57 GB of 64 GB on 16 Dec): keep one day. A rollback to an
    # older version pulls its image again from the registry.
    docker image prune -af --filter "until=24h" >/dev/null 2>&1 || true
    server_check || true
    log "Deployed ${TAG}"
    exit 0
fi

log "Health check failed"
"${COMPOSE[@]}" logs --tail 80 app || true
if [ -n "$PREVIOUS" ]; then
    log "Rolling back to ${PREVIOUS}"
    export IMAGE_TAG="$PREVIOUS"
    remember_version "$PREVIOUS"
    "${COMPOSE[@]}" up -d --remove-orphans
    echo "Database backup from before this deploy: backups/pre-${TAG:0:12}.dump"
fi
exit 1
