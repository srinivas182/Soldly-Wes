# Sprint 2: Packages, payments and approvals

Status: **approved by the owner, 8 December 2026, with all eight recommendations.**
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 2. Builds on Sprint 1 (agency plans, seller
packages, storefronts, seller start).

## Goal

Both income streams take real money. An agency signs up on soldly.com.au, starts a free trial,
sets up its branded private-sale service with its own packages and prices, and connects its own
Stripe account. A private seller on any storefront picks a package and add-ons, pays by card,
Apple Pay, Google Pay or Afterpay, gets a proper GST tax invoice, and their listing goes to an
approval queue: Soldly's team for Soldly's own storefront, the agency for theirs.

## What the requirement needs

From the scope (sections 4 Private seller, 5 Agency, 11 Payments and billing, 14 Super admin,
16 Security) and the owner's decisions (two income streams; agencies run their own private-sale
service, paid straight to them):

1. Agency sign-up, onboarding and plans with a free trial, monthly or yearly billing.
2. Agency-run private sale: the agency's own packages, add-ons and prices; seller sign-up links;
   payments straight into the agency's Stripe account.
3. Seller checkout on every storefront, with add-ons and promo codes.
4. GST tax invoices and receipts for every payment, refunds with credit notes.
5. Approval queue before a listing is published, for Soldly's team and for each agency.
6. Super admin view of subscriptions, payments and payouts.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Agency starts a free trial, uploads a logo, sets prices and options, connects PayPal and/or Stripe. Sellers sign up through the agency's link, choose add-ons and pay; the listing waits as "pending approval" and the agency gets an email, can edit it, choose portals and the contact agent, then approve. Promo codes on Premium only. | Trial length not stated; nothing published about GST tax invoices, receipts or refunds for sellers; approval is a manual review with no checks to help; promo codes cost extra. |
| **Buymyplace / PropertyNow** | Fixed seller packages paid upfront; PropertyNow offers card, PayPal, ZipMoney and bank transfer, with a 2% fee on card, PayPal and Zip. | Consumer-only, no agency model; surcharges on card payments; listings reviewed by staff with no visible status for the seller. |
| **Agency CRMs (Rex, VaultRE, AgentBox)** | Agency subscriptions; vendor-paid advertising (VPA) through partners. | No self-serve private-sale packages for owners. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 2.1 Billing foundations

- **P** Stripe as the payment provider (cards, Apple Pay, Google Pay) through Stripe Checkout,
  so card details never touch Soldly (PCI scope stays minimal).
- **A** Afterpay for seller packages (available through Stripe in Australia), so a $1,295
  package can be paid in four instalments. No card surcharge.
- **P** Webhooks with signature checks, stored and processed once (idempotent), retried on
  failure, through the Sprint 0 outbox pattern.
- **A** Proper GST tax invoices for every payment: "Tax invoice", the seller's legal name and
  ABN, date, description, GST amount, and the buyer's name for sales of $1,000 or more (ATO
  rules). PDF and email, numbered per issuer. Agencies' invoices carry the agency's name and
  ABN; Soldly's carry Soldly's.
- **A** Refunds with credit notes and a reason; the default rule is a full refund until the
  listing is approved, then none, which each storefront can change. Consumer guarantees under
  the Australian Consumer Law are never excluded.

### 2.2 Agency sign-up, onboarding and subscriptions

- **P** Sign-up from the agency site: plan choice, free trial, no setup fee, no lock-in.
- **A** Trial without a card (14 days, editable per plan). Card needed to continue; reminder
  emails 7, 3 and 1 day before the trial ends; nothing published during the trial is lost.
- **A** ABN check against the Australian Business Register (ABN Lookup web service) to fill in
  the legal name and confirm GST registration; licence number and state recorded and verified
  by the Soldly team, and portal publishing switches on once verified.
- **P** Onboarding: logo, brand colour, storefront address (the Sprint 1 storefront engine),
  invite team (roles from Sprint 0), connect Stripe. The setup checklist from Sprint 0 shows
  progress.
- **P** Monthly or yearly billing (yearly at 10 months), change plan with proration, cancel at
  the end of the period, plan limits (offices, team members) enforced with a clear message.
- **A** Failed payments: automatic retries, friendly emails, 14 days of grace before the
  storefront is paused (listings already live stay live, new ones wait).

### 2.3 Agency-run private sale

- **P** The agency's own packages and add-ons (name, price, inclusions), shown on its
  storefront instead of Soldly's.
