# SoldSolo beta runbook (Sprint 22.4)

The beta is SoldSolo with real people (Wes, a few agencies and private sellers) but test payments.
The demo is turned off, because it rebuilds itself every night at 3am and does not send real emails.

## 1. Before the beta (one evening)

Run these on the droplet (`ssh deploy@170.64.227.239`, then `cd /opt/soldly`).

1. **Settings.** Edit `.env`:
   - `SOLDLY_DEMO=false`, `SOLDLY_DEMO_DATA=false`, and delete `SOLDLY_TEST_TWO_FACTOR_CODE`.
   - `SOLDLY_LEGAL_ENTITY`, `SOLDLY_ABN`, and the three contact emails (real, monitored inboxes).
   - Mail sending: `MAIL_MAILER`, host, user, password and `MAIL_FROM_ADDRESS` (a sender address
     on the soldsolo.com.au domain, with SPF and DKIM set in Cloudflare).
   - Stripe **test** keys: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRETS` (webhook endpoint
     `https://soldsolo.com.au/webhooks/stripe`).
   - `SOLDLY_ALERTS_EMAIL`, the `BACKUP_S3_*` lines, and `SOLDLY_BETA_FEEDBACK=true`.
2. **Restart with the new settings:**
   `export IMAGE_TAG=$(cat .deployed) && docker compose -f compose.yml up -d --force-recreate app queue scheduler ssr`
3. **Clear the demo data** (keeps your admin account and sign-in):
   `docker compose -f compose.yml exec app php artisan soldly:launch:fresh`, then type START.
4. **Partner agency.** Create or invite the licensed partner agency, check its licence in
   Admin > Agencies, then set `SOLDLY_HOUSE_AGENCY_ID` to its number (Admin > Portal directory >
   Portals for SoldSolo's storefront lists the numbers) and restart as in step 2.
5. **Check everything:** `docker compose -f compose.yml exec app php artisan soldly:launch:check`.
   Fix anything marked "needs attention" and run it again until it says "Ready for the beta."
6. **Backups:** `./backup.sh` then `./restore.sh --test`. Both should end with "done" / "passed".
7. **Uptime:** in GitHub, Actions > Uptime > Run workflow. It should go green.

## 2. The team's test accounts (Sprint 27.1)

One command makes a test agency, "Beta Test Realty" (active, licence checked, 90-day trial), and an
account for every role: support staff, principal, admin, two agents, an assistant, a private seller
on SoldSolo Homes, a seller on the test agency's storefront and two buyers.

    docker compose -f compose.yml exec app php artisan soldly:beta:team qa@yourcompany.com --send

Each account is a "+role" alias of the inbox (qa+beta-agent@yourcompany.com), so every email lands
in one inbox. Use `--as=principal:someone@company.com` for a real address per role. `--send`
emails each person a link to choose their password; without it the links are printed (60 minutes,
run again for fresh ones). The super admin stays your own account.

## 3. Inviting testers

| Who | How they start | What to ask them to try |
|---|---|---|
| Wes (owner) | Super admin, created with `php artisan soldly:admin <email>` | The super admin manual, section 6 journeys |
| 2 or 3 agencies | Sign up at soldsolo.com.au/agencies/join (free trial) | Storefront, packages, a listing to the portals |
| 3 to 5 private sellers | homes.soldsolo.com.au, free price estimate | Estimate, sign up, pay (test card 4242 4242 4242 4242), Listing Studio, submit |
| 2 or 3 buyers | Any storefront | Search, save an alert, enquire, book an inspection, make an offer |

Tell testers: payments are test payments (use the card above); listings are real and go to the
portals only after approval; use the **Feedback** button (bottom right) for anything odd.

## 4. During the beta (daily, 10 minutes)

1. Admin > Overview: clear Approvals, Licences to check and Enquiries.
2. Admin > Enquiries > **Beta feedback**: reply to each, set Contacted, and log fixes as issues.
3. Check the error emails and the Uptime workflow; anything red is looked at the same day.
4. Weekly: run the load test (Actions > Load test) after big changes.

## 5. Going live (after the beta)

1. Stripe **live** keys and webhook secret; Turnstile keys; legal pages reviewed
   (`SOLDLY_LEGAL_REVIEWED=true`); `SOLDLY_BETA_FEEDBACK=false` if you no longer want the button.
2. `php artisan soldly:launch:check --live` until it says "Ready to go live."
3. Announce. Keep the daily routine from the super admin manual.

## If something goes wrong

- **Site down:** `docker compose -f compose.yml ps` and `docker compose -f compose.yml logs --tail 100 app`.
  Re-deploy the last good version: `./deploy.sh <commit>` (each deploy prints the previous one).
- **Bad data:** `./restore.sh backups/nightly/db-<date>.dump` (asks you to type RESTORE).
- **Leaked secret:** change it in `.env`, restart (step 1.2), and rotate it at the provider.
