# Sprint 22: hardening and the beta launch

| Sub-sprint | What |
|---|---|
| 22.1 Security review | Dependencies, headers, access to every route, rate limits, proxy headers |
| 22.2 Performance | Load test of the busy pages, indexes, caching |
| 22.3 Operations | Backups with a tested restore, monitoring and error alerts |
| 22.4 Beta launch | Runbook, feedback button, switching off demo mode |

## 22.1 Security review

**Market leaders.** Mantis, Rex and VaultRE publish little beyond "bank-grade security"; realestate.com.au
and Domain run bug bounties. For a platform holding sellers' and buyers' personal information under
the Privacy Act, we check and record each item below and keep tests that fail if it regresses.

**Findings and fixes.**

| Area | Finding | Fix | Guarded by |
|---|---|---|---|
| PHP packages | Laravel 12.75 had six medium advisories, two about `X-Forwarded-Prefix` changing generated links (password reset links) behind a trusted proxy, plus an open redirect and an operator-injection issue. | Laravel 12.77.0 and Symfony 7.4.26 (patch updates). | `composer audit` clean |
| Proxy headers | `TRUSTED_PROXIES=*` trusted every forwarded header, including `X-Forwarded-Prefix`, which Caddy passes on from visitors. | Only `For`, `Host`, `Port` and `Proto` are trusted; the edge strips `X-Forwarded-Prefix`. | `TrustedProxiesTest` |
| JavaScript packages | 13 advisories (2 critical) in packages shipped to browsers, all indirect. | `npm audit fix`: none left in production packages. 8 moderate remain in lint tooling only (not shipped). | `npm audit --omit=dev` clean |
| Clickjacking | No frame protection: another site could frame SoldSolo sign-in or admin pages. | `X-Frame-Options: SAMEORIGIN` and `frame-ancestors 'self'`; also `object-src 'none'`, `base-uri 'self'`. | `SecurityHeadersTest` |
| Browser features | No permissions policy. | Camera off, microphone only for SoldSolo (Copilot voice), location for "near me", others off. | `SecurityHeadersTest` |
| Access control | Checked every route in the admin, agency, agent and designer areas (over 150). | None found open: all refuse buyers, agency principals (admin routes) and visitors. `designer/apply` is open to signed-in people by design. | `RouteAccessSweepTest` (fails for any new unprotected route) |
| Brute force | Sign-in, two-step codes and sign-in codes were limited; forgot-password and reset-password were not. | Forgot-password uses the public-forms limit (5 a minute, 50 a day per address); reset-password 10 a minute. | `SecurityHeadersTest` |
| Sessions | Secure, HTTP-only, SameSite=Lax cookies in production; debug off; Redis sessions. | No change. | Server template |
| Raw HTML | Seven places insert HTML. | All are server-generated (pagination, QR codes) or escaped (`AgentBranding::signature`); text emails are plain text. No change. | Review |

**Still to do before go-live (not code):** turn off demo mode and the test two-step code; set the
legal entity, ABN and partner agency (see sprint 20.3); rotate the Stripe, portal and mail keys into
the server only.

## 22.2 Performance

**Market leaders.** realestate.com.au and Domain serve property pages in well under a second at
national scale; Mantis storefronts are server-rendered pages. Property pages matter most: portals,
search engines and social posts send people straight to them.

**What we checked and changed.**
- **Database queries per page** (demo data plus 60 live listings, caches warm): agency home and help
  pages under 10, storefront home about 19, homes list under 15, property page 32 before and 19
  after, estimate under 10.
- **Fix:** the property page looked up each of 14 currencies' exchange rates separately for the
  "price in your currency" list. Rates are now read in one query and cached for an hour (they
  change once a day), and the cache is cleared when the daily rates arrive.
- **Indexes:** the common lookups (listings by agency, seller, status, suburb, postcode and price;
  enquiries, conversations, messages, notifications, funnel and audit records) are already indexed.
  No changes.
- **Server:** opcode cache (256 MB, no file checks), and config, routes, views and events cached at
  container start. No changes.
- **Load test:** `deploy/loadtest/public-pages.js` (k6) browses the agency home, storefront home,
  homes list, a property page and the estimate page with random pauses, ramping to 30 visitors for
  two minutes. It passes if under 1% of requests fail and 95% of pages load in under 0.8 seconds
  (property pages 1 second). Run it from GitHub: Actions > Load test > Run workflow; the summary is
  attached to the run.

