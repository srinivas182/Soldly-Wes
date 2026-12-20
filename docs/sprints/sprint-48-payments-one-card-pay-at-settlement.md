# Sprint 48: One card for Soldly and SRE, automatic SRE billing, and pay at settlement

Status: complete (16 Dec 2026). Approved by the owner (16 Dec 2026) with the recommended answers: SRE sells its own packages through Stripe
Connect; no platform fee on SRE charges to start; HQ asks Property.Credit and CampaignAgent for partner access and API
documents (link-out with manual confirmation until then); the vendor pays the finance fee; SRE charges on agency
listings go to the agency's card by default, with the option to charge the agent.
48.1 built: SRE Express account and onboarding (Admin → SRE payments, linked from the SRE statement), "Pay SRE through
Stripe" switch (only when the account is ready), SRE part transferred with the seller's package payment, card saved to
the person's own Stripe customer with a notice at checkout, "Remove my saved card" in Settings, refunds take SRE's share
back, the statement shows automatic payments separately. 48.2 built: SRE packages charged off-session in SRE's name
(on_behalf_of + transfer) to the agency's card or the agent's own (agency setting on Portals), sent to SRE once paid;
otherwise a Pay now link (Checkout in SRE's name, saves the card) emailed to the payer (and principals for agency cards);
failed cards retried daily up to 3 tries, unpaid cancelled after 7 days, paid orders SRE couldn't take re-sent hourly
(soldly:sre:payments); HQ full refunds with reverse transfer. While off, SRE still invoices directly. 48.3 built: Property.Credit and CampaignAgent connected by HQ (Admin →
Pricing → Pay at settlement) and by each agency (Payments → Pay at settlement) with the partner's application link,
cost in their words, notice email and key (encrypted); the vendor chooses at checkout and is sent to the partner's
form with the order details; the partner is emailed; HQ or the agency confirms approval with the partner's reference
(order paid by the partner, listing carries on) or marks it declined (card still open); the partner is emailed once
when the home sells or is withdrawn (outbox consumer). Partner APIs replace the manual steps when their documents
arrive. 48.4 built: Admin → Payments report (methods, SRE payments, what needs a look), verification below.

Sub-sprints: 48.1 one card for both (Stripe Connect) · 48.2 SRE billed automatically · 48.3 pay at settlement
(Property.Credit and CampaignAgent) · 48.4 checks, reports and the website.

Timing: payments change money flows, so nothing in this sprint is merged on 18–19 Dec (Real Estate Geelong go-live).
Each sub-sprint goes live behind a switch in Admin, off until tested with real test-mode cards.

## What already exists (code check, 16 Dec)

- Soldly's own Stripe account: private sellers buy packages and add-ons (card, or Afterpay where switched on, GST
  included, promo codes); agencies pay subscriptions by card (Stripe Checkout), with the SRE member price.
- Stripe Connect for agency storefronts: orders on an agency's storefront are paid to the agency's own Stripe account.
- SRE: packages are ordered from a listing, but **SRE invoices the agent itself**; Soldly keeps a copy. A private
  seller's package that includes SRE shows the SRE part as its own invoice line, and Soldly pays SRE from a monthly
  statement.
- Integrations page (HQ and per agency) with encrypted keys, where new partners can be added.

Gaps: the buyer of a package enters a card with Soldly and is then invoiced separately by SRE; SRE billing is manual;
vendors cannot pay at settlement.

## What the leaders do

| Who | Strength | Weakness |
| --- | --- | --- |
| Mantis | Integrates CampaignAgent so agents send a payment link and vendors pay now or later | Vendor-paid advertising only; private sellers on its private-sale product still pay up front |
| Rex, VaultRE, AgentBox, Realhub, Realtair | CampaignAgent connected with the agency's own integration key; finance applications created from the quote, no double entry | Each agency must set it up; the CRM fee is separate from the vendor's marketing; no single card across services |
| SaleByHomeOwner (private sale) | "Pay at Settlement" at checkout through Property.Credit, nothing to pay today | One finance partner only; no card-saving across services |
| Domain (MarketNow) | Pay-later gateway offered to its agents | Tied to Domain's agents; not for private sellers |
| realestate.com.au, Buymyplace | Card at checkout | No pay at settlement; no partner billing in one step |

