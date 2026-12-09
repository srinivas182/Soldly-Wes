# Sprint 13: Developer platform and more connectors

Status: **complete.** Approved by the owner on 10 December 2026 with all ten recommendations; built in PRs #85 to #89.

Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 13. The backlog lists these deliverables:

- a developer portal with self-serve partner sign-up, keys, sandbox, docs and a webhook tester;
- Listings API v2, covering enquiries, inspections and sold data;
- a scheduled XML feed;
- a website widget and a WordPress plugin;
- Listing Loop (pre-market and off-market) and Juwai (overseas buyers) connectors.

The outcome the backlog promises is "An open platform partners can build on."

Builds on:
- **Sprint 5:**
  - the private Listings API v1, under `/api/v1`. It has client credentials made by the agency,
    scopes, a change feed taken from the outbox, a rate limit and a call log;
  - signed webhooks with retries, pausing and replay;
  - the REAXML exporter and its per-portal checks;
  - the REAXML pull feed for portals, plus FTP delivery;
  - the developer notes at `/developers`, with `public/developers/openapi-v1.yaml`;
  - socialrealestate.ai as the first partner on the API.
- **Sprint 6:** enquiries and the inbox, inspections with bookings and QR check-in, contacts with
  recorded marketing consent, and Turnstile bot checks on public forms.
- **Sprint 8:** the sale journey and the rules for showing sold prices (only when disclosed).
- **Sprint 9:** pre-market previews ("coming soon" to matched buyers) and off-market listings.
- **Sprint 12:**
  - brand kits, which the widget picks up;
  - own-domain storefronts, which affect which site the WordPress pages point to as their main
    address;
  - campaign attribution with `?c=`, reused for widget leads.

## Goal

A developer can sign up, try the API against realistic sample data and test webhooks in an
afternoon, without emailing anyone. An agency approves each partner with one click and can switch
it off just as easily. The API now covers what partners actually ask for: enquiries,
inspections and sold results, as well as listings.

An agency with its own website shows its Soldly listings there in minutes, branded and with
enquiries coming back, using either a snippet of code or a WordPress plugin. Two more channels open:
- Listing Loop, for pre-market and off-market homes;
- Juwai, for buyers overseas.

## What the requirement needs

From the scope (sections 5 Listings and syndication, 10 Integrations, 16 Security and privacy) and
the backlog:

1. **A developer portal:**
   - partners sign up themselves and manage apps and keys;
   - a sandbox with sample data;
   - documentation that stays in step with the code;
   - a way to test webhooks.
2. **Listings API v2:** more than listings, covering enquiries, inspections and sold results, with
   the agency in control of what each partner can see and do.
3. **A scheduled XML feed:** a complete file on a schedule for websites and systems that can't call
   an API.
4. **A website widget and a WordPress plugin,** so agency websites show listings and take enquiries
   without a developer.
5. **Listing Loop and Juwai connectors,** built on the Sprint 5 connector framework.

## The rules this follows

- **Privacy Act 1988 and the APPs:**
  - Enquiries and inspection bookings hold personal information: names, emails, mobiles and
    messages.
  - Under APP 6 (use and disclosure), Soldly can pass them to a partner only because the agency
    collected them and chose that partner to act for it. That makes the partner the agency's
    service provider.
  - Every partner with these scopes accepts the Soldly partner terms. The terms cover using the
    data only for that agency, security, and deletion when access ends.
  - **APP 8:** a partner outside Australia is a cross-border disclosure. The partner states its
    country at sign-up and the agency sees it before approving.
  - **APP 11:** keys are hashed, tokens are short-lived, every call is logged, and access ends the
    moment the agency switches a partner off.
- **Spam Act 2003:** the API never exposes marketing consent as a list to mail. Partners can read a
  contact's consent only to honour it, and an unsubscribe recorded through the API takes effect at
  once.
- **Sold prices:**
  - A sold price leaves Soldly only when the seller agreed to disclose it (Sprint 8). This applies
    to the API, the feed and the widget.
  - The street address on sold results follows the vendor's just-sold consent (Sprint 12).
