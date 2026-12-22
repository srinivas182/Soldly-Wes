#!/usr/bin/env bash
# Agency lock (Sprint 49.2b): the app connects to PostgreSQL as its own user, so the row-level security
# policies apply to it. The database owner (today's DB_USERNAME, a superuser) ignores them.
#
#   cd /opt/soldly && ./create-app-db-user.sh
#
# 1. Creates the user soldly_app (no superuser, no bypassing row security) with a long random password,
#    gives it the data (read, add, change, delete) but not the tables, and the same on future tables.
# 2. Checks it can sign in and is limited as it should be.
# 3. Changes .env: the app uses soldly_app; the owner is kept as DB_OWNER_USERNAME / DB_OWNER_PASSWORD
#    for migrations, backups and the go-live reset (deploy.sh, backup.sh and go-live-reset.sh use it).
# 4. Restarts the app. The lock itself stays as AGENCY_DB_LOCK says (start with observe; see cell.md).
#
# Safe to run again: an existing soldly_app gets a new password and the grants again. Passwords are never
# printed. To undo: put DB_USERNAME/DB_PASSWORD back to the DB_OWNER_ values and restart.
set -euo pipefail
cd "$(dirname "$0")"
COMPOSE=(docker compose -f compose.yml)
# Sprint 53.5: restart on the version that was deployed, never an old "latest" copy.
if [ -s .deployed ]; then export IMAGE_TAG="$(cat .deployed)"; fi
APP_USER="${APP_DB_USER:-soldly_app}"

env_value() { grep -E "^$1=" .env | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

set_env() { # key value: replaces or adds the line, keeping the file's permissions
    local key="$1" value="$2" tmp
    tmp="$(mktemp .env.XXXXXX)"
    chmod --reference=.env "$tmp"
    grep -vE "^${key}=" .env > "$tmp" || true
    printf '%s="%s"\n' "$key" "$value" >> "$tmp"
    mv "$tmp" .env
}

OWNER="$(env_value DB_OWNER_USERNAME)"
OWNER_PASSWORD="$(env_value DB_OWNER_PASSWORD)"
if [ -z "$OWNER" ]; then
    OWNER="$(env_value DB_USERNAME)"
    OWNER_PASSWORD="$(env_value DB_PASSWORD)"
fi
DATABASE="$(env_value DB_DATABASE)"
[ -n "$OWNER" ] && [ -n "$DATABASE" ] || { echo "DB_USERNAME and DB_DATABASE must be in .env." >&2; exit 1; }
[ "$OWNER" != "$APP_USER" ] || { echo "The owner is already ${APP_USER}; nothing to do." >&2; exit 1; }

PASSWORD="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9' | cut -c1-40)"

echo "==> Creating ${APP_USER} (owner stays ${OWNER})"
"${COMPOSE[@]}" exec -T pgsql psql -v ON_ERROR_STOP=1 -q -U "$OWNER" -d "$DATABASE" \
    -v app="$APP_USER" -v pw="$PASSWORD" -v owner="$OWNER" -v db="$DATABASE" <<'SQL'
SELECT format('CREATE ROLE %I LOGIN', :'app') WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = :'app') \gexec
ALTER ROLE :"app" WITH LOGIN PASSWORD :'pw' NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE;
GRANT CONNECT ON DATABASE :"db" TO :"app";
GRANT USAGE ON SCHEMA public TO :"app";
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO :"app";
GRANT USAGE, SELECT, UPDATE ON ALL SEQUENCES IN SCHEMA public TO :"app";
GRANT EXECUTE ON ALL FUNCTIONS IN SCHEMA public TO :"app";
ALTER DEFAULT PRIVILEGES FOR ROLE :"owner" IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO :"app";
ALTER DEFAULT PRIVILEGES FOR ROLE :"owner" IN SCHEMA public GRANT USAGE, SELECT, UPDATE ON SEQUENCES TO :"app";
ALTER DEFAULT PRIVILEGES FOR ROLE :"owner" IN SCHEMA public GRANT EXECUTE ON FUNCTIONS TO :"app";
SQL

echo "==> Checking ${APP_USER} signs in and is limited"
CHECK="$("${COMPOSE[@]}" exec -T -e PGPASSWORD="$PASSWORD" pgsql psql -h 127.0.0.1 -U "$APP_USER" -d "$DATABASE" -tAc \
    "SELECT rolsuper::text || ',' || rolbypassrls::text || ',' || (SELECT count(*) FROM users)::text FROM pg_roles WHERE rolname = current_user")"
case "$CHECK" in
    false,false,*) echo "    OK: not a superuser, cannot bypass row security, can read the data." ;;
    *) echo "    ${APP_USER} is not limited as expected (${CHECK}). .env is unchanged." >&2; exit 1 ;;
esac

echo "==> Switching the app to ${APP_USER} in .env"
set_env DB_OWNER_USERNAME "$OWNER"
set_env DB_OWNER_PASSWORD "$OWNER_PASSWORD"
set_env DB_USERNAME "$APP_USER"
set_env DB_PASSWORD "$PASSWORD"
grep -q '^AGENCY_DB_LOCK=' .env || set_env AGENCY_DB_LOCK observe

echo "==> Restarting the app"
"${COMPOSE[@]}" up -d --no-deps app queue queue-long scheduler ssr
echo "Done. The app now uses ${APP_USER}. Watch storage/logs/agency-lock-*.log for a week (AGENCY_DB_LOCK=observe),"
echo "then set AGENCY_DB_LOCK=on and restart (docs/deploy/cell.md, 'Switching on the agency lock')."
