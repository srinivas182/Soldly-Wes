# Sprint 5: Portal publishing, private Listings API and switching

Status: **approved by the owner, 9 December 2026, with all eleven decisions** (decisions 9 to 11
added at the owner's request: a 60+ portal directory, socialrealestate.ai first, and every package
able to send everywhere).
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 5 (the private Listings API and the extra
connectors were moved into this sprint by the owner on 8 December 2026). Builds on Sprint 0.5
(outbox, portal tables), Sprint 2 (licence verification and the portal hold), Sprint 3 (listing
studio and media) and Sprint 4 (public listing pages, enquiries and status changes).

## Goal

A listing approved on Soldly appears on realestate.com.au, Domain and the other portals within
minutes, stays in step with every change, and brings buyer enquiries back. Anything a portal would
reject is caught first and explained in plain English with a one-click fix. Agencies can let
partners (their website builder, a buyer-matching app, a CRM) pull their listings and receive
every change pushed within seconds, under the agency's control. Agencies on Mantis, Rex, VaultRE
or AgentBox can move to Soldly in a day without losing their portal history.

## What the requirement needs

From the scope (sections 3 Agency, 7 Listings, 9 Syndication and portals, 10 Integrations and
API, 16 Security) and earlier hand-overs:

1. A REAXML exporter. The mapping is documented in `docs/integrations/reaxml-mapping.md`, but
   the exporter itself was never built in Sprint 1, so it is built here.
2. Sending listings to realestate.com.au and realcommercial.com.au, Domain and
   commercialrealestate.com.au (Allhomes is part of Domain), Homely, view.com.au and REIWA, with
   enquiries coming back where the portal offers it.
3. A REAXML feed address for any other portal.
4. Checks for each portal's rules before sending, and the live status on every listing.
5. An agency Portals page, used after the agency subscribes (realestate.com.au agency ID, Domain
   approval).
6. A private Listings API v1. Partners pull listings and a change feed using private keys
   (OAuth 2.0 client credentials). Webhooks push every new listing, change and sale within
   seconds; they are signed, retried and can be replayed. The agency approves each partner,
   chooses what it can see, sees a delivery log and can switch it off in one click.
7. The "Switch to Soldly" import tool (design in `docs/integrations/switch-to-soldly-import.md`).

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Automated portal feeds to more than 60 portals; enquiries come back automatically from realestate.com.au and Domain, and from other portals by reading their emails; it moves agencies' data across from an old CRM. | Feeds are XML pushed on a schedule, so the agency cannot see per-portal status or why a portal rejected a listing. No published API or webhooks for an agency's own partners. |
| **Rex** | Uploads to any portal that accepts the standard XML (REAXML, REIV, REIWA, Domain, realestate.co.nz) and pushes to realestate.com.au and Domain automatically. Has a partner API under terms. | Its own article says realestate.com.au's only data exchange is XML, which slows updates. Partner access is set up by Rex, not by the agency. |
| **VaultRE (MRI Vault)** | Publishes an open, versioned OpenAPI document and offers webhooks to registered third parties. | Webhooks are arranged by email with VaultRE; retries and ordering are not documented, and the agency has no delivery log or switch. |
| **AgentBox (Reapit)** | The agency's portal uploader to realestate.com.au, Domain, Allhomes, commercialrealestate.com.au and dozens of others. | Its API is closed to approved partners only, so agencies cannot connect their own tools. |
| **realestate.com.au** | Listings arrive as REAXML from approved software providers through its partner platform, with leads and listing statistics sent back. | Each listing provider must be approved by REA, and errors come back as XML reports most CRMs hide from agents. |
| **Domain** | Listing Management API: create or update each listing one at a time, processing reports, enquiries and statistics; webhooks for enquiries, listings and processing reports. Access needs sandbox testing, Domain sign-off and approval by the agency's principal. | The approval steps are manual and slow; the API is limited to the agency's own listings. |
| **Import tools (FeedSync, ProperEasy)** | Read REAXML from a CRM to fill a website or another system. | One-way, with no dry run, no agent matching and no undo. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 5.1 REAXML exporter, portal checks and live status