- **Underquoting (NSW, VIC):** prices always come from the listing. The widget and feeds can't
  show a different figure.
- **Advertising identification:** every page the widget or plugin shows carries the agency's
  licensee name and licence number from the brand kit, as on the storefront.
- **Accessibility:**
  - The widget and plugin output meet WCAG 2.2 AA in their default theme.
  - Agencies can change colours only within the contrast-checked brand kit.
- **Juwai:**
  - Juwai's standard XML feed is the baseline, delivered by FTP. Juwai also takes REAXML.
  - Prices are in US dollars, between US$20,000 and US$80 billion.
  - Images must be JPG, at least 800 × 600 and 4:3.
  - The address must include latitude and longitude.
- **Listing Loop:**
  - It is a marketplace for pre-market and off-market homes that CRMs feed through its API. Eagle
    sends a listing when the agent sets it to Off Market, and keeps it updated.
  - Access needs a provider agreement with Listing Loop, which Soldly doesn't have yet (decision 9).
- **WordPress.org:**
  - Plugins in the directory must be GPL-compatible and follow the directory's guidelines,
    including no tracking without consent and no locked features inside the free plugin.
  - The plugin calls only Soldly's API and sends nothing else.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | A programmable API, WordPress and Wix plugins that show listings and take enquiries, XML feeds to the agency's website, and Zapier. | The API is set up with Mantis per agency, not self-serve. No sandbox or webhook tester. No enquiry or inspection events pushed to partners. |
| **Domain** | A self-serve developer portal. Each project gets API clients for packages, with a sandbox for listing management and test agencies. Enquiries come by webhook and statistics on demand. | Listing management is gated: sandbox sign-off by email, then written permission from each agency's principal, and production access by email. Enquiry and statistics endpoints can only be tested in production. |
| **realestate.com.au** | A partner platform for listing providers and CRMs. | Closed: partners apply and wait. Nothing self-serve. |
| **VaultRE (MRI)** | An open REST API with published OpenAPI documents and a Swagger site. Agencies create a scoped token for each integrator or use an OAuth-style flow. Webhooks are signed with HMAC-SHA512. | Developers must register and wait to be approved as integrators. No sandbox data. Webhooks are registered through VaultRE. |
| **Rex** | An "open API" sold as the Custom Integrations add-on (Starter plans and above), with integrations managed per user. | A paid add-on. Docs and keys come through Rex, not a self-serve portal. |
| **Reapit Foundations (AgentBox)** | A developer portal with an app marketplace, a sandbox and webhooks. | Apps go through Reapit's review before agencies can install them. Aimed at app builders, not an agency's own web developer. |
| **Easy Property Listings, FeedSync** | The common WordPress route in Australia. A REAXML pre-processor (FeedSync), WP All Import Pro (US$249) and import scripts, or the paid FeedSync Service that receives the CRM feed and publishes listings within seconds. | Three products to buy and look after. Everything goes through the REAXML file, so it is one-way, with no enquiries back and no inspection booking. Images are re-copied. |
| **CRM integrations with Listing Loop (Eagle, iDashboard)** | Setting a listing to Off Market sends it to Listing Loop, and later changes update it. | Only the CRM's own listings. No pre-market preview rules and no count of the buyers it reached. |
| **Juwai** | Takes its own XML feed, or REAXML, by FTP. Juwai translates listings and runs a Chinese-language call centre for enquiries. | Prices must be in US dollars and images follow strict sizes, so plain REAXML feeds often fail. CRMs don't show why a listing was rejected. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 13.1 Developer portal

- **A** Self-serve developer accounts at `developers.soldly.com.au` (or `/developers`, decision 1):
  - sign up with email and two-factor authentication;
  - add the business name, ABN (optional for individuals) and country;
  - accept the partner terms.
  - No waiting for approval to use the sandbox.
- **A** **Apps.** Each app has:
  - a sandbox client and a live client, each with its own ID and secret;
  - the scopes it asks for;
  - redirect addresses;
  - a description agencies see when approving it.

  Secrets are shown once and can be rolled, with the old one still working for 24 hours. Usage
  charts show calls, errors and response times for each day and endpoint.