- **A** Package templates to start from (copy of Soldly's set, editable), so an agency is
  selling within minutes.
- **P** Seller sign-up links (plain link and QR code) that bring a seller straight to the
  agency's storefront start page.
- **P** Payments straight into the agency's own Stripe account (Stripe Connect standard
  accounts: the agency is the merchant, handles its own refunds and sees its own payouts).
- **A** Promo codes for every plan ($ or % off, expiry and use limits), not only the top plan.
- Soldly takes **no fee per seller** at launch (owner can switch on a platform fee later).

### 2.4 Seller checkout

- **P** Choose a package and add-ons from the seller's dashboard or straight after sign-up;
  pay on Stripe Checkout; return to a clear "what happens next" page.
- **A** Price shown includes GST and there are no surcharges; the free plan never asks for a
  card.
- **A** Upgrade later (pay the difference) and add add-ons at any time.
- **P** Receipt and tax invoice by email and in the seller's dashboard.

### 2.5 Approval queue

- **P** After payment the listing is "waiting for approval"; the approver gets an email.
  Approver: Soldly's team (with the licensed partner agency) for the house storefront, the
  agency for its own storefront.
- **P** Approver can edit, choose portals (Sprint 5 sends them) and the contact agent, approve
  or send back with a reason.
- **A** Automatic pre-checks shown next to each listing: required details missing, too few
  photos, price guide far from the estimate, address already listed, state disclosure document
  missing, contact details in the description. AI wording checks are added with the AI Listing
  Studio in Sprint 3.
- **A** The seller sees the status and any reasons in plain words, with a target review time
  (one business day) and a reminder to the approver if it is missed.

### 2.6 Super admin

- **P** Subscriptions, trials, failed payments, payments and refunds, with filters.
- **A** Monthly recurring revenue, trial conversion and churn on the platform overview.

## Data and design

New tables: `agency_subscriptions` (Stripe ids, plan, status, trial and period dates),
`stripe_events` (received webhooks, processed once), `orders` and `order_items` (package,
add-ons, promo, GST), `payments`, `refunds`, `invoices` and `credit_notes` (numbered per issuer,
PDF path), `promo_codes`, `storefront_payment_accounts` (Stripe Connect account id, status),
`listing_reviews` (status, checks, reasons, reviewer). `seller_packages` gains add-on flag and
inclusions per storefront (table already supports agency packages).

Code: `app/Domain/Billing` (Stripe gateway behind an interface so tests run without Stripe,
checkout, webhooks, invoices, GST maths in cents), `app/Domain/Agency/Onboarding`,
`app/Domain/Listing/Review`.

## Decisions needed from the owner

1. **Stripe account.** Soldly's Stripe account in the operating company's name, with Stripe
   Connect switched on. **Recommendation:** yes; Wes or the operating company opens it.
2. **Connected account type.** (a) **Standard** accounts: the agency has its own Stripe
   account, is the merchant of record, handles its own refunds and disputes. (b) Express:
   Soldly manages more and carries more responsibility. **Recommendation:** (a) Standard,
   matching how Mantis agencies connect their own Stripe.
3. **Fee per seller on agency storefronts.** **Recommendation:** none at launch (a selling
   point against Mantis's flat plans); the setting exists for later.
4. **Trial without a card.** **Recommendation:** yes, 14 days.
5. **Soldly's ABN and GST registration** for tax invoices on Soldly's own packages and agency
   plans. Needed before taking real payments.
6. **Default refund rule:** full refund until approved, none after, editable per storefront.
7. **Licence check:** manual by the Soldly team at first; portal publishing waits for it.
8. **PayPal:** not at launch (Stripe covers cards, wallets and Afterpay); add later if agencies
   ask.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 2.1 | `sprint-2.1-billing` | Stripe gateway, webhooks, orders, payments, GST tax invoices and credit notes, refunds |
| 2.2 | `sprint-2.2-agency-onboarding` | Agency sign-up, ABN check, onboarding wizard, trials, subscriptions, plan limits, dunning |
| 2.3 | `sprint-2.3-agency-private-sale` | Agency packages and add-ons, templates, Stripe Connect, sign-up links and QR, promo codes |
| 2.4 | `sprint-2.4-seller-checkout` | Package and add-on checkout on every storefront, Afterpay, upgrades, receipts in the dashboard |
| 2.5 | `sprint-2.5-approvals` | Approval queue for Soldly and agencies, pre-checks, statuses, reminders |
| 2.6 | `sprint-2.6-admin-billing` | Super admin billing views and revenue figures; verification against this spec |

## Out of scope (later sprints)

The full listing form and AI checks (Sprint 3), portal publishing after approval (Sprint 5),
marketplace tasks paid to agents (Sprint 10), vendor-paid advertising partners.

## Acceptance checklist

- [x] Agency can sign up, start a trial without a card, and become a paying subscriber
  (`AgencyJoinTest`, `AgencySubscriptionTest`)
- [x] ABN checked; licence recorded; portal publishing waits for verification
  (`AgencyJoinTest`, `TeamAndLicenceTest`)
- [x] Plan changes, cancellation, limits and failed-payment handling work (`AgencySubscriptionTest`,
  `TeamAndLicenceTest`)
- [x] Agency packages, add-ons, promo codes and sign-up links work on its storefront
  (`AgencyPrivateSaleTest`)
- [x] Agency payments land in the agency's own Stripe account (`AgencyPrivateSaleTest`,
  `SellerCheckoutTest`)
