# Launch check (Sprint 32.4)

What we test before going live, how to run it, what it found, and what still waits on others.

## 1. The two checks

| Check | What it covers | How to run |
|---|---|---|
| `php artisan soldly:launch:check` (add `--live` for the public launch) | Settings and services: production mode, https, demo off, legal details, real email, partner agency, Stripe, text messages, AI (the Claude API, or Bedrock only in Sydney), error emails, off-droplet backups, Soldly's REA and Domain accounts, socialrealestate.ai, the SRE statement email and package cost, the public address matching the brand domain, old addresses redirecting after the move, the scheduler running, a super admin with two-step login | On the server: `docker compose exec app php artisan soldly:launch:check --live` |
| `tests/e2e/journeys.py` | A real browser signs in as each role and opens the main pages: visitor (18 pages), private seller (5), agency principal (11), agent (4), super admin (7). It also checks the security headers and that public pages fit a 375 px phone screen | See section 2 |

For every page the journeys check: it loads (no error status, not sent back to sign-in), no browser
console errors, exactly one main heading, every image has alt text, every button and link has a
name, every form field has a label, the page language is set, and it loads in under 4 seconds.
These are the automatic parts of WCAG 2.2 AA; keyboard use and screen-reader wording still get a
manual pass (section 4).

## 2. Running the journeys

```
pip install playwright && playwright install chromium
BASE_URL=https://staging.soldly.com.au \
ADMIN_EMAIL=<a super admin> ADMIN_PASSWORD=<their password> TWO_FACTOR_CODE=<current code> \
python tests/e2e/journeys.py report.md
```

- Run it on the demo or staging site, which has the demo accounts (kate, jess, sam; see the beta
  runbook). On the demo site set `SOLDLY_TEST_TWO_FACTOR_CODE` so the admin step has a fixed code.
- The script only reads pages. It doesn't buy, send or change anything, so it is safe to run again.
- Exit code 1 means a page didn't open at all; "check" rows in the report list what to fix.

## 3. Results (13 December 2026, local copy of the demo site)

**51 of 51 checks clean**: 45 pages across the five roles, the security headers, and 5 public pages
on a phone. Pages loaded in 0.7 seconds on the median, 0.85 seconds at most (local server, no
caching).

Fixed or confirmed during the run:

- The launch check kept results between runs in one process, so a second run could still report an
  old failure. It now starts fresh each time.
- The agent website page is only for network members. Ordinary agents get "not found", and the link
  to it only shows on the network page, so this is correct.
- Some links inside collapsed sections first looked unnamed. They have text, and the check now reads
  it correctly.

The run on staging, with the edge server, also confirms HSTS, `nosniff` and the referrer policy,
which the edge server adds. Run it there and attach the report before the switch.

## 4. The rest of the launch list

| Item | Where it stands |
|---|---|
| Security headers | App adds frame, content and permissions policies; the edge server adds HSTS, nosniff, referrer policy. Checked by the journeys. |
| Rate limits | Password sign-in and two-step codes (5 tries, then a wait), sign-in codes, public forms, estimates, checkout, AI copilot, address lookup and the studio are limited (covered by feature tests). |
| Backups and a restore test | Nightly backups; `deploy/docker/restore.sh` restores one. Do one restore to a spare droplet before launch and note the date here. |
| Error alerts | `SOLDLY_ALERTS_EMAIL` (launch check row "Error emails"). |
| Queues and schedules | Launch check row "Scheduler running"; required with `--live`. |
| Accessibility | Automatic checks above. Manual pass before launch: keyboard only through sign-up, listing and checkout; a screen reader on the home page and listing page. |
| Legal pages | Privacy policy and terms follow the brand name; a lawyer review is still needed (row "Legal pages reviewed"). |
| Data residency | Droplet, database, backups and Spaces in Sydney (SYD1); AI is the Claude API (owner decision); Bedrock only in `ap-southeast-*`. |

## 5. Waiting on others

- Soldly's own REA and Domain agency accounts, entered on the partner agency (needed before
  "through Soldly" listings go out; required with `--live`).
- socialrealestate.ai: the packages, orders, accounts, listing-change and statement endpoints. The
  stand-ins work until then.
- socialrealestate.ai's accounts email address for the monthly statement, and the per-package amount.
- A lawyer's check of the ad wording for listings sent through Soldly's portal accounts, and of the
  terms and privacy policy.
- The date for the move to soldly.com.au (follow `docs/deploy/move-to-soldly.md`).