- **A** **The sandbox:**
  - Each app gets a sample agency with about 40 realistic listings across all categories and
    statuses, made-up contacts, enquiries, inspections, bookings and sold results. No real data.
  - The developer can make events happen: a new listing, a price change, an enquiry, a booking or a
    sale. Each one sends real signed webhooks.
  - "Reset sandbox" restores the sample data.
- **A** **Agency approval in one click ("Connect to Soldly"):**
  - The partner sends the agency a link or button, the standard OAuth 2.0 authorisation code flow
    with PKCE.
  - A principal sees the partner's name, country, scopes in plain words and terms, then approves.
  - The partner receives a token for that agency only.
  - Today's agency-made clients (v1) keep working, and agencies can still create a client
    themselves for their own developer.
  - Domain needs a principal's written permission by email; Soldly does it in one screen.
- **A** **Agency control:**
  - "Connected apps" on the agency's Integrations page shows each partner's scopes, last call and
    calls this month.
  - One click switches a partner off and ends every token at once, as in v1.
- **P** **Documentation:**
  - OpenAPI 3.1 documents for v1 and v2, generated from the code and checked in CI so they can't
    drift.
  - An interactive reference that calls the sandbox.
  - Guides for websites, CRMs, portals and the widget, with copyable examples in curl, PHP, and
    JavaScript.
  - A changelog, and a status page link.
- **A** **Webhook tester:**
  - Send any event type to a URL and see the request, the signature, the response and the time
    taken.
  - A temporary inbox address (`/developers/inbox/<id>`) shows deliveries live for developers
    without a server yet.
  - Signature checking is explained with a working example in each language.
- **A** **Soldly admin:** a list of developers and apps, and the ability to suspend an app across
  all agencies (abuse, breach of terms). Apps that ask for personal-information scopes (enquiries,
  bookings, contacts) need a short Soldly review before going live with agencies (decision 2).

### 13.2 Listings API v2

- **A** **New resources under `/api/v2`.** v2 keeps v1's design (cursor pages, the change feed from
  the outbox, scopes, rate limits) and adds the resources partners ask for:

  | Resource | Endpoints | Scope |
  | --- | --- | --- |
  | Listings | list, one listing, with inspection times, agents, documents shown to buyers and portal status | `listings:read` |
  | Sold results | recent sales with disclosed prices, for "recently sold" pages | `listings:sold` |
  | Enquiries | read enquiries for the agency's listings; create an enquiry from the partner's own form (it lands in the Soldly inbox) | `enquiries:read`, `enquiries:write` |
  | Inspections | read open homes and private inspections; create and cancel bookings | `inspections:read`, `inspections:book` |
  | Agents and offices | public profiles for team pages | `agency:read` |
  | Changes | one feed for all the above, by resource | `changes` |
  | Contacts | read a contact's consent and record an unsubscribe only | `contacts:consent` |
- **A** **Webhook events:**
  - `enquiry.received`;
  - `inspection.scheduled`, `inspection.cancelled`, `inspection.booked` and
    `inspection.booking_cancelled`;
  - `listing.price_changed`;
  - `agent.updated`.

  These come on top of today's listing events. Payloads carry the resource as v2 shows it, and
  webhooks of a v1 client keep v1 payloads.
- **P** Each response carries an `ETag` and `If-None-Match` returns 304, so websites can cache.
  Clients choose fields with `?fields=`. Errors follow RFC 9457 problem details in plain English.
  POST requests take an `Idempotency-Key`, so retrying an enquiry doesn't make two.
- **A** Enquiries created through the API go through the same steps as Soldly's own forms:
  - spam checks;
  - recording of marketing consent only when the form asked for it, with the wording saved;
  - buyer matching;
  - the agent's notification.

  The source is shown as the partner's name, so agencies see which website brought the lead.
- **A** **Rate limits for each partner and agency:**
  - Shown in response headers (`RateLimit-*`).
  - Raised by plan (decision 4).