- **P** REAXML for every category (residential, rental, land, rural, commercial, business), built
  exactly to `reaxml-mapping.md`. Hidden street addresses are sent with `display="no"`; seller
  contact details are never sent; portal unique IDs are stable per agency.
- **A** A check for each portal, run before sending: at least one image, image sizes and formats,
  floor plans as images, required address parts, a price or an explicit hidden price, a valid
  category, licence verified. Each failure is shown in plain English with a one-click link to
  the field in the studio. One portal failing never holds up the others.
- **A** Live status on every listing, per portal: Waiting for approval, Queued, Sending, Live
  (with a link to the ad), Needs a fix (with the reason), Removed. It is shown in the studio, on
  seller home and on the agency's listing view; leaders show this only to their support staff.
- **P** A feed address per agency and portal (`/feeds/reaxml/<token>.xml`) for portals that pull,
  holding the agency's live listings plus recent withdrawals and sales. Keys can be changed in one
  click.

### 5.2 Portal connections and sending

- **P** An agency Portals page, opened after subscribing. It connects realestate.com.au (agency
  ID), Domain (requests the principal's approval through Domain), and Homely, view.com.au and
  REIWA (account ID), and shows each connection's health.
- **P** realestate.com.au and realcommercial.com.au: REAXML sent through REA's partner platform as
  Soldly, an approved listing provider. Leads come back and land in the enquiries table and
  emails from Sprint 4.
- **P** Domain and commercialrealestate.com.au: the Listing Management API (OAuth 2.0 client
  credentials), one listing at a time. Domain's processing reports update the live status;
  enquiries arrive through Domain's webhooks.
- **P** Homely, view.com.au and REIWA: REAXML delivered the way each portal accepts it (an FTP
  upload or the pull feed).
- **A** Sending in seconds: every listing change already goes through the outbox, so a change to
  the price or photos is sent at once, not on an overnight batch. Failed sends retry with
  increasing gaps; after the last try the listing shows Needs a fix and the agency is emailed.
- **A** Private sales on Soldly's own storefront are published under the licensed partner
  agency's portal accounts, as the portals require.
- **P** A portal directory with more than 60 destinations, matching Mantis's list of real
  portals: the main Australian portals, commercial, business-for-sale, rural, land and new-home
  portals, overseas-buyer portals, auction platforms, rental portals and industry networks. Most
  accept REAXML, so the Soldly team adds or changes a destination in the admin area without a
  developer. Each one shows as "available" until that portal confirms Soldly's feed, then
  "ready". Agencies can request one that is missing.
- **A** Every package, including the cheapest, can send to every destination. A new listing goes
  by default to socialrealestate.ai (for paid SRE members) and to the main portals that suit it:
  realestate.com.au first, then Domain, Allhomes, Homely and view.com.au for homes and land;
  realcommercial.com.au and commercialrealestate.com.au for commercial; REIWA in Western
  Australia. The storefront or
  agency turns on and connects any other destination, and can untick any for a listing.

### 5.2b socialrealestate.ai

socialrealestate.ai (SRE) is a property portal built by MCS; Soldly feeds it. The contract both
teams build to is `docs/integrations/socialrealestate-ai.md`.

- **A** SRE is the first destination for every listing, connected live through Soldly's own
  Listings API and webhooks (5.3 and 5.4), not a nightly file. SRE reports each listing as
  accepted, live (with its ad link) or refused (with SRE's reason), shown on the Portals panel.
- **A** "Connect socialrealestate.ai" for agencies (join page and settings) and private sellers:
  sign in to SRE, and Soldly reads the account and plan.
- **A** Members on a paid SRE plan get the member price automatically (defaults: 20% off agency
  subscriptions, 15% off seller packages; the Soldly team changes them in the admin area). Soldly
  checks the plan daily and on SRE's plan webhooks; a lapsed plan keeps the discount for 7 days,
  then it ends at the next renewal, with an email.
- **A** Members' listings go to SRE automatically, under SRE's own rules and quotas.
- **A** Without a paid SRE plan, users pay the normal price, and Soldly offers "Join
  socialrealestate.ai and save 20%" with a pre-filled sign-up; the discount starts once SRE
  confirms the paid plan.
- **A** Enquiries and daily statistics (views, saves, shares, video plays) from SRE come back to
  Soldly, into the enquiries table, the seller's dashboard and the Listing Score.
- **A** Pricing pages show both prices; a super admin report shows linked accounts, discounts
  given, listings sent and enquiries delivered.

### 5.3 Private Listings API v1 (pull)

- **A** Partners get a client ID and secret and exchange them for a one-hour access token (OAuth
  2.0 client credentials), the same way Domain and REA work.
- **A** Endpoints: list listings (with filters and cursor pages), one listing, and a change feed
  (`/changes?since=<cursor>`) taken straight from the outbox. A partner that was offline can
  catch up without missing anything.
- **A** Scopes chosen by the agency for each partner: `listings:read`, `listings:changes`,
  `webhooks`, and `listings:sold` (sold prices only where the seller agreed to disclose them).
  Partners see what buyers can see; hidden addresses and seller details never leave Soldly.
- **A** Each partner is approved by the agency, not by Soldly support. There is a rate limit for
  each partner, every call is logged, and the agency can switch a partner off in one click.
- **P** An OpenAPI 3.1 document and plain-English developer notes, published at `/developers`.

### 5.4 Webhooks (push)

- **A** Events: `listing.published`, `listing.updated`, `listing.under_offer`, `listing.sold`,
  `listing.withdrawn`, sent within seconds of the change.
- **A** Signed with HMAC-SHA256 over the timestamp and body, each with an event ID so partners can
  spot repeats. Retried with increasing gaps for 24 hours. After three days of failures the
  webhook is paused and the agency and the partner are emailed.
- **A** A delivery log for each partner (status, response time, response code), with a
  one-click replay of any delivery or of everything since a time.

### 5.5 Switch to Soldly

- **A** Upload REAXML exported from Mantis, Rex, VaultRE, AgentBox or any other system (or a feed
  address). A dry run saves nothing and reports, in plain English, the listings by category and
  status, agents matched or to invite, images to copy, and every problem.
- **A** Agents are matched to team members by email, or invited.
- **A** The import runs in the background with progress shown. Images are copied to Soldly
  storage through the Sprint 3 pipeline (resized, location data removed). Listings keep their
  portal unique IDs, so when Soldly starts sending, the portals update the existing ads instead
  of creating new ones.
- **A** Running the same file again updates listings rather than duplicating them; a whole batch
  can be undone within 7 days; listings arrive as drafts unless the agency chooses to keep them
  live; nothing is sent to the portals until the agency confirms.

## Data and design

New tables:
- `portal_deliveries`: listing, portal, payload hash, method, request reference, outcome,
  message, response code, timings (the history behind the live status).
- `api_clients`: agency, name, client ID, hashed secret, scopes, status, created by, last used.
- `api_tokens`: client, hashed token, scopes, expiry.
- `api_request_logs`: client, route, status, duration (kept 30 days).
- `webhook_endpoints`: client, URL, hashed signing secret, events, status, failing since.
- `webhook_deliveries`: endpoint, event ID, event type, payload, attempts, next attempt, last
  status, response time.
- `import_batches` and `import_batch_items`, as in the import design.

Changes:
- `agency_portal_accounts`: `feed_token`, `settings` (delivery method and FTP details,
  encrypted).
- `listing_portal_states`: `ad_url`, `problems` (JSON list of the checks that failed).

Code:
- `app/Domain/Syndication/Reaxml/` (exporter, mapping helpers, validator per portal).
- `app/Domain/Syndication/Connectors/` (`PortalConnector` interface; `ReaConnector`,
  `DomainConnector`, `FtpReaxmlConnector`, `PullFeedConnector`; fake connectors for tests), a
  queued `SendToPortal` job and the leads intake (`PortalEnquiryIntake`).
- `app/Domain/Api/` (client credentials, tokens, scopes, presenters, change feed), routes under
  `/api/v1` with their own rate limiter.
- `app/Domain/Webhooks/` (an outbox consumer that queues deliveries, a signer, delivery jobs
  with backoff, replay).
- `app/Domain/Import/` (REAXML reader, dry-run report, agent matcher, image copier with SSRF
  protection, batch runner, undo).

As in Sprints 2–4, no new Composer packages: OAuth tokens, signing, XML and FTP use PHP's own
extensions and Laravel. Every connector is tested against recorded examples from the portals'
documentation, with HTTP faked.

## Decisions needed from the owner

1. **Soldly applies now to become a listing provider** with realestate.com.au (partner platform)
   and Domain (Listing Management API, provider ID). Both need a commercial or testing sign-off
   that takes weeks. We build and test against their sandboxes and recorded examples meanwhile.
   **Recommendation:** Wes starts both applications this week; this is the longest lead time
   before go-live.
2. **Sending methods:** realestate.com.au through REA's partner platform (REAXML) with leads back;
   Domain through its Listing Management API with enquiries by webhook; Homely, view.com.au and
   REIWA through REAXML by FTP or pull feed; any other portal through the pull feed.
   **Recommendation:** yes. Further portals (Mantis advertises 60+) are added as each agrees,
   with no code change for REAXML portals.
3. **Private sales on Soldly's storefront publish under the licensed partner agency's portal
   accounts.** **Recommendation:** yes; the portals accept listings only from agencies.
4. **Portal checks block only that portal**, never the listing or the other portals.
   **Recommendation:** yes.
5. **What partners can see:** what buyers can see, plus the listing's status history. Hidden
   street addresses, seller details and undisclosed sold prices never leave Soldly.
   **Recommendation:** yes.
6. **Webhook rules:** HMAC-SHA256 signatures, retries for 24 hours, paused after three days of
   failure with emails, replay from the log, rate limit of 120 calls a minute per partner.
   **Recommendation:** yes.
7. **Import scope now:** listings, photos, floor plans and agents. Contacts (buyers and vendors)
   are imported in Sprint 6, when the contacts and inbox module exists to hold them.
   **Recommendation:** yes; contacts have no home in Soldly until Sprint 6.
8. **Imported listings arrive as drafts** unless the agency ticks "keep live status", and
   nothing goes to the portals until the agency confirms. **Recommendation:** yes.
9. **Portal directory of 60+ destinations**, managed by the Soldly team without code, each marked
   available until the portal confirms Soldly's feed. **Approved.**
10. **Defaults and packages:** every package can send to every destination; socialrealestate.ai
    and the main portals for the listing type are on by default; storefronts and agencies turn on
    and connect any others. **Approved.** Note for pricing: realestate.com.au and
    Domain charge for each listing, so the cheaper packages' prices (or a pass-through fee) must
    cover those charges on Soldly's own storefront.
11. **socialrealestate.ai:** built by MCS, live at Soldly's launch; paid SRE plan members get the
    member price (defaults 20% subscriptions, 15% seller packages, adjustable by the Soldly team)
    and automatic listing under SRE's rules; others pay the normal price and can join SRE from
    Soldly. **Approved.**

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 5.1 | `sprint-5.1-reaxml-checks` | REAXML exporter (all categories), per-portal checks with one-click fixes, live status per portal in the studio and dashboards, pull feed address |
| 5.2 | `sprint-5.2-portal-connections` | Agency Portals page, connectors for realestate.com.au, Domain, Homely, view.com.au and REIWA, the 60+ portal directory and defaults, sending engine with retries and delivery history, enquiries back in |
| 5.2b | `sprint-5.2b-socialrealestate` | socialrealestate.ai: account linking, member discounts, default listing under SRE's rules, status, enquiries and statistics back, admin settings and report (after 5.4, since it uses the API and webhooks) |
| 5.3 | `sprint-5.3-listings-api` | API clients approved by the agency, OAuth client credentials, scopes, listings and change-feed endpoints, rate limits and call log, OpenAPI document and developer page |
| 5.4 | `sprint-5.4-webhooks` | Webhook endpoints, signed deliveries, retries and pausing, delivery log, replay, one-click off |
| 5.5 | `sprint-5.5-switch-to-soldly` | REAXML import with dry run, agent matching, background import with image copying, re-import updates, undo; verification against this spec |

## Out of scope (later sprints)

Contacts import, inbox and inspection times sent to the portals (Sprint 6); Listing Loop and Juwai,
the self-serve developer portal with sandbox, Listings API v2 (enquiries, inspections, sold data)
and the website widget (Sprint 13); listing statistics from the portals in seller reports
(Sprint 10).

## Acceptance checklist

- [ ] REAXML for every category matches the mapping document and passes the REAXML DTD
      (mapping verified by tests; the DTD check is still to do, see the completion record)
- [x] Portal checks explain every failure in plain English with a link to fix it; one portal's
      failure never blocks another
- [x] Each listing shows its live status per portal; changes are sent within a minute
- [x] realestate.com.au, Domain, Homely, view.com.au and REIWA connectors send, update and remove
      listings, retry failures and bring enquiries back (tested with recorded examples)
- [x] Agencies connect portals on a Portals page and see each connection's health; the directory
      lists 60+ destinations; defaults send to socialrealestate.ai and the main portals for every package
- [x] socialrealestate.ai members link their account, get the member price, and their listings go
      to SRE live with its status, enquiries and statistics back
- [x] Partners, approved by the agency, pull listings and the change feed with client-credential
      tokens and scopes; hidden data never leaves
- [x] Webhooks are signed, retried, paused after repeated failure, logged and replayable; one
      click switches a partner off
- [x] A Mantis or Rex REAXML export imports with a dry run, agent matching, images, re-import
      without duplicates and undo; portal unique IDs are kept
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item; CI green; each sub-sprint
      merged before the next starts

## Completion record

Delivered in PRs #45 (5.1 REAXML and portal checks), #46 (5.2 portal connections), #47 (5.3
Listings API), #48 (5.4 webhooks), #49 (5.2b socialrealestate.ai) and the 5.5 PR (Switch to
Soldly). Each was merged only after its full CI run was green. The suite has 416 PHP tests and
87 frontend tests, all passing on SQLite and PostgreSQL.

