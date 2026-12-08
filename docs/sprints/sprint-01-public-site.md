# Sprint 1: Public site and seller start

Status: **proposed, awaiting owner approval** (8 December 2026).
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 1. Design reference: mockup 01 (landing page).

## Goal

A private seller who lands on Soldly gets real value before paying anything: what their home
is likely worth, how many buyers are already looking for a home like it, and how much they
would keep compared with paying commission. Starting takes one address and one account, and
it ends with a draft listing and a clear next step. Agencies can see what Soldly offers them
and ask to join. Search engines and AI answer engines can find, read and quote every public
page.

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

1. A public landing page matching mockup 01: hero with address entry, savings calculator, how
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

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 1.1 Public site and landing page

- **P** Landing page matching mockup 01, mobile first, with every section listed above.
- **P** Commission savings calculator. The rate (default 2.5%) and the package compared
  against are settings the super admin can change; the page always says "your agent's rate
  may differ".
- **P** Pricing section showing seller packages (Free, Essentials, Plus, Assisted). Packages
  are a real table (`seller_packages`) the super admin edits; Sprint 2 adds checkout to the
  same table.
- **A** Value before payment: the hero's primary action is the free estimate, not "buy a
  package". The Free plan (estimate, buyer count, draft listing) never asks for a card.
- **A** No made-up proof. No invented reviews, sales counts or agencies. The "help from local
  agents" section explains how it works and shows real partner agencies only once at least
  three are approved; until then it shows a clearly labelled example card with no ratings.
  The hero's product preview is labelled "Example".
- **P** "For agencies" section and a partner enquiry form. Enquiries reach the super admin's
  dashboard and an email inbox, with an audit entry. The section sells Soldly's second income
  stream: **run your own branded private-sale service**. The agency sets its own seller
  packages and prices, sellers sign up through the agency's storefront or link and pay the
  agency directly, unlimited sellers for one monthly subscription (Mantis parity), plus the
  estimate, buyer matching and AI listing that Mantis lacks. Agency plan prices are shown
  only once approved (Sprint 2); until then the call to action is "Book a demo".
- **P** Footer, About, Contact, Privacy policy, Terms of use, Collection notice (Privacy Act,
  APP 5), and a Help page with the most common questions.
- **A** Plain, short copy at a reading age of about 12 (WCAG 2.2 AA and plain-English check).

### 1.2 Address lookup and free price estimate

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

### 1.3 Seller sign-up and start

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

### 1.4 Matched-buyer count and buyer alerts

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

### 1.5 SEO, AEO and content

- **P** Server-side rendering for every public page (Inertia SSR, already in place), unique
  title and description, canonical URL, Open Graph and social cards.
- **P** `sitemap.xml` (generated, split by type), `robots.txt`, Search Console and Bing
  verification by setting.
- **P** Structured data: Organization, WebSite with SearchAction, FAQPage, BreadcrumbList.
- **A** State guides: "Selling privately in NSW" and the same for every state and territory
  (8 pages), covering contract and disclosure rules, cooling off, and agent-free options.
  Written for people and for AI answer engines (clear questions and short direct answers).
  Content is reviewed by Wes before publishing; the pages carry a "last reviewed" date.
- **A** Suburb pages ("Sell privately in Seaview, VIC") are generated, but **indexed only when
  they have real content** (an estimate source, listings or active buyers). Thin pages are
  `noindex`, so Soldly does not get marked down for low-quality pages.
- **A** Performance budget on mobile (4G): Largest Contentful Paint under 2.5 s, layout shift
  under 0.1, interaction delay under 200 ms. Checked with Lighthouse at sprint verification.
- **A** First-party funnel analytics: page view, estimate started, estimate shown, sign-up
  started, sign-up done, recorded in our own database without third-party trackers, so the
  super admin can see the funnel and no cookie banner is needed for it.

## Data and design

New tables:

- `seller_packages`: name, slug, price (cents, GST inclusive), billing note, features (JSON),
  highlighted, sort order, active.
- `price_estimates`: address key, normalised address, suburb, property attributes, low, mid,
  high, confidence, provider, provider reference, fetched at, expires at. Cached per address.
- `property_tracks`: user, address, attributes, last estimate, next send date, active.
- `buyer_searches`: user, suburbs (JSON of suburb ids), property types, min and max price,
  minimum bedrooms, alert frequency, active. Reused by Sprint 9.
- `partner_enquiries`: agency name, contact, email, phone, offices, message, status.
- `consents`: user or email, purpose (collection notice, marketing), wording version, given at,
  withdrawn at, IP.
- `funnel_events`: session key, event, properties, created at (kept 13 months).
- `settings` (platform): savings calculator rate, Turnstile keys, verification codes.