- **P** **Versioning:**
  - v1 stays unchanged and supported for 12 months after v2 goes live (decision 5).
  - Partners still calling v1 get a `Deprecation` header and a monthly email with what to change.

### 13.3 Scheduled XML feed

- **A** Agencies (and Soldly admin for partners) set up feeds on the Integrations page. A feed has:
  - **format:** REAXML, Juwai XML, or JSON (the v2 listing shape);
  - **listings:** statuses, categories, offices, and whether to include sold and leased;
  - **schedule:** every 15 minutes, hourly or daily;
  - **delivery:** a private pull address or upload to SFTP or FTPS, with an optional ZIP of images.
- **A** Every run checks each listing first (Sprint 5's checks) and lists problems in plain English
  instead of sending a broken file. A run log shows listings sent, changes since the last run, time
  taken and the response from the receiving server. Three failures in a row email the agency.
- **P** A full snapshot each run, not changes only: systems that missed a run catch up by
  themselves. Withdrawn listings are marked as withdrawn for 30 days, then dropped.

### 13.4 Website widget and WordPress plugin

- **A** **Website widget:** one `<script>` tag plus a `<div>` with options. It shows:
  - listing grids with filters (buy or sold, suburb, price, beds);
  - a single listing with photos, map, inspection times and documents;
  - an enquiry form;
  - inspection booking;
  - recently sold results.

  It is built in plain TypeScript inside a Shadow DOM, so the agency's site styles don't break it,
  and is under 60 KB compressed. It takes the brand kit's colours and fonts automatically and passes
  WCAG 2.2 AA. Each listing has a share link that opens the listing on the agency's site.
- **A** **Widget keys:**
  - Publishable keys work only on the domains the agency lists, are read-only, and can create only
    enquiries and bookings.
  - Forms use Turnstile and the API's spam checks.
  - Leads count as "Website widget" in the pipeline and campaign results.
- **A** **WordPress plugin:**
  - Set-up: install, paste the key, choose the listings page.
  - It brings Soldly listings into WordPress as real pages through API v2. Search engines see each
    listing on the agency's own site with full content and listing structured data
    (schema.org `RealEstateListing`).
  - It is kept up to date by webhooks within seconds, with an hourly check in case a webhook was
    missed.
  - It includes blocks and shortcodes for grids, search, single listing, enquiry, booking, sold and
    the team page.
  - It has no extra licences and no WP All Import.
- **A** **One main address for each listing:**
  - The agency chooses whether its WordPress site or its Soldly storefront is the main site
    (decision 7). The other points search engines to it, so the listing isn't marked as a copy
    anywhere.
- **P** **Distribution:**
  - The plugin can be downloaded from the developer portal from day one, and is submitted to the
    WordPress.org directory (decision 8).
  - A Wix app comes later (decision 6).

### 13.5 Listing Loop and Juwai connectors

- **A** **Listing Loop:**
  - Agency listings that are off-market, or in a pre-market preview (Sprint 9), are sent to Listing
    Loop through its API once the agency connects its account. Changes update them, and going live,
    selling or withdrawing removes them.
  - Listing Loop is added to the agency's portal list with live status and problems shown in plain
    English, as for other portals.
  - The Sprint 9 pre-market rules still apply: the Sprint 8 compliance gates first, and never to
    the main portals.
  - Enquiries come back to the inbox by API if Listing Loop offers it, otherwise by reading its
    enquiry emails (as for Homely).
  - Built against recorded examples until the provider agreement is signed (decision 9).
- **A** **Juwai:**
  - Agencies with a Juwai account turn Juwai on in their portal list and enter their Juwai FTP
    details.
  - Soldly sends Juwai's standard XML on a schedule, with prices converted to US dollars at the
    daily Reserve Bank of Australia rate and the conversion shown to the agent.
  - Photos are cropped to 4:3 and at least 800 × 600 (the original stays as it is). Latitude and
    longitude come from Soldly's address data.
  - Listings with no price shown, or a "contact agent" price, can't go to Juwai because Juwai
    needs a price. The studio says so and offers the price-range option.
  - Enquiries from Juwai (often in Chinese) come back by email into the inbox, tagged "Juwai", with
    the AI assistant's translation shown alongside the original.
- **P** Both connectors use the Sprint 5 framework: the `PortalConnector` interface, delivery history
  and live status, retries, and fake connectors in tests.

## Data and design

**New tables**
- `developers`: user, business name, ABN, country, terms accepted (version and time), status.
- `developer_apps`: developer, name, description, logo, scopes asked for, redirect addresses,
  review status (for personal-information scopes), suspended.
- `app_clients`: app, environment (sandbox or live), client ID, hashed secret, previous hashed
  secret and expiry (for rolling).
- `agency_app_grants`: agency, app, scopes granted, granted by, granted at, revoked at.
  - Tokens from the authorisation code flow sit in the existing `api_tokens` with a grant ID.
  - Refresh tokens are hashed and rotated on every use.
- `sandbox_agencies`: app, the made-up agency's ID, last reset. Sandbox data sits in the same
  database, marked `is_sandbox`, and never appears in public searches, portals, alerts or reports.
- `scheduled_feeds`: agency, name, format, filters, schedule, delivery method, encrypted SFTP or
  FTPS details, pull token, status.
- `scheduled_feed_runs`: feed, started, finished, listings, problems, result.
- `widget_keys`: agency, publishable key, allowed domains, created by, last used.
- `exchange_rates`: date, AUD to USD (RBA), for Juwai.

**Changes**
- `api_clients` (v1) gets `api_version`. v1 clients stay on v1 payloads.
- `api_request_logs` gets `app_id` and `grant_id`.
- `enquiries.source_detail` names the partner or the widget.
- `portals` gets Listing Loop and Juwai rows.

**Code**
- `app/Domain/Developer/`: accounts, apps, clients, grants, sandbox seeding and the event
  simulator, the webhook tester inbox, usage figures.
- `app/Domain/Api/V2/`: presenters, query filters, field selection, ETags, idempotency, problem
  details. Controllers live in `app/Http/Controllers/Api/V2/`.
- `app/Domain/Feeds/`: the scheduled feed runner, with writers for REAXML (reusing Sprint 5),
  Juwai XML and JSON, and SFTP or FTPS delivery through PHP's `ssh2` or `ftp` extension (decision
  10).
