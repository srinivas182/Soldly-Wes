#!/bin/sh
# Soldly container entrypoint (Sprint 18.7). One image, four roles:
#   web        FrankenPHP serving the app on :8000
#   queue      queue worker (Redis)
#   scheduler  Laravel scheduler (replaces cron)
#   ssr        React server-side renderer on :13714
# Anything else runs as a command, e.g. `php artisan migrate --force`.
set -e
cd /app

# A fresh storage volume starts empty: make the folders Laravel expects.
mkdir -p storage/app/public storage/app/private storage/app/tmp \
         storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs

# Settings come from the environment at run time, so cache them here rather than in the image.
cache() {
    php artisan config:cache --quiet
    php artisan route:cache --quiet
    php artisan view:cache --quiet
    php artisan event:cache --quiet
}

case "$1" in
    web)
        cache
        exec frankenphp run --config /app/deploy/docker/frankenphp.Caddyfile
        ;;
    queue)
        cache
        exec php artisan queue:work redis --sleep=1 --tries=3 --max-time=3600 --memory=256
        ;;
    queue-long)
        # Videos, imports, newsletters and course building (RunsLong): one at a time, up to an hour each.
        cache
        exec php artisan queue:work redis-long --queue=long --sleep=3 --tries=1 --timeout=3600 --max-time=7200 --memory=512
        ;;
    scheduler)
        cache
        exec php artisan schedule:work
        ;;
    ssr)
        cache
        exec php artisan inertia:start-ssr
        ;;
    *)
        exec "$@"
        ;;
esac
