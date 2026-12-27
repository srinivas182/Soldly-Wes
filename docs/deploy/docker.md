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

### Another test project on this server

The edge reads every `*.caddy` file in `/opt/soldly/sites` (empty by default), so a second project can use ports 80 and 443
through it. The test site of Social Real Estate (stage.socialrealestate.ai) puts `sre.caddy` there with its own set-up script.
To take it away: remove that file, then `docker compose -f compose.yml restart edge`. Testing only: remove it before this
server goes live.

## Backups, restores and alerts (Sprint 22.3)

**Nightly backup.** `backup.sh` runs at 16:30 UTC (2:30 or 3:30 am in Sydney). It saves the database
and the uploaded files (photos, documents, logos) to `/opt/soldly/backups/nightly`, keeps 14 nightly
and 8 weekly (Sunday) copies, and writes the result to `backups/last-backup.json`. The schedule is
installed by `install-cron.sh`, which every deploy runs. A database backup is also taken before every
deploy (`backups/pre-<commit>.dump`).

**Copy off the droplet.** Backups on the droplet are lost with it. Create a DigitalOcean Spaces bucket
in **SYD1** (Australian data stays in Australia), a Spaces access key, and add to `.env`:

```
BACKUP_S3_BUCKET=soldsolo-backups
BACKUP_S3_KEY=...
BACKUP_S3_SECRET=...
```

Set a lifecycle rule on the bucket to delete files after 35 days.

**Restore test.** On the 1st of each month, `restore.sh --test` restores the newest backup into a
throwaway database and checks it has accounts, listings and migrations. The result is in
`backups/last-restore-test.json` and `backups/restore-test.log`. Run it any time:

```
cd /opt/soldly && ./restore.sh --test
```

**Real restore.** `./restore.sh backups/nightly/db-<date>.dump [backups/nightly/files-<date>.tgz]`
asks you to type RESTORE, backs up the current state first, then replaces the live database (and
files). Run `./deploy.sh $(cat .deployed)` afterwards if the backup is from an older version.

**Health and uptime.** `https://soldsolo.com.au/health` reports the database, cache and storage
(these decide the status) and, under `operations`, whether the scheduler ran in the last five
minutes, how many background jobs failed in the last hour, and whether last night's backup worked.
The **Uptime** GitHub workflow checks it every 15 minutes; a failure emails the repository owner.

**Error emails.** In production, an error on the site or a background job that gives up emails
`SOLDLY_ALERTS_EMAIL` (or the support email), at most once an hour for each distinct error, with
where it happened but never form contents.

## Going live on this droplet (go-live reset)

The test droplet becomes the live site (owner, 18 Dec 2026). In this order, on the droplet in `/opt/soldly`:

1. **Turn the demo off** in `.env`: `SOLDLY_DEMO=false`, and delete the `SOLDLY_TEST_TWO_FACTOR_CODE` line. Delete
   or move any `.env.bak*` copies. Restart: `./deploy.sh "$(cat .deployed)"`.
2. **Super admins:** at least one super admin with a real email (not `.test`) must exist; it is the one sign-in kept.
   After the reset it is asked to set up two-step login with an authenticator app.
3. **Reset:** `./go-live-reset.sh`. It backs up the database and files (`backups/nightly`, and to Spaces when
   `BACKUP_S3_BUCKET` is set), then `php artisan soldly:go-live:reset` lists what it deletes and keeps and asks for
   the site's address to be typed. It runs once; a second run is refused.
   - **Deleted:** every account except the super admins, agencies, agents, sellers, buyers, listings, enquiries,
     offers, orders, payments, messages, contacts, campaigns, imports, partners, developers, test promo codes, the
     audit log, and their files (photos, documents, logos, reels).
   - **Kept:** platform settings and integrations (Stripe, email, AI keys), plans and pricing, Soldly's own
     storefront and its packages, head office's Academy courses, suburbs, portals, the conveyancer and letterbox
     directories, pay-at-settlement partners, marketing and site templates, the main website's pages, What's new,
     reel music, and the super admins with their passwords.
4. **Agency lock user (optional, recommended):** `./create-app-db-user.sh` gives the app its own database user so the
   agency lock applies (see [cell.md](cell.md), "Switching on the agency lock"). Starts in `observe`.
5. **Check:** sign in as the super admin, set up two-step login, check Admin → Plans & pricing and Integrations, put
   in the Stripe live keys, and place a test order with a real card (refund it from Admin → Billing).

To undo the reset: `./restore.sh backups/nightly/db-<time>.dump` and the matching `files-<time>.tgz`.