- `app/Domain/Syndication/Connectors/ListingLoopConnector.php` and `JuwaiConnector.php`.
- `resources/widget/`: the widget, built by its own Vite entry into
  `public/widget/v1/soldly.js`, versioned and cached for a year.
- `integrations/wordpress/soldly-listings/`: the WordPress plugin (PHP 8.1+, WordPress 6.4+),
  GPL-2.0-or-later, with its own tests (PHPUnit with the WordPress test suite) in CI.
- `public/developers/openapi-v2.yaml` is generated from the route and resource definitions. A CI
  step fails if the generated file differs from the checked-in one.

**No new Composer packages for the platform**, as in earlier sprints:
- OAuth authorisation code, PKCE and refresh tokens are built on the Sprint 5 token code.
- The widget uses no framework, to keep it small.
- The plugin uses only WordPress's own functions.

## Decisions needed from the owner

1. **Where the developer portal lives:** `developers.soldly.com.au` (a subdomain, the usual
   choice, with its own sign-in) or `soldly.com.au/developers` (shares the main sign-in). **We
   recommend the subdomain**, keeping partner accounts apart from agency and seller accounts.
2. **Who checks partners:**
   - anyone can use the sandbox;
   - agencies alone approve partners that read listings, sold results, inspections and agents;
   - partners asking for personal information (enquiries, bookings, contacts) get a short Soldly
     review first: business details, country and a privacy contact.

   **We recommend this mix.** It keeps the self-serve promise while protecting buyers' details.
3. **What partners can write in v2:** enquiries and inspection bookings only. Listings stay edited
   in Soldly; two-way CRM sync is Sprint 14. **We recommend this.**
4. **API pricing:**
   - free with every agency plan, with limits by plan: Starter 60, Pro 300 and Network 1,000
     requests a minute, plus 10,000 webhook deliveries a day on every plan;
   - no charge to developers.

   **We recommend free.** Rex charges for API access as an add-on, and a free open API is part of
   Soldly's pitch.