How each checklist item was verified:

- **REAXML**: `ReaxmlTest` builds every category (house, unit, rental, land, rural, commercial,
  business) and checks each element against the mapping: address display, price display and
  hidden prices, auctions, features, images in portal order, floor plans, the agency or agent as
  the contact (never the seller), and removals. **Not yet done:** validating against
  realestate.com.au's REAXML DTD. The DTD could not be downloaded from the build environment.
  Run it in the REA sandbox before launch (see `docs/integrations/portal-connectors.md`).
- **Portal checks and status**: `PortalSendingTest` and `ReaxmlTest`:
  - each check's message and fix link;
  - a failed check holds back only that portal;
  - live status per portal on the studio and seller home;
  - changes reach the outbox at once, with a one-minute sweep as the safety net.
- **Connectors**: tested against recorded request and response examples written from each
  portal's published documentation:
  - realestate.com.au upload and processing report;
  - Domain listings API and enquiry webhook;
  - Homely, view.com.au and REIWA by FTP or pull feed;
  - retries with backoff, an email after the last failure, and enquiries saved once each.

  The live request and response shapes still need confirming in each portal's sandbox once Wes's
  access arrives. Until then listings wait with "Waiting for … access for Soldly".
- **Portals page and directory**: 61 destinations. socialrealestate.ai comes first, then the 8
  main portals and the directory, with the New Zealand portals hidden. Agency defaults are tested,
  and the Soldly team manages the directory without code.
