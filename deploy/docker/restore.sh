#!/usr/bin/env bash
# Restores a backup on the droplet (Sprint 22.3).
#   ./restore.sh --test                      Restore the newest database backup into a throwaway
#                                            database and check it, without touching the live site.
#   ./restore.sh <db.dump> [files.tgz]       Replace the live database (and uploaded files) with a
#                                            backup. Asks you to type RESTORE first.
set -euo pipefail
cd "$(dirname "$0")"
COMPOSE=(docker compose -f compose.yml)
# Sprint 53.5: restart on the version that was deployed, never an old "latest" copy.
if [ -s .deployed ]; then export IMAGE_TAG="$(cat .deployed)"; fi

if [ "${1:-}" = "--test" ]; then
    DUMP="$(ls -1t backups/nightly/db-*.dump backups/pre-*.dump 2>/dev/null | head -n1)"
    [ -n "$DUMP" ] || { echo "No backup found."; exit 1; }
    NAME="soldsolo-restore-test-$$"
    docker run -d --rm --name "$NAME" -e POSTGRES_PASSWORD=test -e POSTGRES_DB=restore postgis/postgis:16-3.4 >/dev/null
    trap 'docker rm -f "$NAME" >/dev/null 2>&1 || true' EXIT
    for _ in $(seq 1 60); do docker exec "$NAME" pg_isready -U postgres -d restore >/dev/null 2>&1 && break; sleep 2; done
    docker exec -i "$NAME" pg_restore -U postgres -d restore --no-owner --no-privileges < "$DUMP" || true
    USERS="$(docker exec "$NAME" psql -U postgres -d restore -Atc 'select count(*) from users')"
    LISTINGS="$(docker exec "$NAME" psql -U postgres -d restore -Atc 'select count(*) from listings')"
    MIGRATIONS="$(docker exec "$NAME" psql -U postgres -d restore -Atc 'select count(*) from migrations')"
    echo "Restore test of $DUMP: $USERS accounts, $LISTINGS listings, $MIGRATIONS migrations."
    [ "$MIGRATIONS" -gt 0 ] && [ "$USERS" -gt 0 ] || { echo "Restore test FAILED"; exit 1; }
    printf '{"ok":true,"tested_at":"%s","file":"%s","users":%s,"listings":%s}\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$DUMP" "$USERS" "$LISTINGS" > backups/last-restore-test.json
    echo "Restore test passed."
    exit 0
fi

DUMP="${1:?usage: restore.sh --test | restore.sh <db.dump> [files.tgz]}"
FILES="${2:-}"
[ -f "$DUMP" ] || { echo "No such file: $DUMP"; exit 1; }
echo "This replaces the LIVE database${FILES:+ and uploaded files} with $DUMP${FILES:+ and $FILES}."
echo "A backup of the current state is taken first."
read -r -p "Type RESTORE to continue: " answer
[ "$answer" = "RESTORE" ] || { echo "Stopped."; exit 1; }

./backup.sh
"${COMPOSE[@]}" stop app queue scheduler
"${COMPOSE[@]}" exec -T pgsql sh -c 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --clean --if-exists --no-owner' < "$DUMP"
if [ -n "$FILES" ]; then
    "${COMPOSE[@]}" run --rm --no-deps -T --entrypoint sh app -c 'rm -rf /app/storage/app && tar xzf - -C /app/storage' < "$FILES"
fi
"${COMPOSE[@]}" up -d
echo "Restored. Check the site, then run: ./deploy.sh \$(cat .deployed) to re-run migrations if needed."