Code:

- `app/Domain/Valuation`: `PriceEstimator` interface, `EstimateResult`, providers, cache.
- `app/Domain/Geo`: `AddressLookup` interface and providers, suburb search.
- `app/Domain/Buyer`: `BuyerSearch` model and `MatchedBuyerCounter`.
- `app/Domain/Marketing`: packages, partner enquiries, consents, funnel events, SEO helpers
  (`Seo` value object shared to every page, sitemap builder).
- Public pages under `resources/js/pages/public/*` using `public-layout.tsx`.

## Decisions needed from the owner

1. **Price estimate data.** Australian estimate data is licensed; there is no free national
   source.
   - (a) **Domain Price Estimate API.** Self-serve developer key, per-call cost, low / mid /
     high with confidence. Terms must allow showing estimates to the public.
   - (b) **Licensed AVM** from PropTrack, Cotality (CoreLogic) or Pricefinder. Strongest data,
     priced per deal through an account manager.
   - (c) **Open state data only** (for example published median prices by suburb). Free, but
     a suburb median, not a property estimate, and coverage differs by state.

   **Recommendation:** build the `PriceEstimator` interface with a Domain adapter (tested
   against Domain's sandbox) and the open-data suburb median as fallback now. Wes chooses
   the production provider before launch; switching is a setting, not a rebuild.
2. **Address lookup.** (a) Google Places (per-lookup cost, data leaves Australia),
   (b) Addressfinder (Australian, per-lookup cost), (c) **G-NAF**, the national address file,
   open data, loaded into our own Meilisearch (no per-lookup cost, data stays in Australia,
   needs about 4 GB of search memory). **Recommendation:** (c) G-NAF, with Addressfinder as
   a drop-in fallback through the same interface.
3. **Google sign-in at launch.** Needs a Google Cloud OAuth client owned by Wes.
   **Recommendation:** yes. Apple sign-in arrives with the mobile apps (Sprint 15).
4. **Package names and prices.** Mockup values: Free $0, Essentials $695, Plus $1,295,
   Assisted $2,995 (GST inclusive). **Recommendation:** use these as editable starting
   values; Wes confirms before launch.
5. **Bot protection.** **Recommendation:** Cloudflare Turnstile (free, no puzzles for most
   people, privacy-friendly).

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 1.1 | `sprint-1.1-landing` | Public layout, landing page, savings calculator, packages, partner enquiry, legal and help pages |
| 1.2 | `sprint-1.2-estimate` | Suburb search, address lookup interface and providers, price estimate interface, providers, cache, estimate page, track my property |
| 1.3 | `sprint-1.3-seller-start` | Address-first sign-up, draft listing, sign-in link, Google sign-in, consents, recovery email |
| 1.4 | `sprint-1.4-buyer-alerts` | Buyer alert sign-up, saved searches, matched-buyer counter with thresholds |
| 1.5 | `sprint-1.5-seo` | Metadata, sitemap, robots, structured data, state guides, suburb pages with index rules, funnel analytics, performance check |

## Out of scope (later sprints)

Payments and checkout (Sprint 2), the full listing form and AI listing (Sprint 3), public
listing pages and storefronts (Sprint 4), the agency marketplace with real prices (Sprint 10),
scored matching and instant alerts (Sprint 9).

## Acceptance checklist

- [ ] Landing page matches mockup 01 on mobile and desktop; WCAG 2.2 AA checks pass
- [ ] Savings calculator and packages read from editable settings and tables
- [ ] No invented reviews, statistics or agencies anywhere on public pages
- [ ] Partner enquiry reaches the super admin and is audited
- [ ] Privacy policy, terms, collection notice and help pages published
- [ ] Suburb search returns the right suburb for typos and postcodes
- [ ] Address lookup works through the interface with the chosen provider and a fallback
- [ ] Estimate shows range, confidence, source and date; low confidence is handled honestly
- [ ] Estimates are cached; rate limit and bot protection are active on public forms
- [ ] Track my property sends a monthly update and can be stopped in one click
- [ ] Sign-up carries the address and creates a draft listing; checklist shows it ticked
- [ ] Sign-in link and Google sign-in work; consents are stored with wording version
- [ ] Buyer alert sign-up creates a buyer with a saved search
- [ ] Matched-buyer count is correct and hides counts under 3
- [ ] Every public page has SSR, title, description, canonical, social cards and valid
      structured data; sitemap and robots are correct
- [ ] State guides published after Wes's review; thin suburb pages are `noindex`
- [ ] Funnel events recorded and visible to the super admin
- [ ] Mobile performance budget met on the landing and estimate pages
- [ ] Tests for every item; CI green; each sub-sprint merged before the next starts