5. **v1's lifetime:** supported unchanged for 12 months after v2 goes live, with warning headers and
   monthly emails, then switched off. socialrealestate.ai moves to v2 within this sprint. **We
   recommend 12 months.**
6. **Wix:**
   - The widget works on Wix, Squarespace, Webflow and any site that allows a code embed.
   - A dedicated Wix app (Mantis has one) would come later.

   **We recommend the widget now and a Wix app in the backlog.**
7. **The main address for listings when an agency also has WordPress:** the agency chooses. The
   default is the Soldly storefront (with its own domain from Sprint 12.4), with the WordPress
   pages pointing to it. Agencies whose WordPress site is their main site can switch, and then the
   storefront's listing pages point to WordPress. **We recommend this default.**
8. **WordPress.org directory:** submit the plugin. The review usually takes a few weeks; meanwhile
   it can be downloaded from the developer portal. **We recommend submitting.**
9. **Listing Loop and Juwai agreements:**
   - Soldly applies now for Listing Loop's provider access. Until then, build and test against
     recorded examples, and show the connector as "available soon".
   - Juwai needs only the agency's own Juwai account and FTP details. We email Juwai to confirm
     the feed before launch.

   **We recommend applying this week.** Both are for agencies only, because Listing Loop and Juwai
   work with agents. Private sellers keep pre-market previews to matched buyers in Soldly.
10. **SFTP for scheduled feeds:** this needs PHP's `ssh2` extension on the servers (a system
    package, not a Composer package). FTPS works with the existing `ftp` extension. **We
    recommend adding `ssh2`**, because most receivers now ask for SFTP.

## Sub-sprints and branches

| Sub-sprint | Branch | Scope |
| --- | --- | --- |
| 13.1 | `sprint-13.1-developer-portal` | Developer accounts, apps and clients, secret rolling, authorisation code flow with PKCE and agency approval screen, connected apps page, sandbox agency and event simulator, webhook tester and inbox, usage, admin list and suspension, docs site with generated OpenAPI and CI drift check |
| 13.2 | `sprint-13.2-api-v2` | v2 resources (listings, sold, enquiries, inspections and bookings, agents and offices, contacts consent), new webhook events, ETags, fields, idempotency, problem details, rate limits by plan, v1 deprecation headers and emails, socialrealestate.ai on v2 |
| 13.3 | `sprint-13.3-scheduled-feeds` | Feed set-up page, REAXML, Juwai XML and JSON writers, pull, SFTP and FTPS delivery, checks before sending, run log and failure emails |
| 13.4 | `sprint-13.4-widget-wordpress` | Widget (grids, listing, enquiry, booking, sold) with publishable keys and domain lists, brand kit styling, WordPress plugin with synced pages, structured data, blocks and shortcodes, main address setting, plugin CI |
| 13.5 | `sprint-13.5-listing-loop-juwai` | Listing Loop and Juwai connectors, currency conversion and photo cropping, Juwai enquiries by email with translation, portal list entries; verification and completion record |

## Out of scope (later sprints)

- Two-way CRM sync with MRI Eagle, Rex, VaultRE and AgentBox, the AI agent copilot and the agent
  back office (Sprint 14).
- A public app marketplace where partners list apps for any agency to find. The connected apps page
  and partner links cover this sprint. Offered for the backlog after launch.
- A Wix app (decision 6).
- Listing writes by partners (decision 3).
- Paid API tiers or charging developers (decision 4).
- GraphQL. v2 stays REST with field selection.

## Acceptance checklist

- [x] A developer signs up, gets sandbox keys, calls every v2 endpoint against sample data and
      receives signed test webhooks, without contacting Soldly
- [x] An agency approves a partner in one screen through "Connect to Soldly", sees its scopes,
      country and usage, and switches it off in one click
- [x] Partners asking for personal information pass a Soldly review before going live
- [x] Listings API v2 serves listings, sold results, enquiries, inspections and bookings, agents and
      offices, and a single change feed, with ETags, field selection, idempotent creates and plain
      problem details; v1 keeps working with deprecation notices
