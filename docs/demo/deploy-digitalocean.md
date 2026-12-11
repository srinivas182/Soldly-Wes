# Deploying the demo site on DigitalOcean (Sprint 14.7)

> **Replaced by the Docker deploy (Sprint 18.7): see [`docs/deploy/docker.md`](../deploy/docker.md).**
> The steps below install everything directly on the droplet and are kept for reference only.

The demo site is a normal Soldly install with demo mode on. Nothing it does reaches a real person
or service (see `docs/sprints/sprint-14x-demo-readiness.md`). These steps put it on one droplet in
Sydney; the live site will use the full setup later.

## What to create (SYD1)

| Item | Suggested size | Notes |
| --- | --- | --- |
| Droplet, Ubuntu 24.04 | 2 vCPU, 4 GB RAM | Region **SYD1** (Australian data residency) |
| Managed PostgreSQL 16 | Basic, 1 GB | Or PostgreSQL on the droplet for a demo. Add the droplet as a trusted source |
| Managed Redis (Valkey) | Basic | Or Redis on the droplet |
| Spaces bucket (optional) | `soldly-demo` in SYD1 | Without it, photos are stored on the droplet's disk |
| A domain name | e.g. `demo.soldly.com.au` | An A record pointing at the droplet |

What's needed from you: a DigitalOcean API token or access to the team, the domain's DNS, and
(optional) AWS keys for Bedrock in Sydney if the demo should use the real AI instead of samples.

## Server setup

```bash
# PHP 8.3 with the extensions Soldly uses, Node 22, Caddy, Redis client, PostgreSQL client
sudo apt update && sudo apt install -y php8.3-fpm php8.3-cli php8.3-pgsql php8.3-redis php8.3-gd php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath php8.3-ftp unzip git caddy postgresql-client supervisor \
  ffmpeg  # listing reels (Sprint 16.4)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo bash - && sudo apt install -y nodejs
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer

sudo mkdir -p /var/www && cd /var/www
sudo git clone https://github.com/srinivas182/Soldly-Wes.git soldly && cd soldly
composer install --no-dev --optimize-autoloader
npm ci && npm run build:ssr
cp .env.example .env && php artisan key:generate
```

## `.env` for the demo

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://demo.soldly.com.au

SOLDLY_DEMO=true
SOLDLY_DEMO_ALLOWED_IN_PRODUCTION=true   # demo mode refuses production without this
SOLDLY_DEMO_DATA=true

DB_CONNECTION=pgsql
DB_HOST=...            # managed database host
DB_PORT=25060
DB_DATABASE=soldly
DB_USERNAME=...
DB_PASSWORD=...
DB_SSLMODE=require

REDIS_HOST=...         # managed Redis host
REDIS_PASSWORD=...
REDIS_PORT=25061
REDIS_SCHEME=tls
QUEUE_CONNECTION=redis
CACHE_STORE=redis
SESSION_DRIVER=redis

# AI: leave "none" for sample answers, or use the real Claude on Bedrock in Sydney
AI_DRIVER=none
# AI_DRIVER=bedrock
# BEDROCK_ACCESS_KEY_ID=...
# BEDROCK_SECRET_ACCESS_KEY=...

# Optional: photos in Spaces
# LISTING_STORE=spaces
# SPACES_KEY=... SPACES_SECRET=... SPACES_BUCKET=soldly-demo SPACES_REGION=syd1 SPACES_ENDPOINT=https://syd1.digitaloceanspaces.com

# Optional: Stripe test keys make payments go through Stripe's own test mode instead of the demo payment page
# STRIPE_KEY=pk_test_... STRIPE_SECRET=sk_test_...
```

Leave Twilio, SES, portal, CRM and calendar settings empty. Demo mode captures those messages
anyway, but there's no reason to put real keys on a demo server.

## First run

```bash
php artisan storage:link
php artisan soldly:demo:reset --force     # builds the database and the demo world (about 1 to 2 minutes)
php artisan config:cache && php artisan route:cache && php artisan view:cache
```

## Keep it running

`/etc/supervisor/conf.d/soldly.conf`:

```ini
[program:soldly-queue]
command=php /var/www/soldly/artisan queue:work redis --sleep=1 --tries=3 --max-time=3600
user=www-data
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autorestart=true

[program:soldly-ssr]
command=php /var/www/soldly/artisan inertia:start-ssr
user=www-data
autorestart=true
```

Cron for the scheduler (this also runs the nightly reset at 3am Sydney time):

```cron
* * * * * www-data cd /var/www/soldly && php artisan schedule:run >> /dev/null 2>&1
```

`/etc/caddy/Caddyfile`:

```caddyfile
demo.soldly.com.au {
    root * /var/www/soldly/public
    encode zstd gzip
    php_fastcgi unix//run/php/php8.3-fpm.sock
    file_server
}
```

Then run `sudo chown -R www-data:www-data storage bootstrap/cache`, `sudo systemctl reload caddy`,
and `sudo supervisorctl reread && sudo supervisorctl update`.

## Updating the demo

```bash
cd /var/www/soldly && git pull && composer install --no-dev -o && npm ci && npm run build:ssr
php artisan soldly:demo:reset --force && php artisan config:cache && php artisan route:cache
sudo supervisorctl restart all
```

## Checks after deploying

- `https://demo.soldly.com.au/login` shows the "Try Soldly" buttons and the yellow demo banner.
- `curl -I https://demo.soldly.com.au` returns `X-Robots-Tag: noindex, nofollow`.
- Sign in as the agent, reply to a buyer, then open **Messages sent**: the reply is there.
- Photos: the seeder downloads sample photos from Unsplash (free licence). If the server can't
  reach it, drawn placeholders are used instead. Rerun the reset once the network allows it.
