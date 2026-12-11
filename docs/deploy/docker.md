# Deploying Soldly with Docker and GitHub Actions (Sprint 18.7)

Soldly runs on one DigitalOcean droplet in Sydney (SYD1) as Docker containers. GitHub builds
the app image on every merge to `main` and deploys it. Nobody builds anything on the server.

```
merge to main
  └─ GitHub Actions "Deploy"
       ├─ build the image (Dockerfile) → ghcr.io/srinivas182/soldly-wes:<commit>
       └─ ssh deploy@droplet → /opt/soldly/deploy.sh <commit>
            back up the database → pull → migrate → restart → check /health
            unhealthy → back to the previous image (the backup is kept in /opt/soldly/backups)
```

## Containers (`deploy/docker/compose.yml`)

| Container | What it does |
| --- | --- |
| edge | Caddy: HTTPS for every host, free Let's Encrypt certificates issued on first visit |
| app | FrankenPHP serving Soldly on port 8000 (private network only) |
| queue (×2) | Queue workers |
| scheduler | Laravel scheduler (instead of cron) |
| ssr | React server-side rendering for fast first page loads and search engines |
| pgsql | PostgreSQL 16 with PostGIS |
| redis | Cache, sessions and queues |

Data lives in Docker volumes (`pgsql`, `redis`, `storage`, `caddy_data`), so it survives
deploys and restarts. Database backups before each deploy go to `/opt/soldly/backups` (the
last 14 are kept). Copy them off the droplet, or turn on DigitalOcean droplet backups.

## One-time server setup

On the droplet, as root:

```bash
curl -fsSL https://raw.githubusercontent.com/srinivas182/Soldly-Wes/main/deploy/docker/bootstrap-server.sh \
  | bash -s -- soldsolo.com.au you@example.com
```

The script:

- stops and disables CloudPanel and the services it installed (nginx, MySQL, PHP-FPM, Varnish,
  FTP, Redis). They're disabled, not removed. To bring CloudPanel back, run
  `systemctl enable --now clp nginx` (and the others listed in the output).
- installs Docker, adds 2 GB of swap, and opens ports 80 and 443. It closes CloudPanel's 8443.
- creates a `deploy` user and an SSH key for GitHub Actions.
- writes `/opt/soldly/.env` with fresh secrets. Demo mode is on.

At the end it prints the DNS records and the three GitHub secrets.

### DNS for soldsolo.com.au

Add A records pointing at the droplet for these hosts:

- `@` (the platform)
- `www` (redirects to the bare domain)
- `homes` (Soldly's own storefront)
- `developers` (the developer portal)
- `edge` (agencies' own domains point here)
- `*` (agency storefronts, e.g. `harbour.soldsolo.com.au`; the named records above take priority)

Keep every record "DNS only" (grey cloud) in Cloudflare. Caddy issues the certificates, and
agencies' own domains must reach the droplet's real IP through `edge`.

### GitHub secrets

In the repo, go to Settings › Secrets and variables › Actions and add:

| Secret | Value |
| --- | --- |
| `DEPLOY_HOST` | the droplet's IP |
| `DEPLOY_USER` | `deploy` |
| `DEPLOY_SSH_KEY` | the private key the script printed |

Then go to Actions › Deploy › Run workflow, or merge anything to `main`. The first deploy also
builds the demo world, which takes about two minutes.

## Day to day

```bash
ssh deploy@<droplet>
cd /opt/soldly
docker compose ps                                   # what's running
docker compose logs -f app queue                    # logs
docker compose exec app php artisan tinker          # console
docker compose exec app php artisan soldly:demo:reset --force   # rebuild the demo world now
```

- **Changing settings:** edit `/opt/soldly/.env`, then run `docker compose up -d`. The
  containers rebuild their config cache when they start.
- **Redeploying or rolling back:** run the Deploy workflow by hand, or run
  `./deploy.sh <older commit>` on the server.
- **Restoring a backup:**
  ```bash
  docker compose exec -T pgsql pg_restore -U soldly -d soldly --clean < backups/<file>.dump
  ```
- **Going live (not demo):** in `.env`, set `SOLDLY_DEMO`, `SOLDLY_DEMO_ALLOWED_IN_PRODUCTION`
  and `SOLDLY_DEMO_DATA` to `false`. Also fill in the mail (SES), Spaces, Stripe, Turnstile and
  Bedrock settings.

## Notes

- Migrations run before the new version starts. A rollback puts back the old code but not the
  old schema, so keep migrations additive. Restore the pre-deploy backup if a schema change
  must be undone.
- Certificates: Caddy asks the app (`/internal/tls/allow`) before requesting one. That way it
  covers new storefront subdomains and agencies' connected domains automatically, and never
  requests certificates for domains Soldly doesn't serve.
- Scaling: the database and Redis can move to DigitalOcean managed services (change `DB_*` and
  `REDIS_*` in `.env`). The app containers can then run on more droplets behind the edge setup
  in `docs/integrations/own-domains.md`.