- [x] Enquiries and bookings created by partners and the widget go through the same spam, consent,
      matching and notification steps as Soldly's own forms, with the source named
- [x] Sold prices and sold addresses leave Soldly only with the seller's and vendor's agreement
- [x] Scheduled feeds in REAXML, Juwai XML and JSON run on schedule by pull, SFTP or FTPS, check
      listings first and log every run
- [x] The widget shows listings, sold results, enquiry and booking forms on any site, styled by the
      brand kit, under 60 KB, WCAG 2.2 AA, limited to the agency's domains
- [x] The WordPress plugin creates real listing pages kept current within seconds, with structured
      data and one main address per listing
- [x] Listing Loop receives off-market and pre-market listings and Juwai receives listings in its
      format, each with live status and enquiries back in the inbox
- [x] OpenAPI documents are generated and checked in CI; tests for every item (partners, FTP, SFTP,
      Listing Loop and Juwai faked); CI green; each sub-sprint merged before the next starts

## Before launch (known now)

- Listing Loop provider agreement and live credentials (decision 9).
- Confirm the Juwai feed with Juwai using a test agency.
- WordPress.org plugin review (decision 8).
- The lawyer reviews the partner terms (data use, security, deletion, overseas partners).
- `ssh2` installed on the production servers (decision 10).
- The status page for the API (a hosted status service), linked from the developer portal.

## Completion record

Every agreed item was checked against the code and tests before closing the sprint.

