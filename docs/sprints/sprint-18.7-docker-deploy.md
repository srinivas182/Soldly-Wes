# Sprint 18.7: Docker deploy from GitHub

Status: built (11 December 2026). The owner asked to stop CloudPanel on the Sydney droplet and
deploy Soldly from GitHub, on Docker like MCS's other projects. Domain: soldsolo.com.au.

## What's in it

| Item | Where |
| --- | --- |
| One app image for all roles: web (FrankenPHP), queue, scheduler, SSR; includes ffmpeg and Node | `Dockerfile`, `deploy/docker/entrypoint.sh`, `deploy/docker/frankenphp.Caddyfile`, `deploy/docker/php.ini` |
| Production compose: edge Caddy with on-demand HTTPS, app, 2 queue workers, scheduler, SSR, PostGIS, Redis (password) | `deploy/docker/compose.yml`, `deploy/docker/Caddyfile` |
| Deploy script: backup, pull, migrate, first-deploy demo build, restart, health check, automatic rollback | `deploy/docker/deploy.sh` |
| One-time server setup: stop CloudPanel, Docker, swap, firewall, deploy user and key, `.env` with fresh secrets | `deploy/docker/bootstrap-server.sh`, `deploy/docker/env.production.example` |
| GitHub Actions: build and push to GHCR on merge to main, then deploy over SSH; image test-built on PRs that change it | `.github/workflows/deploy.yml` |
| App: trust the edge proxy's forwarded headers when `TRUSTED_PROXIES` is set | `AppServiceProvider`, `config/soldly.php` |
| App: SSR address from `INERTIA_SSR_URL` | `config/inertia.php` |
| App: certificates allowed for the developer portal host too | `OwnDomains::tlsAllowed` |
| Runbook | `docs/deploy/docker.md` |

## Checks

- [x] `TrustedProxiesTest`: forwarded https and client IP ignored by default, honoured with `*` or a list.
- [x] `OwnDomainsTest`: the developer portal host gets a certificate.
- [x] Image build and smoke test (PHP extensions, `artisan about`, Node, ffmpeg, built assets) run in the Deploy workflow on this PR.
- [ ] First deploy to soldsolo.com.au once the secrets are in GitHub.
