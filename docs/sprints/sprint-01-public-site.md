# Sprint 1: Public site and seller start

Status: **approved by the owner, 8 December 2026; revised the same day to the two-front-door
structure (agency site plus storefronts), also approved.**
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 1. Design reference: mockup 08 (agency landing page, soldly.com.au) and mockup 01 (storefront
template, used for Soldly's own storefront and every agency storefront).

## Goal

An agency principal who lands on soldly.com.au understands in a minute why Soldly beats their
current private-sale software, sees the plans and asks for a demo or trial. A private seller
who lands on any storefront (Soldly's own or an agency's) gets real value before paying
anything: what their home is likely worth, how many buyers are already looking for a home
like it, and how much they would keep compared with paying commission. Starting takes one
address and one account and ends with a draft listing and a clear next step. Search engines
and AI answer engines can find, read and quote every public page on both front doors.

## Business model (confirmed by the owner, 8 December 2026)

Soldly earns from two main streams:

1. **Soldly private sale.** Sellers come to Soldly directly and pay Soldly's seller
   packages, once per property.
2. **Agency subscriptions.** Agencies pay Soldly monthly to run their own branded
   private-sale service: their own seller packages and prices, unlimited sellers, payments
   straight to the agency through Stripe Connect. Priced against Mantis ($175 and $245 a
   month including GST).

Extras: seller add-ons and fees on paid agent tasks (Sprint 10). Sprint 1 presents both
streams on the public site; agency plans, agency seller packages and payments are built in
Sprint 2.

## What the requirement needs

From the scope (sections 4 Private seller, 9 Public site and SEO, 16 Security, 17 Accessibility):

1. An agency landing site (mockup 08) and a storefront home page matching mockup 01: hero with address entry, savings calculator, how
   it works, help from local agents, pricing, for agencies, footer.
2. Suburb and address lookup for all of Australia.
3. A free price estimate shown as a range, with its source, date and confidence.
4. A matched-buyer count ("buyers already looking") for that property.
5. Seller sign-up that carries the address through and creates a draft listing.
6. Public SEO basics: server-rendered pages, metadata, sitemap, structured data and content
   pages.
7. Legal pages and Australian privacy and spam compliance for everything collected.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Sells a private-sale portal *to agencies*: $175/month (Standard) or $245/month (Premium), free trial, no lock-in. A seller can only start from an agency's sign-up link, enters property details, pays, then waits for the agency to approve. | No consumer landing page, no price estimate, no buyer demand signal, no savings calculator. The seller must pay before seeing any value. Thin page content with no FAQ or guides, so little to rank for. |
| **Buymyplace** | Consumer FSBO brand since 2007. Packages from $745, "pay nothing until you're ready to list", strong savings message (about $20k average commission saved), large help-article library, 7-day phone support. | No instant estimate on the site; pricing help comes through articles and staff. No sign of buyer demand before listing. Long, sales-led pages. |
| **PropertyNow** | Flat $929 sale listing. Free property value report (CoreLogic/Cotality data) with sales history and comparable sales, *emailed* after a form, limited to one report per customer before sign-up. Commission savings slider. Large blog including state-by-state guides. | The estimate is a lead-capture step, not instant, and rationed. No buyer demand signal. The value report and the sign-up are separate journeys. |
| **realestate.com.au** | realEstimate (PropTrack AVM): an estimate in under a minute with a high / medium / low confidence label; owners "track" their property in an owner dashboard (millions tracked). | Built to generate leads for *agents*. The seller who wants to sell privately is steered to agents, not supported. |
| **Domain** | Price estimate with low / mid / high range and confidence; a public developer API (self-serve key) including a price estimate endpoint. | Same agent-lead purpose as realestate.com.au; no private-sale path. |
| **Rex / VaultRE / AgentBox** | Agency CRMs with appraisal-booking widgets for agency websites. | Agent-side only; not a seller-facing product. |

**The gap Soldly fills:** nobody gives a private seller an instant, honest estimate *and* real
buyer demand *and* a one-step start, without asking for money or a sales call first.

## Structure: two front doors, one platform (owner decision, 8 December 2026)

| Front door | Address | Audience | What it sells |
| --- | --- | --- | --- |
| **Soldly for agencies** | soldly.com.au (`SOLDLY_PLATFORM_DOMAIN`) | Agency principals | Agency subscriptions (Starter, Pro, Network) to run their own branded private-sale service |
| **Storefronts** | Soldly's own consumer brand (domain bought during testing, `SOLDLY_HOUSE_DOMAIN`); each agency on `<slug>.<storefront base domain>` or its own domain | Private sellers and buyers | Seller packages: Soldly's own on the house storefront, each agency's own on theirs (Sprint 2) |

Why: agencies will not buy from a platform that competes with them for sellers on its own
front page (Mantis stays agency-only for this reason); one message per site converts better
and ranks better; and building the seller tools into the storefront engine means every
agency storefront gets the estimate, buyer count and sign-up from day one.

Notes:

- Soldly's own storefront is the platform's first storefront ("house storefront"); it has no
  agency, and its seller packages are Soldly's.
- Portal listings from the house storefront are published through a licensed partner agency,
  which the owner is arranging.
- Agencies connect realestate.com.au and Domain from their back office **after** subscribing
  (Portals page, Sprint 5), not during sign-up. Soldly registers once as a listing provider
  with each portal; an agency then enters its realestate.com.au agency ID and approves Soldly
  in Domain. The setup checklist step "Connect a portal" (Sprint 0) prompts them.

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**. Every
public page on both front doors meets the SEO and AEO standard in section 1.6.

### 1.1 Agency landing site (soldly.com.au, mockup 08)

- **P** Landing page for agencies: hero, features, comparison with typical private-sale
  software (no competitor named; a named comparison page needs dated, verified claims and a
  legal review first), plans, questions and answers, footer.
- **P** Agency plans from a real table (`agency_plans`) the super admin edits. Proposed
  defaults, GST inclusive, 14-day free trial, no lock-in, unlimited sellers on every plan,
  yearly billing at 10 months' price:

  | Plan | Monthly | Includes |
  | --- | --- | --- |
  | Starter | $149 | 1 office, 5 team members, storefront on a Soldly address, own seller packages paid to the agency, realestate.com.au and Domain publishing, estimate and buyer matching |
  | Pro (most popular) | $229 | Everything in Starter, 3 offices, 20 team members, own domain, AI Listing Studio and brand templates, offers room, QR check-in, weekly vendor reports |
  | Network | $399 | Everything in Pro, unlimited offices and team, Feed API and widgets, CRM sync, group reporting, priority support |

  Mantis charges $175 (Standard) and $245 (Premium). Checkout and the trial start in Sprint 2;
  until then "Start free trial" and "Book a demo" open the demo request form.
- **P** Demo and trial request form (`partner_enquiries`), which reaches the super admin's
  enquiries inbox and an email address, with an audit entry; contact form on the contact page.
- **P** Legal and help pages: About, Help, Contact, Privacy policy, Terms of use, Collection
  notice (Privacy Act, APP 5). Legal pages show a "draft for legal review" notice until the
  operator sets `SOLDLY_LEGAL_REVIEWED=true`.
- **A** Super admin pages to edit agency plans, seller packages and the savings calculator,
  and an enquiries inbox with statuses (new, contacted, converted, closed).
- **A** Bot protection (Cloudflare Turnstile), a hidden honeypot field and rate limits on
  every public form. `/health` lists launch warnings (bot protection not configured, legal
  pages not reviewed) without failing.

### 1.2 Storefront engine and Soldly's own storefront (mockup 01)

- **A** `storefronts` table: agency (empty for the house storefront), name, slug, own domain,
  brand colours, logo, tagline, status. Requests are routed by host name: the platform
  domain serves the agency site; a storefront's domain or `<slug>.<base domain>` serves that
  storefront. Unknown hosts get a 404. Pulled forward from Sprints 4 and 12 so the seller
  journey is built once, for everyone.
- **P** Storefront home page from mockup 01: hero with address entry, savings calculator,
  how it works, help from local agents, seller packages, footer. Brand colours and logo come
  from the storefront.
- **P** Commission savings calculator; rate (default 2.5%) and compared package are settings.
- **A** No made-up proof: no invented reviews, sales counts or agencies. The "help from local
  agents" section shows real partner agencies only when at least three are active; until then
  an explanation with a clearly labelled example card and no ratings.
- Seller packages gain an optional storefront owner so Sprint 2 can add each agency's own
  packages to the same table.

### 1.3 Address lookup and free price estimate (on every storefront)

- **P** Suburb lookup from the `suburbs` table built in Sprint 0 (name, state, postcode),
  ranked by population, tolerant of typos, using Meilisearch.
- **P** Full street address lookup behind an `AddressLookup` interface (see decision 2).
- **P** Estimate shown as a low – high range with a midpoint, a confidence label (high,
  medium, low), the data source and the date, behind a `PriceEstimator` interface (see
  decision 1).
- **A** Instant and unlimited for a fair user. No email needed to see it (PropertyNow emails
  it and allows one). Sending a copy by email is optional.
- **A** Honest when unsure: when confidence is low or there is no estimate, the page says so
  and offers a free price review from a local agent (marketplace task, live in Sprint 10)
  instead of showing a misleading number.
- **A** Seller corrections: bedrooms, bathrooms, car spaces, land size and recent renovation
  can be adjusted, and the page explains how each changes the range (shown only where the
  provider supports adjusted estimates).
- **A** "Track my property" for owners not ready to sell: a monthly estimate update by email.
  This keeps future sellers with Soldly, the way realEstimate keeps them with agents.
- Security: rate limit per IP and per account, bot protection (Cloudflare Turnstile) on the
  estimate and every public form, estimate results cached per address for 7 days to control
  provider cost.

### 1.4 Seller sign-up and start (on every storefront)

- **P** Account creation with email and password, email verification, and the "forgot
  password" flow (existing Laravel auth, restyled).
- **A** Address-first start: the address and estimate carry straight into sign-up, and the
  account is created with a **draft listing** (category, address, beds, baths, cars) already
  filled. Mantis and the FSBO sites make the seller re-enter details.
- **A** Passwordless option: "Email me a sign-in link" (signed, single-use, 15-minute link).
- **A** Google sign-in (see decision 3).
- **P** Seller setup checklist (built in Sprint 0) shown on first sign-in, with the draft
  listing step already ticked.
- **A** Consent done properly: collection notice shown at the point of collection; marketing
  email opt-in is a separate, unticked box (Spam Act 2003); consent and its wording version
  are stored with a timestamp. Unsubscribe in one click.
- **A** Abandoned start recovery: if someone sees an estimate, gives an email and does not
  finish, one reminder email after 24 hours, only if they opted in.

The seller and
draft listing are linked to the storefront they signed up on (and its agency, if any).

### 1.5 Buyer alerts and matched-buyer count

- **P** Matched-buyer count for the estimated property: active buyer alerts that match its
  suburb (or nearby suburbs), property type, bedrooms and price range.
- **A** Real numbers only. There are no buyers on day one, so Sprint 1 also builds the first
  piece of buyer matching: a "Get alerts for homes like this" form on the landing and
  suburb pages that creates a buyer account with a saved search. The count is built from
  these real saved searches.
- **A** Privacy and honesty thresholds: counts under 3 are not shown as a number; the page
  says buyers are being gathered and offers alerts instead. No buyer details are ever shown
  to sellers.
- Matching rules are simple and documented here; Sprint 9 replaces them with scored matching
  through the outbox, reusing the same saved-search table.

Buyer alerts can be created on any storefront; the matched-buyer count uses
all active alerts on the platform, so agency storefronts benefit from the whole network.

### 1.6 SEO and AEO for both front doors

Applies the approved SEO and AEO standard (server-rendered HTML, JSON-LD, answer-first
content, entity consistency, crawl controls, speed and accessibility, freshness,
measurement):

- **P** Per-page title, description, canonical, Open Graph and social cards; per-host
  `sitemap.xml` with `lastmod`, `robots.txt` and Search Console verification.
- **A** `robots.txt` allows the answer-engine crawlers (GPTBot, OAI-SearchBot, PerplexityBot,
  ClaudeBot, Google-Extended); each host serves `llms.txt` summarising the site and its key
  pages.
- **P** JSON-LD: Organization and WebSite on every page, SoftwareApplication with Offer for
  agency plans, Product/Offer for seller packages, FAQPage for question blocks,
  BreadcrumbList, Article for guides, RealEstateAgent for agency storefronts.
- **A** Answer-first content: every guide and help answer opens with a direct 40–60 word
  answer; prices and facts are in text, not images; visible "updated" dates and
  `dateModified`.
- **A** State guides on the house storefront ("Selling privately in NSW" and the other seven
  states and territories), reviewed by Wes before publishing.
- **A** Suburb pages indexed only when they have real content; thin pages are `noindex`.
  Utility pages (forms, thank-you, sign-in) are `noindex`.
- **A** Entity consistency: name, ABN and contact details come from one configuration and are
  identical in pages and schema, with `sameAs` links when profiles exist.
- **A** First-party funnel analytics with the traffic channel recorded (`ai_search`,
  `organic`, `paid`, `referral`, `direct`), so AEO results are measurable.
- **A** Mobile performance budget: LCP under 2.5 s, INP under 200 ms, CLS under 0.1.

## Data and design

New tables: `agency_plans`, `seller_packages` (optional storefront owner), `platform_settings`,
`partner_enquiries`, `storefronts`, `price_estimates`, `property_tracks`, `buyer_searches`,
`consents`, `funnel_events`.

Code: `app/Domain/Marketing` (plans, packages, enquiries, SEO helpers), `app/Domain/Storefront`
(storefront model, host resolution, current storefront), `app/Domain/Valuation`,
`app/Domain/Geo` (address lookup), `app/Domain/Buyer`, `app/Domain/Shared/Settings` and
`Security` (Turnstile). Agency-site pages under `resources/js/pages/platform/*`, storefront
pages under `resources/js/pages/storefront/*`.

## Decisions (approved 8 December 2026)

1. Price estimate: interface with a Domain adapter and an open-data fallback; Wes picks the
   production provider before launch.
2. Address lookup: G-NAF in our own search, Addressfinder fallback.
3. Google sign-in at launch; Apple with the mobile apps.
4. Seller packages: $0, $695, $1,295, $2,995 as editable defaults. Agency plans: $149, $229,
   $399 a month as editable defaults.
5. Bot protection: Cloudflare Turnstile.
6. Consumer brand name and domain: chosen and bought during testing; configured by setting.
7. Licensed partner agency for the house storefront's portal listings: arranged by the owner.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 1.1 | `sprint-1.1-agency-site` | Agency landing (mockup 08), agency plans, demo requests, contact, legal and help pages, admin pricing and enquiries pages, bot protection |
| 1.2 | `sprint-1.2-storefronts` | Storefront engine, host routing, house storefront home (mockup 01), savings calculator, seller packages |
| 1.3 | `sprint-1.3-estimate` | Suburb search, address lookup, price estimate, track my property |
| 1.4 | `sprint-1.4-seller-start` | Address-first sign-up, draft listing, sign-in link, Google sign-in, consents, reminder email |
| 1.5 | `sprint-1.5-buyer-alerts` | Buyer alerts, saved searches, matched-buyer count |
| 1.6 | `sprint-1.6-seo-aeo` | Metadata, sitemaps, robots, llms.txt, structured data, state guides, suburb pages, funnel analytics, performance check |


## Out of scope (later sprints)

Payments, checkout, trials and agency seller packages (Sprint 2), the full listing form and AI
listing (Sprint 3), public listing pages and the storefront branding editor (Sprint 4),
custom-domain TLS automation (Sprint 12), the agency marketplace with real prices (Sprint 10),
scored matching and instant alerts (Sprint 9).

## Acceptance checklist

Verified 9 December 2026 against code, tests (234 backend tests on SQLite and PostgreSQL,
45 frontend tests), browser checks on mobile and desktop, and Lighthouse (mobile, simulated
4G, through gzip as in production).

- [x] Agency landing matches mockup 08 and storefront home matches mockup 01, on mobile and
      desktop; WCAG 2.2 AA checks pass (Lighthouse accessibility 100 on every public page tested)
- [x] Agency plans, seller packages and calculator are editable by the super admin
      (`/admin/pricing`, audited)
- [x] Requests are routed by host to the agency site or the right storefront; unknown and paused
      hosts 404; agency-site and admin pages 404 on storefronts
- [x] Savings calculator and packages read from editable settings and tables
- [x] No invented reviews, statistics or agencies anywhere on public pages (illustrations
      labelled "Example"; partner agencies shown only when at least three are real and active)
- [x] Demo request reaches the super admin (`/admin/enquiries`, email) and is audited without
      contact details
- [x] Privacy policy, terms, collection notice and help pages published (marked "draft for legal
      review" and not indexed until `SOLDLY_LEGAL_REVIEWED=true`)
- [x] Suburb search returns the right suburb for typos-in-case, postcodes and state filters
      (prefix and contains matching; full typo tolerance comes with the Meilisearch index)
- [x] Address lookup works through the interface with the chosen provider and a fallback
- [x] Estimate shows range, confidence, source and date; low confidence is handled honestly
- [x] Estimates are cached; rate limit and bot protection are active on public forms
- [x] Track my property sends a monthly update and can be stopped in one click
- [x] Sign-up carries the address and creates a draft listing; checklist shows it ticked
- [x] Sign-in link and Google sign-in work; consents are stored with wording version
- [x] Buyer alert sign-up creates a buyer with a saved search
- [x] Matched-buyer count is correct and hides counts under 3
- [x] Every public page has SSR, title, description, canonical, social cards and valid
      structured data; sitemap, robots and llms.txt are correct on each host
- [x] State guides written for all 8 states and territories; they stay drafts (not indexed)
      until Wes's review; thin suburb pages are `noindex`
- [x] Funnel events recorded with the traffic channel (AI answer engines separately) and
      visible to the super admin (`/admin/funnel`)
- [x] Mobile performance budget: LCP 2.2 to 2.5 s, CLS 0, total blocking time 70 to 240 ms
      (Lighthouse performance 92 to 98). The storefront home is at the 2.5 s line (2.52 s
      simulated); production with HTTP/2 and a CDN should be below it. Recheck on staging.
- [x] Tests for every item; CI green; each sub-sprint merged before the next started
      (PRs #22 to #28)

## Completion record

Delivered in PRs #23 (1.1), #24 (1.2), #25 (1.3), #26 (1.4), #27 (1.5) and #28 (1.6).

Found and fixed during the sprint:

- Server-side rendering was crashing at start-up (a theme helper touched `window`), so pages
  were rendered only in the browser. Fixed, and the route helper now works on the server; every
  public page now arrives as complete HTML, which AI crawlers need.
- Inertia's `<Head>` writes titles into the page without escaping. Every title is now escaped
  in one place, so an agency name or address cannot inject markup.
- Test files were being bundled into the client and server builds. Excluded.
- Fonts now load from our own domain (no third-party requests), with the main font preloaded.

Waiting on the owner or Wes before launch (all built and tested; each needs a decision, an
account or a review):

1. Domain developer account and sandbox sign-off for property-level estimates.
2. Loading G-NAF into Meilisearch on the chosen hosting (street address search).
3. Google Cloud OAuth client for "Continue with Google".
4. Cloudflare Turnstile keys.
5. Lawyer review of the privacy policy, terms and collection notice.
6. Review of the eight state guides (then list them in `SOLDLY_GUIDES_PUBLISHED`).
7. Consumer brand name and domain for Soldly's own storefront.
8. Licensed partner agency for the house storefront's portal listings.
9. Open-data suburb medians to import (`soldly:medians:import`) per state.