- [x] Seller checkout works on Soldly's and agencies' storefronts, including Afterpay
  (`SellerCheckoutTest`; Afterpay is built but switched off, see below)
- [x] Every payment produces a correct GST tax invoice; refunds produce credit notes
  (`PaymentsTest`, `AgencySubscriptionTest`, `AdminBillingTest`)
- [x] Webhooks are verified, processed once and retried (`PaymentsTest`)
- [x] Paid listings enter the right approval queue with pre-checks; sellers see status and
  reasons (`ApprovalQueueTest`)
- [x] Super admin billing views and revenue figures are correct (`AdminBillingTest`)
- [x] Tests for every item (Stripe faked); CI green; each sub-sprint merged before the next starts

## Completion record

Delivered in PRs #30 (2.1), #31 (2.2), #32 (2.3), #33 (2.4), #34 (2.5) and the 2.6 PR. The suite
has 309 PHP tests and 60 frontend tests, green on SQLite and PostgreSQL.

What was built, beyond the list above:

- Webhooks from Soldly's own account and from agencies' connected accounts share one endpoint;
  events are stored once, processed by a queued job and retried with the error kept.
- Subscription invoices are issued by Soldly to the agency (the agency is the buyer); seller
  invoices are issued by whoever took the money: Soldly on its storefront, the agency on its own.
  Sellers of agencies not registered for GST get an "Invoice" without GST.
- Adding a card during a trial keeps the remaining trial days (the first charge falls on the
  day the trial ends). With under two days left, Stripe bills straight away.
- Admin price changes create new Stripe prices; existing subscribers keep theirs until they
  change plan.
- A changed licence number is checked again before listings go back to the portals.
- Promo codes are counted only when paid, never take a price below zero, and can be limited to
  packages, dates and a number of uses.
- The QR code for seller sign-up links is generated in-house (no new dependency); its output
  was checked by decoding it with OpenCV.
- A newly paid listing enters the approval queue straight away; upgrades do not resubmit it.
  The seller can submit again after changes.

Decisions taken while building (flag any you want changed):

1. **Afterpay is off by default** (`SOLDLY_AFTERPAY_ENABLED`). Afterpay's merchant terms treat
   services, such as seller packages, as a restricted category that needs approval for each
   Stripe account. Once Stripe approves Soldly's account (and each agency's), it is one setting.
2. Pre-checks never block a submission; they guide the approver, who can edit the listing
   while approving. The seller's own listing editor arrives with the Listing Studio (Sprint 3).
3. Approvers on an agency storefront are its principals and admins; the contact agent chosen
   on approval becomes the listing's lead agent.
4. Soldly refunds only payments it took. Agencies refund their sellers in their own Stripe
   account, and those refunds sync back with adjustment notes. Refunds outside the policy need
   an explicit tick.
5. Promo codes for agencies sit on the Packages page (the agency menu is at its limit).

Waiting on the owner or Wes before taking real payments:

1. Soldly's Stripe account in the operating company's name, with Connect (standard accounts)
   switched on, the customer portal set up, and two webhook endpoints (`/webhooks/stripe` for
   the account and for Connect) whose signing secrets go in `STRIPE_WEBHOOK_SECRETS`.
2. Run `php artisan soldly:plans:sync-stripe` once the keys are set.
3. Soldly's ABN and GST registration (`SOLDLY_ABN`, `SOLDLY_GST_REGISTERED`, `SOLDLY_LEGAL_ENTITY`).
4. A free ABN Lookup GUID from the ABR (`ABR_GUID`); without it ABNs are checked by hand.
5. Afterpay approval from Stripe, if Afterpay is wanted.
6. The licensed partner agency, who approves listings on Soldly's own storefront with the team.