- **socialrealestate.ai**: `SocialRealEstateTest` covers:
  - account linking with PKCE, including a forged state;
  - member-only defaults, and an invitation to join for non-members;
  - SRE's access to members' listings only;
  - a signed webhook to SRE and SRE's status report;
  - signed inbound events (enquiry, statistics, plan changes, duplicates, bad signatures);
  - the 7-day grace period and the daily check;
  - the Stripe coupon on agency subscriptions, the admin changing the percentage, and
    disconnecting;
  - the seller member price.
- **Listings API**: `ListingsApiTest` covers:
  - tokens (Basic and form, a wrong secret, expiry) and scopes;
  - switching a partner off, the rate limit, and the call log (refused calls included);
  - only the agency's own listings, as buyers see them: no seller details, no hidden street or
    map pin;
  - cursor pages and 410 for withdrawn listings;
  - sold prices only with consent and scope;
  - the change feed mapping and the expired-cursor 410;
  - the status endpoint and the agency page;
  - `/developers` and the OpenAPI file.
- **Webhooks**: `WebhooksTest` covers:
  - public https addresses only;
  - the HMAC signature and event id, with no seller data;
  - only wanted events, for the partner's own listings;
  - retries for 24 hours, the pause and email after 3 days, and catching up when switched back on;
  - replay, the test ping, the rate limit and the agency page.