**Tests.** `QueryBudgetTest` sets a query budget for each busy public page, so a change that adds a
query per listing or per currency fails in CI.

## 22.3 Operations

**Market leaders.** Mantis, Rex and VaultRE run on managed cloud hosting with backups and on-call
teams. SoldSolo runs on one droplet, so the same protections are built in and documented.

**Findings.** Backups were only taken before a deploy, uploaded files were never backed up, and every
copy sat on the droplet; nothing checked that a backup could be restored; nothing told the team
about errors, failed background jobs or a stopped scheduler.

**What we built.**
- `backup.sh`: nightly database and uploaded-files backup, 14 nightly and 8 weekly copies, optional
  copy to a DigitalOcean Spaces bucket in Sydney, result in `last-backup.json`.
- `restore.sh --test`: monthly automatic restore into a throwaway database with checks;
  `restore.sh <dump> [files]` for a real restore with a typed confirmation and a backup first.
- `install-cron.sh`, run by every deploy, schedules both.
- `/health` gains an `operations` section: scheduler heartbeat (set every minute), failed jobs in the
  last hour, and backup freshness (30 hours). It does not change the status, so deploys are not
  rolled back while the scheduler starts.
- **Uptime** workflow every 15 minutes: both sites answer, health is ok, the scheduler and backup
  are not stale, fewer than 20 failed jobs an hour.
- **Error emails** (`ErrorAlerts`): production errors and failed background jobs email the team, at
  most once an hour per error, without form contents; 404s, validation and sign-in refusals ignored.

**Tests.** `OperationsHealthTest` (3). Shell scripts are syntax-checked; the image smoke test covers
the compose change.

**For you to do on the server:** create the Spaces bucket and key (SYD1), add the `BACKUP_S3_*`
lines and `SOLDLY_ALERTS_EMAIL` to `/opt/soldly/.env`. The next deploy installs the schedule.

## 22.4 Beta launch

**Market leaders.** Mantis onboards new agencies with a call and a checklist; Rex and VaultRE run
beta programmes with in-app feedback widgets. We combine both: a written runbook, a command that
checks the settings, and a feedback button.

**What we built.**
- `php artisan soldly:launch:check` (and `--live`): checks production mode, https, demo mode off,
  test code removed, company name and ABN, real contact addresses, real email sending, the partner
  agency and its licence, Stripe keys (live keys for `--live`), bot protection, error emails, off-site
  backups and a super admin with two-step login. Plain "what to do" for each; fails until ready.
- `php artisan soldly:launch:fresh`: clears the demo data (refuses while demo mode is on), keeping
  SoldSolo staff and their sign-in, and seeds only what SoldSolo ships with.
- **Feedback button** (`SOLDLY_BETA_FEEDBACK=true`): on every signed-in page, a short form (problem,
  idea or question) that sends the page address too. It lands in Admin > Enquiries > Beta feedback
  and is emailed to the team.
- `docs/launch/beta-runbook.md`: settings, inviting testers, the daily routine, going live and
  what to do when something goes wrong.

**Why the demo must be off for the beta.** Demo mode rebuilds everything at 3am and keeps emails
in "Messages sent", so testers' work would vanish and they would never get emails.

**Tests.** `BetaLaunchTest` (4), `feedback-button.test.tsx` (2).

## 22.5 Load test results and timing

**First run (11 Dec 2026, 20 visitors for 3 minutes from GitHub's US machines):** 620 requests,
0 errors, every page answered 200. 95% of requests took under 1.12 s and the fastest 0.77 s, which
crossed the 0.8 s target. Two problems with the test itself: the property step never ran (links in
the page data are written `\/property\/…`), and from the US every request includes about 0.4 s of
travel to Sydney and back, so the numbers mix network time with SoldSolo's own time.

**What we changed.**
- `ServerTiming` middleware adds `Server-Timing: app;dur=<ms>` (no details), so the load test, the
  browser's developer tools and monitoring can see SoldSolo's own time.
- The load test records that as `app_time` and sets its targets on it (95% under 0.5 s, property
  pages 0.6 s); the total time target is 1.5 s because the test runs from the US. It also fetches
  `/up` as a baseline for network time, and finds property links in the page data.

**Tests.** `SecurityHeadersTest` checks the Server-Timing header.