## 48.1 One card for both (Stripe Connect)

Design after the code check (16 Dec): Soldly already charges through Stripe Checkout, and agency storefront orders are
charged on the agency's own Stripe account. So:

- **socialrealestate.ai gets an Express connected account** on Soldly's Stripe platform. HQ starts Stripe's own
  onboarding from Admin → Partners → SRE; SRE's bank details never touch Soldly. Everything below is behind an Admin
  switch ("Pay SRE through Stripe"), off until SRE's account is ready.
- **Private sellers' packages that include SRE**: one Checkout, one card entry. The SRE part of the same payment goes to
  SRE's account automatically (a Stripe transfer with the charge), instead of Soldly paying SRE from the monthly
  statement. The total and the invoice don't change (the SRE line already says it is paid to SRE). The statement now
  shows these as "paid automatically".
- **The card is saved** (with the buyer's consent shown at checkout) to their own Stripe customer on Soldly's account, so
  SRE packages and later purchases don't ask for it again. "Remove my card" is always available.
- Cards are held only by Stripe; 3-D Secure when the bank asks.
- Not in this sprint: reusing the saved card on an agency's own storefront (their Stripe account). That needs Stripe's
  card form on our pages rather than Stripe Checkout; it is listed for a later sprint.

## 48.2 SRE billed automatically

- **SRE's own packages ordered from a listing** are charged straight away **in SRE's name** (SRE is the seller and its
  name is on the statement) to the saved card: the agency's card on file for agency listings by default, or the
  agent's own card if the agency chooses that in Settings. The order goes to SRE only once paid.
- No saved card, a declined card or a bank asking to confirm: the order waits, the payer is emailed a "Pay now" link
  (Stripe Checkout, which also saves the card), and after 7 days unpaid the order is cancelled and SRE is told.
- HQ sees every SRE payment (Admin → Partners → SRE payments) and can refund one in full, taking the money back from
  SRE's account; nothing is refunded silently.
- SRE receives an event for each paid, failed, cancelled or refunded payment.

## 48.3 Pay at settlement (Property.Credit and CampaignAgent)

- **Two partners in Integrations**, both optional: **Property.Credit** and **CampaignAgent**. **HQ** connects them for
  Soldly's own packages (private sellers); **each agency** connects its own account for its storefront and vendor
  marketing, using the key the partner issues to them.
- At checkout the **vendor chooses**: pay now (card, Afterpay where on) or pay at settlement with any partner that is
  connected. Each option shows its cost plainly from the partner's own terms (e.g. CampaignAgent's flat fee) and when
  it must be repaid (the earlier of settlement, withdrawal or the partner's deadline). Soldly doesn't recommend a
  lender or give credit advice; the partner's own disclosure is shown and linked.
- The vendor applies on the partner's form (opened from checkout with the address, package and amount filled in). The
  order shows "Waiting for finance approval". On approval the order is marked paid by the partner and the listing goes
  live. If the partner has no API for this yet, HQ or the agency confirms the approval by hand, with the partner's
  reference recorded and audited.
- When the listing is sold, settles or is withdrawn, the partner is told (by API where offered, otherwise an email
  to the partner's address set in Integrations), so repayment happens at settlement.
- Mixed orders: SRE items can be paid at settlement too only if SRE agrees; otherwise they are charged to the card
  and the Soldly part is financed.

## 48.4 Checks, reports and the website

- Tests (Stripe and partners faked): card saved once and reused for Soldly, SRE and storefront items; `on_behalf_of`
  and transfers; failed payment and retries; automatic SRE transfers; pay-at-settlement choice, approval, manual
  confirmation, settlement notice; nothing charged twice.
- Admin → Payments report: by method (card, Afterpay, Property.Credit, CampaignAgent), SRE transfers, failures.
- FeatureCatalogue: one card for everything; pay at settlement.

## Decisions (owner, 16 Dec 2026)

1. SRE is the seller of its own packages, through Stripe Connect (an Express account).
2. No platform fee on SRE charges to start.
3. HQ asks Property.Credit and CampaignAgent for partner access and API documents; until then vendors apply on the
   partner's form and HQ or the agency confirms approvals by hand.
4. The vendor pays the finance fee, under the partner's own terms.
5. SRE packages on agency listings go to the agency's card by default; the agency can choose the agent's own card.

## Verification (48.4)

| Item | Code | Tests |
| --- | --- | --- |
| SRE Express account, onboarding, status, switch only when ready | `SreStripe`, `SrePaymentsController`, `ConnectAccountChanged` | `OneCardSreTest`, `sre-payments.test.tsx` |
| SRE part sent to SRE with the seller's package payment; card saved with a notice | `Payments::checkout/markPaid`, `Customers` | `OneCardSreTest` |
| Remove my saved card | `ProfileController::removeCard`, `Customers::removeCards` | `OneCardSreTest` |
| Refunds take SRE's share back; statement shows automatic payments | `Payments::refund/recordRefund`, `SreStatements` | `OneCardSreTest` |
| SRE packages charged in SRE's name to the agency's or agent's card, sent when paid | `SreBilling::charge/attempt/paid`, `SrePackages::order/send` | `SreBillingTest` |
| Pay now link, retries, 7-day cancel, resend to SRE, HQ refunds | `SrePayController`, `SreBilling::sweep/refund`, `soldly:sre:payments` | `SreBillingTest`, `sre-pay.test.tsx` |
| Pay at settlement: partners per owner, vendor choice, approve/decline, settlement notice | `PayLater`, `PayLaterController`, `PayLaterConsumer`, `CheckoutController` | `PayAtSettlementTest`, `pay-later.test.tsx`, `seller-checkout.test.tsx` |
| Payments report: methods, SRE, needs a look | `PaymentsReport`, `admin/payments-report.tsx` | `PaymentsReportTest`, `payments-report.test.tsx` |
| Website | `FeatureCatalogue` (sprint 48 items) | `FeatureCatalogueTest` |

Not in this sprint: reusing the saved card on an agency's own storefront (needs Stripe's card form on our pages), and
the partners' APIs (waiting for their documents). Everything is off until HQ (and each agency) switches it on.

## 48.20 Package form fits where it opens (QA round 2, 19 Dec 2026)

Found while preparing the round-2 retest report for PACK-01. Clicking a starter package or Edit now
opens the form inside the package list. That space is about 500px wide, but the form switched to
two columns (form plus "What sellers will see") from the window width, so on a laptop the form
fields and the preview were squeezed into thin columns and the preview text wrapped one word a line.

- The form uses Tailwind container queries (`@container`, `@3xl:` and `@md:`): side by side only when
  the form itself is at least 48rem wide. In the narrow list the preview sits under the form.
- Test: `resources/js/pages/areas/agency/packages.test.tsx`.

## 48.21 Payments CSV for a month (PAYM-01, QA round 2, 19 Dec 2026)

QA retest: the Payments report tab had no download. The 48.18 link on Billing → Payments only led
to that tab. Test PAYM-01 expects "a file with every payment, GST shown separately".

- "Download <month> (CSV)" beside the month picker on Admin → Billing and payments → Payments report.
- `GET /admin/payments-report.csv?period=YYYY-MM` (super admins, 20 a minute). One row per payment
  taken that month (Soldly's and agencies', paid, no charge or refunded; not pending or cancelled):
  date (Sydney), receipt, buyer, email, what it was for, listing, paid to, method, total inc GST, GST,
  total ex GST, refunded, status. An empty month still has its headings. Cells that start like a
  spreadsheet formula are made safe (the same writer as the revenue CSV).
- Tests: `PaymentsReportTest` and `payments-report.test.tsx`.

## 48.22 Fixes found while making the Wes demo guide (20 Dec 2026)

Found by running every journey end to end on a fresh demo copy for the owner presentation.

1. The demo's ended promo code (ENDED10) was filed under Soldly's house storefront. Soldly's own codes
   have no storefront (checkout and HQ's Promo codes page look them up that way), so on
   soldsolo.com.au the code said "not valid" instead of "expired", and HQ could not see it. The demo
   accounts command now files it with no storefront and removes the misfiled copy.
2. The agency setup checklist had no "Do this now" link on three steps. Head office now links to the
   new Offices section (48.23), "Connect a portal" to Portals and "First listing" to Listings.

## 48.23 Offices (20 Dec 2026)

Gap found while making the Wes demo guide: plans are sold by number of offices (Starter 1, Pro 3,
Network unlimited), brand kits and agents belong to an office, and the setup checklist asks for a
head office, but there was no screen to add an office. Only the demo data had one, so a new agency
could never finish its checklist.

What the market leaders do: Rex, VaultRE and AgentBox all keep a list of offices (branches) with
address, phone and email, mark one as head office, and use it on listings, letterheads and portal
feeds. Their weakness is that branch set-up is an admin or support task, often by email. Mantis
(private sale) has no offices at all.

Built (principal and admin, "Offices" on Set up your agency, `/agency/setup#offices`):

- List of offices: name, address, phone, email, head office badge, how many team members and
  listings use it.
- Add an office: name, street address, suburb (the suburb picker), phone, email. The first office
  is the head office automatically. The plan's office limit is checked: "Your Pro plan includes 3
  offices. Move to Network for more." with a link to Billing.
- Edit an office, make another office the head office (only one at a time).
- Remove an office: refused for the only head office while others remain (make another the head
  office first). Team members and listings on it are kept and lose the office; its own brand kit
  is removed, and the confirmation says so.
- Agents and assistants can see nothing here (settings permission). Every change is in the audit log.
- Tests: `tests/Feature/Agency/OfficesTest.php`, `resources/js/components/soldly/agency-offices.test.tsx`.

## 48.24 Each action has its own rate limit (20 Dec 2026)

Found while making the Wes demo guide: the first click on "Preview the first sync" (CRM) said
"Too many tries in a short time".

Cause: Laravel keys a plain limit such as `throttle:5,1` by the signed-in user alone, so all 197
throttled routes shared one counter per person. After a few ordinary actions elsewhere, any strict
limit (5 a minute) was already used up. Guests were keyed by IP the same way.

- `App\Http\Middleware\ThrottlePerRoute` replaces the `throttle` alias: the key adds the route's
  name (or method and path). Named limiters (`throttle:api`, `throttle:address-lookup`) are unchanged.
- Two demo-only placeholders that every live agency saw are now generic: "Your local specialist"
  (agent tagline) and "e.g. 12 Smith Street" (address box). Seaview is the made-up demo suburb.
- Test: `tests/Feature/Ops/ThrottlePerRouteTest.php` (fails without the fix).

## 48.25 An agency's own listing, from start to the portals (20 Dec 2026)

Found while making the Wes demo guide. An agency or agent could not list a home for sale in the back
office at all: sale listings only came from private sellers, a CRM sync or an import, and a draft
started any other way had no way to go live.

What the market leaders do: Rex, VaultRE and AgentBox start a listing from the address, assign the
lead agent, and the agent works it up before a principal or admin approves it for the portals. Their
weakness: approval is often informal (no queue, no due time) and portal status is buried. Mantis has
no agency listings.

Built:

- **New listing for sale** (`/agent/listings/new`, `/agency/listings/new`): address, suburb, state
  (the agency's licence state first), postcode, type, bedrooms, bathrooms, car spaces, how it is
  sold, an optional price guide, and (principal or admin) the lead agent from the team. Then the
  Listing Studio. Buttons on My listings and Listings; the setup checklist's "First listing" step
  opens it. Assistants can't start listings.
- **Send for approval** in the studio's Review step for the agency's own listings (no private
  seller). Refused with what is still missing. It goes to the agency's Approvals queue (principals
  and admins are emailed, one business day). The seller package rule now applies only to private
  sellers' listings.
- **Approvals** speak to agents for agency listings: "Agent: name · email" (it showed a broken
  "mailto:null"), "Send back to the agent", the lead agent as the default contact, and the agent is
  told the outcome. Page wording covers sellers and agents.
- **Licence verified sends held listings now.** Verifying the licence moved held listings to
  "queued" but nothing sent them until the daily "stuck listings" job.
- **Portals on the demo**: realestate.com.au and Domain answer like their APIs through the demo
  guard, so a demo listing goes live there with an ad link (before: sign-in failed, "refused" emails).
- Tests: `NewSaleListingTest`, `TeamAndLicenceTest`, `DemoModeTest`.

## 48.26 Agent websites, the page check, amounts paid and today's revenue (20 Dec 2026)

Found while making the Wes demo guide:

- **Agent websites could not be saved** when the agency sets the look (the default). The editor
  sends "" for the plain look and the server treated that as a change: "Your agency sets the look of
  your pages." on every save. "" and no look are now the same, and agents whose agency sets the look
  no longer see the Design choice. Test: `AgentWebsitesTest`.
- **Page check**: a form's Send button and the featured home's button were flagged "This button has
  no link". Only buttons that take a link are checked now. Test: `PageAiTest`.
- **Amount paid**: a seller's "Your packages" showed the package price before GST, not what they
  paid (GST and promo code included). It shows "$714.50 paid". Test: `packages.test.tsx`.
- **Revenue and growth** included only the nightly snapshot (up to yesterday), so today's sales were
  missing (on the demo, which resets every night, the page looked empty). The current month now adds
  today so far; MRR and active people stay as recorded. Test: `RevenueReportTest`.

## 48.27 Price shows on a back-office listing (found in the Wes walkthrough, 20 Dec 2026)

**Found:** an agent started 14 Pakington Street with a guide of $850,000 to $920,000. The public page showed
"Contact seller" instead of the price, and the enquiry form said details go "to the seller". The new-listing
form saved the numbers but never set how buyers see the price, so the studio later dropped the top figure.

**Market check:** Mantis, realestate.com.au and Domain show the agent's price guide as entered, and an agency
listing always says "Contact agent". Rex and VaultRE make the agent pick a display option separately, which is
easy to miss. We set it from what was typed, and the agent can still change it in the studio.

**Built:**
- The new-listing form sets the price display from what was entered: a range, one price, or "Offers over".
- Price text is worked out at once, so the studio, approvals and the public page agree from the start.
- A hidden price says "Contact agent" on an agency's own listing and "Contact seller" on a private seller's.
- The enquiry form says details go to the agent, or to the seller for a private sale.

**Tests:** NewSaleListingTest covers range, single price, offers over and the hidden-price wording.

## 48.28 QA round 3 (Parul, end-to-end guide, 20 Dec 2026)

Parul ran the 72 tests in the guide for Wes: 59 passed, 3 failed, 10 were blocked. Causes and fixes:

| Test | What happened | Cause | Fix |
|---|---|---|---|
| J2-02 | Confirm-email link gave "403 Invalid signature" | The link was signed over the whole address. Signing in on another SoldSolo address (an agency's own site) and coming back, or opening it after 60 minutes, broke it | Link signed over the path only (`signed:relative`); works for 24 hours; an old link now shows "That link has expired..." with a button for a new one, or the sign-in page |
| J9-01 | "Start with Essentials" ended on the buyer dashboard | Where the person was going was only kept in the browser session, so confirming in another browser (or after sign-up used it up) lost it | The confirm link carries where they were going (signed, same-site paths only); sign-up returns them there too |
| J6-02 | No "Our team" on the storefront | The team page only listed agents switched on in Storefront > Team, which defaulted to off | An agent appears under Our team once their page is published, until the agency picks its own team (`storefronts.team_saved_at`). Existing published agents now show |
| J7-02 | New buyer contact not synced to VaultRE | The demo saved Northbank's CRM connection as "live", which the sync never ran for (it runs for active, syncing, failing) | Seeder fixed; migration turns "live" into "active" |
| J8-03 to J8-06, J8-05b | No private-selling packages at Northbank | Testers had changed the shared demo, and the nightly reset was paused | `DemoFixtures` puts back private selling, packages, the demo payments account, Our team, full service and the CRM status on every deploy; it only adds or switches on |
| X-05 | "No local agencies offer full service here yet" | The demo never had an agency offering full service | `DemoFixtures`: Northbank offers full service (negotiation service, terms, a licensed marketplace agent) across Australia |
| X-01 to X-03 | 503 on the buyer sign-in button | The one-click buyer account was missing (the button answers 503 "demo is being rebuilt" when it is) | `soldly:demo:accounts` puts the one-click buyer and seller back |

**Market check.** Mantis, realestate.com.au and Domain list every agent on an agency profile by default; Rex and
VaultRE storefronts need each agent switched on, which is the gap Parul hit. Verification links on most platforms
last 24 hours or more and offer a new link when expired, rather than an error.

**Tests:** EmailVerificationTest (any host, next path, expiry, safe paths, 24 hours, package journey),
DemoFixturesTest, DemoAccountsTest, AgentWebsitesTest (Our team after publishing), DemoModeTest.