- **Switch to Soldly**: `SwitchToSoldlyTest` covers:
  - the REAXML parser (prices, auctions, features, rent per month, hectares, hidden prices and
    addresses), with DOCTYPE and non-REAXML files refused;
  - a dry run that changes nothing and gives a reason for every skipped listing;
  - agents matched by email, with manual choices;
  - drafts only, and nothing sent to portals before approval;
  - photos copied through the upload pipeline, with private addresses and missing photos counted
    as failures;
  - re-importing updates the same listings, leaves listings approved since alone, and copies no
    photo twice;
  - undo for 7 days that keeps approved listings;
  - feed addresses;
  - permissions.

  The fixture follows the REAXML standard that Mantis and Rex export. Try a real export from
  each when Wes has one.
- **Accessibility and mobile**: checked by hand. Every new page uses the shared mobile-first
  layout, with labelled fields, status messages in `role="status"` and alerts in `role="alert"`.
  Frontend tests use accessible names. The automated axe audit runs in the release hardening week.

Decisions taken during the build:

- **Partner access:**
  - Partners see exactly what buyers see.
  - Withdrawn listings return 410 with only their status.
  - Change-feed cursors are outbox ids and expire with the outbox's 30-day retention.
- **Webhook addresses** must be public https addresses. The checked address is pinned for the
  call, and redirects are refused. The same guard protects photo and feed imports.
