# socialrealestate.ai connection: contract for both teams

Built in Sprint 5 (5.2b on the Soldly side). socialrealestate.ai (SRE) is a property portal built
by MCS. Soldly's private-sale and agency listings feed into it, and agencies (or private sellers)
on a paid SRE plan get a member discount on Soldly.

Owner decisions (9 December 2026):
- SRE is the first destination for every listing, ahead of realestate.com.au.
- Only accounts on a **paid** SRE plan count as members. Members get the discount and their
  listings are fed to SRE automatically. SRE's own listing rules and quotas apply; Soldly shows
  SRE's reasons when it refuses a listing.
- Without a paid SRE plan, users pay Soldly's normal price and can join a paid SRE plan from
  Soldly at any time to start listing there and get the discount.
- Discounts are set by the Soldly team in the admin area. Starting defaults: **20% off agency
  subscriptions and 15% off seller packages** for paid SRE members.
- SRE is live when Soldly goes live.

## How it works

```
Agency or seller on Soldly ──"Connect socialrealestate.ai"──> SRE sign-in (OAuth 2.0)
        │                                                          │
        │<───────── SRE account id + plan (paid or not) ───────────┘
        │
Soldly applies the member price (Stripe coupon) and turns on SRE for new listings
        │
Listing published or changed on Soldly ──signed webhook──> SRE
SRE fetches the full listing from Soldly's Listings API, applies its own rules
SRE reports accepted / live / refused (with reason and ad link) ──> Soldly
Buyer enquiries and daily statistics on SRE ──signed webhook──> Soldly
SRE plan changes (upgraded, lapsed, cancelled) ──signed webhook──> Soldly
```

One integration surface: SRE uses the same Listings API and webhooks every Soldly partner uses
(Sprint 5.3 and 5.4), plus a small partner API on SRE for accounts.

## What Soldly provides (Sprint 5)

| Item | Detail |
| --- | --- |
| API client for SRE | Client ID and secret (OAuth 2.0 client credentials, one-hour tokens), with scopes `listings:read`, `listings:changes`, `webhooks`, `listings:status`. SRE is pre-approved for every linked account. |
| Webhooks to SRE | `listing.published`, `listing.updated`, `listing.under_offer`, `listing.sold`, `listing.withdrawn`. HMAC-SHA256 signature over `timestamp.body` in `Soldly-Signature: t=<unix>,v1=<hex>`; `Soldly-Event-Id` for de-duplication; retried for 24 hours. |
| Listings API | `GET /api/v1/listings/{id}` (full public listing with photo URLs), `GET /api/v1/listings?agency=…&cursor=…`, `GET /api/v1/changes?since=<cursor>` to catch up after downtime. |
| Status endpoint (new, for every partner) | `POST /api/v1/listings/{id}/portal-status` with `{ "status": "accepted" | "live" | "refused" | "removed", "reason": "…", "ad_url": "https://…" }`. Shows on the listing's Portals panel. |
| Inbound webhooks from SRE | `POST /api/v1/partners/sre/events`, verified with the shared signing secret (same header format). |

## What the SRE team builds

### 1. Sign-in for account linking (OAuth 2.0 authorisation code with PKCE)

- `GET https://socialrealestate.ai/oauth/authorize?client_id=soldly&redirect_uri=…&scope=account.link&state=…&code_challenge=…&code_challenge_method=S256`
- `POST https://socialrealestate.ai/oauth/token` (authorisation code → access token for that
  user, used once to read the account id).
- `GET /api/partner/v1/me` with that token → `{ "account_id": "sre_123", "type": "agency" | "individual", "name": "…", "abn": "…" | null }`.

### 2. Account and plan lookup (server to server)

Authenticated with Soldly's own client credentials on SRE (`POST /oauth/token`,
`grant_type=client_credentials`).

`GET /api/partner/v1/accounts/{account_id}` →

```json
{
  "account_id": "sre_123",
  "type": "agency",
  "name": "Harbour Realty",
  "plan": { "code": "agency_pro", "name": "Agency Pro", "paid": true, "status": "active", "renews_at": "2027-01-09" },
  "listing_quota": { "used": 14, "limit": 50 }
}
```

`status` is one of `active`, `past_due`, `cancelled`. Soldly checks every account daily and on
every plan webhook. A member keeps the discount for 7 days after a lapse (grace), then it ends at
the next Soldly renewal, with an email.

### 3. Joining a paid plan from Soldly