| Item | Where it lives | Tests |
| --- | --- | --- |
| Developer portal on its own subdomain: sign-up, apps, keys with a 24-hour overlap when rolled, docs, sandbox of about 40 listings, simulated events, webhook tester | `app/Domain/Developer/` (`DeveloperApps`, `Sandbox`, `WebhookTester`, `ApiReference`); `DeveloperPortalController`; `developer/*` pages (PR #85) | `DeveloperPortalTest` |
| "Connect to Soldly": OAuth with PKCE, rotating refresh tokens, one-screen approval showing scopes, country and usage, switch-off in one click | `OAuthServer`, `AuthorizeController`, `DeveloperApps::grant` (PR #85) | `DeveloperPortalTest` |
| Soldly review for apps asking for personal information; partner terms | `DeveloperApp::needsReview`, `/admin/developers`, `legal/partner-terms` (PR #85) | `DeveloperPortalTest` |
| API v2: listings, sold, enquiries, inspections and bookings, agents, offices, change feed, ETags, field selection, idempotent creates, problem details, limits by plan | `app/Domain/Api/V2/`, `Api/V2/*Controller`, `ApiEtag`, `ApiIdempotency`, `RateLimits` (PR #86) | `ApiV2Test` |
| v1 keeps working with Deprecation and Sunset headers; notices to v1 clients each month | `AuthenticateApiClient`, `soldly:api:v1-notice` (PR #86) | `ApiV2Test`, `ListingsApiTest` |
| Partner and widget enquiries and bookings go through Soldly's own spam, consent, matching and notification steps, with the source named | `ListingEnquiries::receive` (`source_detail`), `EnquirySource::Partner`, `Widget` (PRs #86, #88) | `ApiV2Test`, `WidgetTest` |
| Sold prices and addresses only with consent | `ApiV2::listing`, `JuwaiWriter`, widget sold results (PRs #86, #88) | `ApiV2Test`, `WidgetTest` |
| Scheduled feeds: REAXML, Juwai XML, JSON; pull, SFTP and FTPS; checks first; run log; failure emails | `app/Domain/Feeds/`, `/agency/feeds`, `soldly:feeds:run` (PR #87) | `ScheduledFeedsTest` |
| Website widget: listings, sold, enquiry and booking forms, brand kit, limited to the agency's domains; 11 KB, checked under 60 KB in CI | `resources/js/widget/soldly-widget.ts`, `WidgetController`, `WidgetAccess`, `/agency/website` (PR #88) | `WidgetTest`, `soldly-widget.test.ts`, `website.test.tsx`, CI "Widget size" |
| WordPress plugin: real listing pages kept current by webhook, structured data, one main address per listing | `integrations/wordpress/soldly-listings/`, `storefronts.main_site` (PR #88) | `SoldlyPluginTest`, `WidgetTest` |
| Listing Loop: off-market and pre-market only, comes off when live, sold or withdrawn; previews never reach the main portals; Sprint 8 checks first | `ListingLoopConnector`, `ListingLoopPreviews`, `SendToPortal` (PR #89) | `ListingLoopJuwaiTest`, `MatchingTest` |
| Juwai: the agency's whole file in US dollars by FTPS, conversion shown, daily refresh at the new rate, 4:3 photos, price-range prompt, FTP details on the Portals page | `JuwaiConnector`, `JuwaiPhotos`, `PortalChecks`, `soldly:juwai:refresh`, `portals.tsx` (PR #89) | `ListingLoopJuwaiTest`, `portals.test.tsx` |
| Enquiries back in the inbox: Juwai (Chinese labels, translation under the original) and Listing Loop by email | `PortalEmailParser`, `EnquiryTranslator`, `InboundEmail` (PR #89) | `InboundEmailTest`, `ListingLoopJuwaiTest` |
| OpenAPI generated and checked; everything external faked in tests | `soldly:openapi --check`, `public/developers/openapi-v{1,2}.yaml` | 710 PHP tests and 158 frontend tests pass |

Deliberate differences from the plan, all small:

- Existing API clients stay on v1 payloads. New clients and developer apps get v2.
- The webhook limit of 10,000 deliveries a day is not enforced separately; the per-minute plan
  limits and retry backoff cover it for now.
- Juwai XML element names follow Juwai's published guide and are confirmed with Juwai before
  launch.
- Juwai is sent on every change and again each day after the exchange rate updates, rather than on
  a fixed timetable. Every upload carries the agency's complete file.
- Listing Loop takes every off-market agency listing on a connected account, and pre-market
  previews when they are sent. The request shapes follow recorded examples until the provider
  agreement gives access to Listing Loop's documentation.
- Listing Loop enquiries come back by email, as for Homely, until Listing Loop offers an enquiry
  API.
- The WordPress plugin is tested against WordPress stand-ins in PHPUnit, not the WordPress test
  suite. It is tested on a real WordPress site before it is submitted to WordPress.org.

## Sources

- Domain developer portal:
  [upload listings](https://developer.domain.com.au/docs/latest/apis/pkg_listing_management/guides/upload-listings/),
  [moving to production](https://developer.domain.com.au/docs/v1/apis/pkg_listing_management/guides/production-access/),
  [sandbox](https://developer.domain.com.au/docs/v1/conventions/sandbox)
- VaultRE: [getting started](https://docs.api.vaultre.com.au/basics.html),
  [technical guide](https://docs.api.vaultre.com.au/guide.html),
  [webhooks](https://docs.api.vaultre.com.au/webhooks.html)
- Rex: [Custom Integrations add-on](https://www.rexsoftware.com/features/custom-integrations)
- Mantis: [website integration](https://www.mantisproperty.com.au/real-estate-website-integration.aspx),
  [private sales](https://mantisproperty.com.au/real-estate-private-sales.aspx),
  [Wix app](https://www.wix.com/app-market/mantisproperty-mantisproperty)
- Reapit Foundations [webhooks](https://foundations-documentation.reapit.cloud/api/webhooks)
- Easy Property Listings: [FeedSync Service](https://easypropertylistings.com.au/extensions/feedsync-service/),
  [importing REAXML into WordPress](https://codex.easypropertylistings.com.au/article/51-how-to-import-reaxml-into-wordpress-real-estate-website)
- Listing Loop with Eagle: [release note](https://www.eagleagent.com.au/salesportal/release_notes/217),
  [blog](https://direct.geteagle.com.au/resources/blog/advertise-off-market-properties-with-new-listing-loop-integration/)
- Juwai [feed documentation](https://support-docs.juwai.com/)