- **Paused webhook endpoints** keep collecting events and send them when switched back on.
  Switching a partner off switches off its webhooks too.
- **socialrealestate.ai:**
  - It takes listings through the same API and webhooks as any partner. Its "send" step only
    checks membership.
  - The seller member price applies on Soldly's own storefront only, because agency storefronts
    set their own prices.
  - The member price and a promo code don't add up; the seller gets whichever saves more.
- **Imports:**
  - Photos are copied only for new drafts. Re-imports update the words and details of drafts
    and leave listings that have gone further alone.
  - Contacts come in Sprint 6, as agreed.

To do before launch (owner or Soldly team):

- **Portal access:**
  - Apply for REA partner access and Domain API keys.
  - Confirm request shapes in the sandboxes and run the DTD check.
  - Set `SOLDLY_HOUSE_AGENCY_ID` to the licensed partner agency.
- **socialrealestate.ai:**
  - SRE team: build the endpoints in `docs/integrations/socialrealestate-ai.md` and allow the
    Soldly redirect addresses.
  - Soldly team: set the `SRE_*` keys and run `php artisan soldly:sre:install`.
- **Pricing:** REA and Domain charge for each listing. The cheaper packages, or a pass-through
  fee, need to cover that cost.

Still to come in later sprints: contacts import, inbox and inspection times (Sprint 6); the
developer sandbox, Listings API v2 and website widget (Sprint 13); portal statistics in seller
reports (Sprint 10).