`GET https://socialrealestate.ai/join?plan=<code>&partner=soldly&email=…&name=…&return_to=<soldly url>`
pre-fills sign-up. After payment, SRE sends `account.plan_changed` and redirects to `return_to`;
Soldly links the account through step 1 if it is not linked yet.

### 4. Taking listings

- Subscribe to Soldly's webhooks (Soldly sets this up for SRE).
- On each event, fetch `GET /api/v1/listings/{id}` and apply SRE's rules (paid plan, quota,
  content rules). Respond `2xx` to the webhook quickly; do the work in a queue.
- Report the outcome with Soldly's status endpoint: `accepted` when stored, `live` with `ad_url`
  when buyers can see it, `refused` with a plain-English `reason` (for example "Your Agency Basic
  plan allows 10 live listings; you have 10"), `removed` when taken down.
- Use Soldly's listing `id` as the external key, so re-sends update the same SRE listing and an
  agency that also feeds SRE from another CRM is not duplicated (match on agency plus address).
- Features (Sprint 71.1): `features` stays a list of codes. `feature_details` gives each one as
  `{code, label, group, group_label}`, with SRE's own groups (`general`, `indoor`, `outdoor`, `heating_cooling`,
  `accessibility`, `nearby`, `services`) and its wording, so SRE can show them without a mapping table.
  `accessibility_details` is the seller's own text about access, or null.

### 5. Sending back to Soldly

Signed `POST` to `https://soldly.com.au/api/v1/partners/sre/events`:

| Event | Payload |
| --- | --- |
| `account.plan_changed` | `account_id`, `plan` (as above) |
| `enquiry.created` | `listing_id` (Soldly id), `name`, `email`, `phone`, `message`, `created_at` |
| `listing.stats` (daily) | `listing_id`, `date`, `views`, `saves`, `shares`, `video_plays` |

### 6. Packages and orders (Sprint 31.2)

Server to server, with the client-credentials token from section 2.

- `GET /api/partner/v1/packages` returns `{"data": [{"id": "flex", "name": "FlexSale",
  "price_cents": 19900, "summary": "Listed until sold"}]}`. Prices in cents, GST inclusive.
- `POST /api/partner/v1/orders` with `{"listing_id": "<Soldly public id>", "package_id": "flex",
  "agent_email": "...", "agency": "..."}` returns `201 {"id": "ord_1", "status": "ordered"|"active"}`,
  or `422 {"message": "..."}` when the order can't be taken. SRE invoices the agent directly;
  Soldly never collects SRE's money from agents.

### 7. Agent accounts created by Soldly (Sprint 31.3)

Only after the agent agrees on Soldly to sharing the listed details.

- `POST /api/partner/v1/accounts` with `{"name", "email", "phone", "licence", "photo_url", "agency",
  "label": "Soldly agent", "partner": "soldly"}` (fields may be null) returns `201` with the account
  as section 2 returns it (`account_id`, `name`, `plan`). `409` when an account with that email
  already exists; the agent then connects it with section 1.
- `PATCH /api/partner/v1/accounts/{account_id}` with the same fields when the agent's Soldly profile
  changes. `404` means the account is gone; Soldly keeps going.
- Listings an agent with an account leads become readable through the partner API, as their own.

### 8. Listing changes made on SRE (Sprint 31.5)

Send a signed event of type `listing.updated` to the events address, with
`{"listing_id", "changed_at" (ISO 8601), "price_display"?, "status"? (active, under_offer, sold,
withdrawn), "sold_price"?}`. Soldly applies it when `changed_at` is newer than Soldly's last change
to the listing (newest wins), records it in the audit log, and sends the result back to SRE as a
normal listing update. Older changes are answered with `older_than_soldly` and ignored.

### 9. Monthly figures (Sprint 32.1)

`GET /api/partner/v1/statements/{YYYY-MM}` returns `{"lines": [{"reference": "<Soldly order
reference>", "amount_cents": 19900}]}`: what SRE expects Soldly to pay for that month (Australian
time). Soldly matches it line by line with its own statement; the team can upload the same figures
as a CSV (order reference, amount) when the API isn't available. The closed statement is emailed
to `SRE_STATEMENTS_EMAIL` as a PDF and a CSV.

## Privacy and consent

- Linking shows who gets what: listing details as buyers see them go to SRE; seller contact
  details never do. Enquiries from SRE come to Soldly and on to the seller or agency.
- Both privacy notices name the other service.
- The member price is shown next to the normal price on Soldly's pricing pages, with the
  condition (a paid SRE plan).

## Testing

