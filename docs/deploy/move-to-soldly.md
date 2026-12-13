# Moving from soldsolo.com.au to soldly.com.au (Sprint 32.3)

Owner decision (13 December 2026): the switch happens after the Sprint 32.4 staging test passes, on
a date the owner picks. Old addresses redirect for at least two years.

Everything people read comes from two settings, so the rename is configuration, not code:

| Where | Setting | Today | After the move |
|---|---|---|---|
| Server (`/opt/soldly/.env`) | `SOLDLY_BRAND_NAME` | SoldSolo | Soldly |
| Server | `SOLDLY_BRAND_DOMAIN` | soldsolo.com.au | soldly.com.au |
| GitHub repository variables (build) | `SOLDLY_BRAND_NAME`, `SOLDLY_BRAND_DOMAIN` | unset (SoldSolo) | Soldly, soldly.com.au |

Pages are built with the name (`vite.brand.js`); emails, PDFs, invoices, SMS and AI prompts read it
at run time (`App\Support\Brand`). Code, config keys, commands and HTTP headers keep "Soldly".

## 1. Two weeks before

1. Buy or confirm soldly.com.au; add DNS at the registrar:
   - `soldly.com.au`, `www`, `homes`, `developers`: A records to the droplet (170.64.227.239).
   - `*.stores` (if storefronts use a separate base) to the same.
2. Email (Brevo): add soldly.com.au as a sender domain; add its DKIM, SPF (`include:` Brevo) and
   DMARC (`p=none` first) records; wait for "Authenticated"; send a test. Keep soldsolo.com.au
   authenticated too (old replies still arrive).
3. Google Search Console: add the soldly.com.au property (DNS verification).
4. Tell agencies with their own domains: nothing changes for them (their domains point at the edge).

## 2. Staging dry run

On a copy of production with the new settings below and `SOLDLY_LEGACY_HOSTS` pointing staging's
old hosts at its new ones: run Sprint 32.4's journeys, check redirects (`curl -I`), sign-in,
checkout, webhooks and a portal send.

## 3. Switch day (about 30 minutes, low-traffic hour, Sydney time)

1. GitHub: set repository variables `SOLDLY_BRAND_NAME=Soldly` and `SOLDLY_BRAND_DOMAIN=soldly.com.au`.
2. Server `.env`:
   ```
   APP_URL=https://soldly.com.au
   SOLDLY_PLATFORM_DOMAIN=soldly.com.au
   SOLDLY_PLATFORM_ALIASES=127.0.0.1,soldsolo.com.au,www.soldsolo.com.au
   SOLDLY_HOUSE_DOMAIN=homes.soldly.com.au
   SOLDLY_DEVELOPERS_DOMAIN=developers.soldly.com.au
   SOLDLY_STOREFRONT_BASE_DOMAIN=soldly.com.au
   SOLDLY_BRAND_NAME=Soldly
   SOLDLY_BRAND_DOMAIN=soldly.com.au
   SOLDLY_LEGACY_HOSTS=soldsolo.com.au=soldly.com.au,homes.soldsolo.com.au=homes.soldly.com.au,developers.soldsolo.com.au=developers.soldly.com.au,.soldsolo.com.au=.soldly.com.au
   MAIL_FROM_ADDRESS=noreply@soldly.com.au
   SESSION_DOMAIN=.soldly.com.au
   ```
3. Re-run the latest Deploy workflow (rebuilds pages with the new name, restarts with the new
   settings). Caddy issues certificates for the new hosts on first visit; old hosts keep theirs.
4. Check: `curl -I https://soldsolo.com.au/buy?suburb=manly` gives `301` to
   `https://soldly.com.au/buy?suburb=manly`; sign in; a test listing page; admin Portal health.
5. Update outside services to the new addresses (old ones keep working meanwhile, because
   webhooks, feeds, callbacks and the API are served on old hosts without redirecting):
   - Stripe webhook endpoint `https://soldly.com.au/webhooks/stripe`.
   - realestate.com.au and Domain: feed URLs and webhook addresses; Twilio numbers' webhooks.
   - socialrealestate.ai: `SRE_WEBHOOK_URL` unchanged on their side; give them the new events
     address and OAuth redirect `https://soldly.com.au/agency/socialrealestate/callback`.
   - Google and Microsoft calendar, Meta and LinkedIn OAuth: add the new redirect URIs.
6. Search Console: Change of Address from soldsolo.com.au to soldly.com.au; submit the new sitemap.

Everyone is signed out once (cookies belong to the old domain).

## 4. Rollback

Put the old `.env` values back, clear the GitHub variables, re-run Deploy. Nothing in the database
changes during the switch, so rollback is only settings.

## 5. After

- Keep `SOLDLY_LEGACY_HOSTS` and the old DNS for at least two years.
- After a month with no webhook traffic on old hosts (Portal health, logs), remove old webhook
  addresses from outside services.
- Tighten DMARC to `p=quarantine` once reports are clean.