- SRE provides a sandbox with test accounts on paid and unpaid plans.
- Soldly's tests use recorded examples of every request and response above, so either side can
  change without breaking the other unnoticed.

## Soldly-side set-up (built in 5.2b)

1. Environment: `SRE_BASE_URL`, `SRE_CLIENT_ID` (default `soldly`), `SRE_CLIENT_SECRET` (Soldly's
   client on SRE), `SRE_EVENTS_SECRET` (shared secret SRE signs its events with) and
   `SRE_WEBHOOK_URL` (where SRE receives Soldly's listing webhooks).
2. Run `php artisan soldly:sre:install` once. It creates SRE's Listings API client and webhook and
   prints the client ID, client secret and webhook signing secret once, for SRE's secret store.
3. SRE must allow these OAuth redirect URIs: `https://soldly.com.au/agency/socialrealestate/callback`
   and `https://<storefront host>/seller/socialrealestate/callback` (Soldly's own storefront, plus
   agency storefront hosts if their private sellers link accounts).

How Soldly applies membership:
- Member listings: socialrealestate.ai is ticked by default only for members. A non-member can tick
  it; the listing waits with an invitation to join. Members are granted SRE API access to their own
  listings only; losing membership (after the 7-day grace) removes that access.
- Agency price: a Stripe coupon (`sre-member-<percent>`, forever) on the subscription, applied at
  checkout or straight away for existing subscriptions, removed when membership ends (Stripe applies
  that from the next invoice). Changing the percentage in the admin area moves members to the new
  coupon.
- Seller price: on Soldly's own storefront only (agency storefronts set their own prices). The
  member price and a promo code don't add up; the seller gets whichever saves more.
- Enquiries from SRE arrive with source "socialrealestate.ai"; daily statistics are stored per
  listing and day.

## 10. Referral links for SRE members (Sprint 43.2)

SRE shows each member a "Refer Soldly" panel in SRE's own dashboard. Members never need a Soldly login. SRE's
existing API client has the `referrers` scope (added by migration); only that client may call these.

| Call | Detail |
| --- | --- |
| `POST /api/v1/partners/sre/referrers` | Body: `account_id` (SRE's id, `[A-Za-z0-9_-]`, up to 80), `name`, `email`, `consented_at` (ISO 8601, when the member agreed in SRE), `consent_version`, optional `abn` and `gst_registered`. Creates the member's partner record (201) or updates and returns it (200). |
| `GET /api/v1/partners/sre/referrers/{account_id}` | `data`: `code`, `link`, `status` (active or paused), `rate_percent`, `funnel` (clicks, leads, trials, converted, active), `commission` (pending, available, paid cents), `by_month` (last 12 months), `payout_ready`, `currency` AUD. |
| `POST /api/v1/partners/sre/referrers/{account_id}/payout-setup` | Optional `return_url` (https, on SRE's own website). Returns a one-time Stripe link where the member adds their bank details; it expires in minutes, so create it when the member clicks. |

Webhooks to SRE's existing endpoint (same signing and retries as listing webhooks), `data.referrer` is the member's
`account_id`: `referral.lead`, `referral.trial_started` and `referral.converted` (with the referral id and, from the
trial on, the agency's business name), `commission.earned` (`amount_cents`, `available_on`), `commission.paid`
(`amount_cents`, `statement`). The referred person's name and email are never sent.

Rules: SRE members earn the outside-partner rate HQ sets; commission for the life of the subscription unless HQ sets
a term; first link or code used wins; refunds reverse commission; an ABN is needed before payouts; Soldly pays SRE
members directly (SRE never handles Soldly commission). HQ can pause every SRE member's link at once.

## 11. People Soldly refers to SRE (Sprint 43.3)

Soldly's "Join socialrealestate.ai" button opens `{SRE}/join?partner=soldly&referrer=<agency partner code>&email=…&name=…&return_to=…`
(`referrer` only for agencies). SRE credits Soldly with the referral and sends one event per payment a referred member
makes (refunds as negative amounts) to `POST /api/v1/partners/sre/events`:

```json
{"type": "referral.paid", "data": {"account_id": "sre_123", "referrer": "ABCD234", "plan": "Agency Pro", "amount_cents": 20000, "paid_at": "2027-03-10T01:00:00Z"}}
```

`amount_cents` is before GST. Each event id is recorded once. The monthly statement adds these payments (by Sydney
month) to what Soldly's referral fee is worked out on, at the same percentage HQ sets. How SRE rewards the member or
the referring agency is SRE's own decision.
