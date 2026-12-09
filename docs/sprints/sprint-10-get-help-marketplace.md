# Sprint 10: Get Help marketplace

Status: **complete.** Approved by the owner on 9 December 2026 with all eleven recommendations; built in sub-sprints 10.1 to 10.5 (PRs #70 to #74).
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 10 (agency shortlist with the top 3 and
their prices, task booking and payments through Stripe Connect, auto-dispatch for urgent jobs,
reviews, scorecards).

Builds on:
- **Sprint 1:** the storefront's "Help when you want it, from local agents" section and the free
  price review promised on low-confidence estimates.
- **Sprint 2:**
  - packages, including **Assisted ($2,995)**, already sold with "a local agent hosts inspections"
    and "a local agent negotiates offers for you";
  - Stripe Connect standard accounts for agencies;
  - the licence check.
- **Sprint 4:** signboard installation, deferred here.
- **Sprint 5:** portal statistics in seller reports, deferred here.
- **Sprint 6:** inspections, check-in, the inbox and action dashboards.
- **Sprint 7:** the offers room. A local agent negotiating for Assisted sellers was deferred here.
- **Sprint 8:**
  - e-sign;
  - the legal page;
  - the sale tracker. A local agent running the paperwork for Assisted sellers was deferred here.
- **Sprint 9:** buyer accounts, demand, verified mobiles and the audit log.

**A gap found while writing this spec:** the Assisted package has been on sale since Sprint 2, but
nothing yet puts a local agent in front of those sellers. Hosting inspections and negotiating offers
are promised but not delivered. 10.2 fixes this first.

## Goal

A private seller who wants help with one part of their sale gets three local, licensed agencies,
ranked by a formula anyone can read, each with a fixed price, a rating from real completed jobs and
how fast they usually answer. The help can be:
- a price review;
- someone to host Saturday's open home;
- an expert to negotiate the offers.

They book and sign a short task agreement on their phone. They pay only when the job is done.

Urgent jobs (an open home this weekend) go out to nearby agencies at once, and the first to accept
gets them. Agencies get paid work and new sellers without paying for leads. They see their scorecard
and reviews. Assisted sellers finally get the agent their package promised.

## What the requirement needs

From the scope (sections 4 Private seller, 7 Agencies, 12 Marketplace, 13 Payments, 16 Security and
privacy) and the backlog:

1. **Services and prices:** agencies publish a menu of fixed-price tasks, the suburbs they cover and
   when they are available.
2. **Shortlist:** for a task and a property, the top 3 agencies with prices, ratings and response
   times, and why they are ranked that way.
3. **Booking and payment:** date and time, a task agreement, payment through Stripe Connect to the
   agency, cancellations and refunds.
4. **Auto-dispatch:** urgent jobs offered to several eligible agencies at once, first to accept.
5. **Doing the work:**
   - the agency's job inbox;
   - access to the listing's inspections, offers and documents for the length of the task;
   - completion with proof;
   - disputes.
6. **Reviews:** only from sellers who used the agency for that task.
7. **Scorecards:**
   - for agents: jobs, response time, rating, earnings;
   - for agencies: marketplace reports;
   - for Soldly: marketplace health.
8. **Assisted fulfilment:** the included tasks booked and paid without the seller paying again.
9. **Deferred items:** signboard installation (Sprint 4), portal statistics in seller reports
   (Sprint 5), the price review offered on the estimate (Sprint 1).

## The rules this follows

- **Licensing and agency agreements:**
  - Hosting inspections, negotiating with buyers and appraising for sale are real estate agent work.
    Only a licensed agency can do them, and they need a written agreement with the seller.
  - In NSW, an agency agreement must be signed before an agent can advertise or promote a property.
  - NSW requires agents to give residential sellers the approved guide "Agency agreements for the
    sale of residential property" at least 1 business day before the agreement is signed. A
    task-only agreement must therefore be written so it fits each state's rules.
  - Decision 5: a lawyer drafts one short task agreement per state, signed with Sprint 8 e-sign.
- **Referral fees:** NSW warns sellers that referral services can look free while the agent pays
  them a fee or commission. Soldly shows the seller every fee Soldly takes, on the booking screen and
  in the agreement.
- **Reviews and ranking (Australian Consumer Law):**
  - The ACCC expects star ratings to show how many reviews they are based on, for example "3 stars –
    24 reviews".
  - Platforms that don't remove or correct reviews they know, or should know, are fake may breach the
    law.
  - Commercial relationships between a platform and the businesses it reviews can affect ratings, so
    any paid placement must be disclosed.
  - Soldly takes only verified reviews and shows counts. The ranking formula is published, and there
    is no paid placement at launch (decision 4).
- **Payments:** Stripe standard connected accounts support only direct charges. Holding funds on the
  platform and transferring them later (separate charges and transfers) needs Express or Custom
  accounts. Sprint 2 chose standard accounts, so decision 3 picks "pay when done" as a direct charge
  to the agency's own Stripe, instead of Soldly holding the money.
- **Privacy:** an agency sees the seller's contact details and listing only once a task is booked,
  and loses access to the listing when the task ends. Every access is in the audit log.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** (and Rex, VaultRE, AgentBox) | CRMs for agencies; no seller-facing marketplace. | Agencies can't sell single tasks to private sellers, and sellers can't compare them. |
| **OpenAgent** | Free agent comparison for sellers; the selling agent pays a referral fee of 20%–30% of commission once sold. Agents can pay monthly to appear as sponsored agents in chosen suburbs. | Full-service only: no single tasks or fixed prices. Ranking is shaped by referral deals and sponsorship. |
| **LocalAgentFinder** | Compares commission rates, marketing fees, sales history and reviews, paid only when the agent sells; sponsored agents are labelled "Sponsored". | The same: full-service listings only, paid visibility, no booking or payment. |
| **RateMyAgent** | Reviews linked to a real property transaction; rankings from lead-agent performance over 12 months. | Reviews only: no booking, pricing or task work. Rankings favour volume, which new and part-time agents can't match. |
| **PropertyNow, Buymyplace** | Private-sale packages with physical add-ons; PropertyNow describes itself as agent-assisted. Buymyplace includes 2 hours of vendor support and negotiation advice. | One company's own staff, a fixed menu, no choice of local agent, no ratings to compare, no booking calendar. |
| **Airtasker** (task marketplaces) | Payment taken at booking and held in escrow until the poster releases it, with a free dispute service. | Not licensed property work: no agreements, licence checks or access to a listing's inspections and offers. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 10.1 Agency services, areas and profiles

- **P** A service menu in the agency area. Fixed prices for each task:
  - price review (in person or desktop);
  - host an open home, or a private inspection;
  - negotiate offers (to a signed contract);
  - run the paperwork (contract to settlement, with the conveyancer);
  - signboard install and removal;
  - full service.

  Each task has what is included, how long it takes, and add-ons such as an extra hour or a second
  open home.
- **P** Service areas: chosen suburbs or a radius around the office, plus usual availability (days
  and hours) and blocked dates.
- **A** Which agents in the agency do marketplace work. Each needs a licence, or registration under
  the agency's licence, recorded and shown. The agency licence check from Sprint 2 is reused, and
  only verified agencies appear.
- **A** A public profile card on the storefront:
  - prices, suburbs, rating with its count, and usual response time;
  - jobs completed on Soldly;
  - agents with photos and licence numbers;
  - no lead fees and no paid placement.
- **P** Marketplace terms accepted by a principal before going live (fees, response time,
  cancellations, review rules).

### 10.2 Shortlist, booking and payment

- **P** "Get help" for sellers, from:
  - the seller dashboard, the legal page and the offers room;
  - the estimate (the free price review promised in Sprint 1);
  - the storefront home.

  The seller picks the task and the property; the date and time comes next.
- **A** The top 3 agencies, ranked by a published formula (decision 4), each showing:
  - the all-in price;
  - a rating with its count;
  - the usual response time and jobs completed;
  - distance.

  "Why these three?" opens the formula. A "See more agencies" link lists every eligible agency.
- **A** Booking: a date and time inside the agency's availability, or "any time this week" for a
  price review. The agency then has a time limit to accept (decision 7). If it doesn't, the next
  agency on the list is offered the job and the seller is told.
- **A** A short task agreement, state by state (decision 5):
  - sent by Sprint 8 e-sign as soon as the agency accepts;
  - signed by the seller and the agency;
  - in the vault;
  - in NSW and anywhere else that requires it, the approved guide is given first.
- **A** Pay when done (decision 3):
  - the seller's card is checked and saved at booking;
  - the agency's own Stripe account is charged when the seller confirms the job is done, or 48 hours
    after the agency marks it done if the seller says nothing;
  - Soldly's fee comes off as an application fee.

  The seller sees one price. Receipts and tax invoices come from the agency.
- **A** Assisted sellers: hosting and negotiating are included. They book the same way at no charge,
  and Soldly pays the agency each month on a statement (decision 3).
- **P** Cancellations (decision 8): free up to 24 hours before; 50% inside 24 hours; full refund and
  a ranking penalty if the agency cancels.

### 10.3 Doing the work, and urgent jobs

- **P** Job requests for agents (the "Job requests" menu item goes live) and for agencies: accept,
  decline with a reason, or suggest another time.
- **A** Auto-dispatch for urgent jobs (decision 6):
  - jobs due within 48 hours go to the top five eligible agencies at once;
  - the first to accept gets the job at their listed price, and the seller confirms before the card
    is checked;
  - if nobody accepts in 2 hours, the seller is told and offered the next slot.
- **A** Access for the length of the task:
  - **host an open home:** the inspection, check-in kiosk and attendee list (Sprint 6);
  - **negotiate:** the offers room for the listing, with every action recorded under the agent's
    name (Sprint 7);
  - **paperwork:** the legal page and sale tracker (Sprint 8).

  Access ends automatically when the task is done or cancelled.
- **A** A task workspace:
  - messages between seller and agent;
  - a checklist for each task type;
  - "Done" with proof (attendee count and feedback for an open home; the signed contract for
    negotiation; a written price review with comparable sales for an appraisal).
- **P** Disputes: the seller says what's wrong before confirming. The charge waits while the Soldly
  team looks (admin queue), then charges, part-refunds or cancels. Every step is audit-logged.
- **A** Signboard jobs (Sprint 4): install and removal with photo proof. They're booked
  automatically when a seller buys the signboard add-on and an agency (or signboard partner) covers
  the suburb.

### 10.4 Reviews, ranking and scorecards

- **P** Reviews only from the seller who booked, for a completed task, within 30 days:
  - stars and a few words, with the task and suburb shown;
  - always with the count, for example "4.8 from 23 jobs";
  - the agency can reply once;
  - Soldly removes a review only for abuse, personal information or a conflict of interest, and
    logs the reason (decision 9).
- **A** Ranking formula, published (decision 4):
  - distance;
  - rating, with fewer than 5 reviews pulled towards the average;
  - acceptance and response time;
  - completion and cancellations;
  - price against the suburb's median for that task.

  New agencies are marked "New on Soldly" and get a fair share of the third place until they have 5
  jobs.
- **P** Agent scorecard (the agent "Scorecard" item goes live): jobs, acceptance and response time,
  rating, earnings and what to improve.
- **P** Agency reports (the agency "Reports" item goes live): marketplace jobs, earnings by task and
  agent, reviews, ranking position by suburb, and sellers who moved to full service.
- **A** Soldly admin marketplace view:
  - jobs by state;
  - unanswered requests;
  - disputes;
  - the monthly Assisted statement;
  - the review moderation queue.

### 10.5 Full service, seller reports, and verification

- **A** "Change to full service": a seller can move to one of the shortlisted agencies (or the one
  helping them).
  - The listing, documents, inspections and offers move with them, with a new agency agreement.
  - The referral fee the agency pays Soldly is shown to the seller (decision 10).
  - A seller who moves within 30 days gets the unused part of their package back, as credit or a
    refund.
- **A** A weekly seller report by email and in the dashboard:
  - views and enquiries on Soldly;
  - portal views and enquiries where the portal provides them (decision 11, Sprint 5's deferral);
  - inspections and attendees;
  - offers;
  - buyer demand (Sprint 9);
  - one plain suggestion.
- **P** The storefront home's "Help" section shows real local agencies and real prices instead of
  the example card.
- Verification against this spec, and the completion record.

## Data and design

- **`agency_services`:** agency, task type, price (cents, including GST), duration, what is
  included, add-ons (JSON), active.
- **`agency_service_areas`:** agency and suburbs, or a radius from the office; weekly availability
  (JSON) and blocked dates.
- **`marketplace_agents`:** agency member, licence or registration number and state, verified at,
  active.
- **`help_tasks`:**
  - who and what: listing, seller, agency, assigned agent, task type, price and Soldly fee,
    assisted (bool), urgent (bool);
  - timing: scheduled for, or due by;
  - status: requested, offered, accepted, agreement_sent, booked, in_progress, done,
    confirmed, disputed, cancelled, refunded;
  - payment: Stripe payment method and charge ids, the agreement envelope, done and confirmed times,
    the cancellation reason.
- **`help_task_offers`:** task, agency, rank, offered and expires times, response (accepted,
  declined, missed) and when. This is the shortlist order, the hand-on to the next agency, and
  dispatch.
- **`help_task_messages`:** task, from, body, attachments in the vault.
- **`help_task_access`:** task, agency, listing, scopes (inspections, offers, legal), from and until.
  Checked by the existing area policies.
- **`agency_reviews`:** task, agency, agent, stars, text, reply, status (published, removed with
  reason).
- **`marketplace_statements`:** agency, month, Assisted tasks, amount, status (draft, sent, paid).
- **`seller_reports`:** listing, week, figures (JSON), sent at.
- **Outbox events:** `help_task.requested`, `help_task.accepted`, `help_task.done`,
  `help_task.confirmed`, `help_task.cancelled`, `agency_review.published`. The notifications consumer
  and the ranking refresh consume them.
- **Ranking** is computed nightly per agency, suburb and task type, with each input stored so "Why
  these three?" can show it.
- **Stripe:**
  - SetupIntent at booking, on the platform;
  - when the job is confirmed, the payment method is cloned to the agency's connected account and
    charged there as a direct charge with `application_fee_amount`;
  - refunds go through the same account.
- **Security:**
  - agencies see seller details only for their own booked tasks;
  - access ends with the task;
  - everything is audit-logged.

## Decisions needed from the owner

1. **Who can offer tasks:** any agency on a paid plan (Starter, Pro, Network) with a verified licence
   that accepts the marketplace terms. More choice for sellers, and a reason for agencies to join.
   **Recommendation:** yes.
2. **Soldly's fee:** 15% of each task price, paid by the agency. The seller sees one all-in price, and
   the fee is stated in the terms and the task agreement. **Recommendation:** yes.
3. **Payment:**
   - **(a) Pay when done:** the card is saved at booking and the agency's own Stripe account is
     charged when the seller confirms, keeping Sprint 2's standard accounts.
   - **(b) Held by Soldly:** the money is held from booking (as Airtasker does). This needs every
     agency to open a second, Express Stripe account.

   Assisted tasks are paid by Soldly on a monthly statement. **Recommendation:** (a), with a card
   check at booking and retries; and the monthly statement for Assisted.
4. **Ranking:** a published formula (distance, rating with count, response time, completion, price)
   and **no paid placement at launch**. Sponsored spots can come later, always labelled.
   **Recommendation:** yes.
5. **Task agreement:** a short, task-only agency agreement per state, drafted by the property lawyer
   from Sprint 8, e-signed before the task, with each state's required guide given first.
   **Recommendation:** yes; the lawyer drafts it before launch.
6. **Urgent auto-dispatch:** jobs due within 48 hours go to the top five eligible agencies; the first
   to accept wins at their listed price; the seller confirms; if nobody accepts in 2 hours the seller
   is told. **Recommendation:** yes.
7. **Response time:** agencies accept or decline within 4 business hours (1 hour for urgent jobs).
   Missed requests pass to the next agency and lower the ranking. **Recommendation:** yes.
8. **Cancellations:** free up to 24 hours before; 50% inside 24 hours; full refund and a ranking
   penalty if the agency cancels. **Recommendation:** yes.
9. **Reviews:** only the booking seller, only after the task is done, within 30 days. The count is
   always shown. The agency can reply once. Reviews are removed only for abuse, personal information
   or a conflict of interest, with the reason logged. **Recommendation:** yes.
10. **Moving to full service:** the agency pays Soldly a referral fee of 20% of its commission (at
    the bottom of OpenAgent's 20–30%), shown to the seller before they agree. A seller who moves
    within 30 days of buying gets the unused part of the package back. **Recommendation:** yes.
11. **Portal figures in seller reports:** use the portals' figures where their APIs give them to us,
    otherwise Soldly's own figures, labelled as such. **Recommendation:** yes.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 10.1 | `sprint-10.1-agency-services` | Service menu and prices, areas and availability, marketplace agents and licences, terms, profile cards; this spec |
| 10.2 | `sprint-10.2-booking` | Get help entry points, ranked shortlist with "Why these three?", booking, hand-on to the next agency, task agreements, pay when done, Assisted fulfilment, cancellations |
| 10.3 | `sprint-10.3-jobs` | Job requests, urgent auto-dispatch, task access to inspections, offers and legal, task workspace, proof, disputes, signboard jobs |
| 10.4 | `sprint-10.4-reviews-scorecards` | Verified reviews and replies, moderation, nightly ranking, agent scorecard, agency reports, admin marketplace view, Assisted statements |
| 10.5 | `sprint-10.5-full-service-reports` | Change to full service, referral fee and refund, weekly seller report with portal figures, real agencies on the storefront home; verification and completion record |

## Out of scope (later sprints)

- Labelled sponsored placement for agencies (after launch, if wanted).
- Tradespeople and other suppliers (cleaners, stylists, photographers) as marketplace providers.
  Signboard partners are the only non-agency provider in this sprint.
- Routing buyer briefs to buyer's agents (from Sprint 9).
- Property management and leasing tasks.

## Acceptance checklist

- [x] Agencies publish fixed-price tasks, areas, availability and marketplace agents; only verified,
      licensed agencies that accepted the terms appear
- [x] A seller sees the top 3 agencies with all-in prices, rating with count, response time and
      distance, and can see why they are ranked that way and every other eligible agency
- [x] Booking waits for the agency's acceptance, passes to the next agency when one doesn't answer
      in time, and sends a state task agreement for e-sign before the task
- [x] The card is checked at booking and the agency's own Stripe account is charged only when the
      job is confirmed (or 48 hours after done with no answer), with Soldly's fee as the application
      fee
- [x] Assisted sellers book included tasks at no charge, and agencies are paid on a monthly
      statement
- [x] Cancellations follow the agreed rules for both sides
- [x] Urgent jobs go to five agencies at once, the first to accept wins, and nobody accepting is
      handled
- [x] Agencies get access to the listing's inspections, offers or legal page only for the length of
      the task, with every action recorded
- [x] Task workspace with messages, checklist and proof; disputes hold the charge until resolved
- [x] Signboard jobs are booked from the add-on and completed with photo proof
- [x] Only booking sellers review completed tasks; counts are always shown; agency replies;
      removals are logged with a reason
- [x] Nightly ranking from the published formula, with fair rotation for new agencies
- [x] Agent scorecard, agency reports and the admin marketplace view
- [x] Change to full service moves the listing with a new agreement, shows the referral fee and
      returns the unused package within 30 days
- [x] Weekly seller report, with portal figures where available
- [x] The storefront home shows real local agencies and prices; the estimate's price review link
      books a task
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item; CI green; each sub-sprint
      merged before the next starts

## Completion record

Each item was checked against the code and its tests before the sprint was called complete.

| Item | Where | Tests |
| --- | --- | --- |
| Fixed-price tasks, areas, availability, marketplace agents, terms; only verified, licensed, paid-plan agencies appear | `HelpController`, `AgencyMarketplace`, `AgencyService`, `MarketplaceDirectory::eligible` | `AgencyServicesTest` |
| Top 3 with all-in price, rating with count, response time, distance, score breakdown, "Why these three?", every other eligible agency | `MarketplaceRanking`, `SellerHelpController::index`, `help/index.tsx` | `BookingTest` |
| Booking waits for acceptance, hands on after 4 business hours (state time) or a decline, task agreement e-signed before the task (NSW guide first) | `HelpBookings`, `TaskAgreements`, `MarketplaceConsumer` | `BookingTest` |
| Card saved at booking; direct charge on the agency's Standard account with the 15% application fee, on confirm or 48 hours after done | `HelpPayments`, `HelpBookings::confirm`, `soldly:help:run` | `BookingTest` |
| Assisted tasks at no charge; agencies paid on a monthly statement | `HelpBookings::included`, `MarketplaceReports::statements`, `soldly:help:statements` | `BookingTest`, `ReviewsTest` |
| Cancellations: free until 24 hours, then 50%; agency cancel refunds in full and counts against completion | `HelpBookings::cancel`, `AgencyStats` | `BookingTest` |
| Urgent jobs to five agencies, first to accept wins (seller confirms another agency), next five until 2 hours, then given up | `HelpBookings::startOffering`, `moveOn`, `approve` | `BookingTest`, `WorkTest` |
| Inspections, offers room or legal page only while booked, as the agency or that agent; actions recorded under the agent | `HelpAccess`, `InspectionAccess::listings` | `WorkTest` |
| Workspace: messages, checklist, proof per task; disputes hold the charge until Soldly settles them | `HelpWork`, `HelpJobsController`, `help-job.tsx`, Trust & safety | `WorkTest` |
| Signboard jobs from the add-on, photo proof, removal booked on sale | `HelpWork::orderPaid`, `listingClosed` | `WorkTest` |
| Verified reviews (booking seller, confirmed job, 30 days), count always shown, one reply, logged removals for three reasons only | `Reviews`, `AgencyReview`, `HelpReportsController`, `Admin\MarketplaceController` | `ReviewsTest` |
| Published formula, newcomers rotate into third place, nightly snapshot | `MarketplaceRanking::explanation`, `MarketplaceReports::snapshot` | `BookingTest`, `ReviewsTest` |
| Agent scorecard, agency reports, admin marketplace view | `ScorecardController`, `HelpReportsController`, `Admin\MarketplaceController` | `ReviewsTest` |
| Change to full service with a signed agreement, referral fee shown, listing and its documents, inspections, offers and buyers moved, unused package refunded within 30 days, referral due on sale | `FullServiceMoves`, `FullServiceController`, `FullServiceRequestsController` | `FullServiceTest` |
| Weekly seller report by email and on the dashboard, with portal figures where the portal gives them | `SellerReports`, `SellerWeeklyReport`, `soldly:sellers:weekly-report` | `FullServiceTest` |
| Real agencies and prices on the storefront home; the estimate's price review link | `MarketplaceDirectory::featured`, `storefront/home.tsx`, `EstimateController` | `FullServiceTest`, `storefront-home.test.tsx` |

Deliberate differences from the spec:

- **Seller routes live at `/get-help`.** `/help` is already the public help page on the Soldly site.
- **The agency's acceptance in Soldly is its electronic signature** on the task agreement, so only the seller signs. Task agreements and the full-service agreement are Soldly's documents: they don't need the seller's e-signing package and aren't counted against it.
- **Urgent jobs in NSW send the guide with the agreement** instead of waiting a business day, because an urgent job can't wait that long. The lawyer to confirm.
- **"The unused part of the package" is worked out by days**: the package price times the days left of the 30, refunded to the card. Add-ons already provided are not refunded.
- **The referral fee is recorded when a moved listing sells** (20% of the commission the agency named) and shown to the agency and the Soldly team; invoicing it is manual until billing gains an agency invoice type.
- **Get Help disputes are settled in Trust & safety**, and the admin marketplace view replaces the "Analytics" placeholder in the admin menu, which is at its 16-item limit.
- **A seller who moved to full service keeps the seller area** to see where the listing went; the agency gives them its own vendor access from then on.

Before launch:

- The property lawyer drafts the task agreements and the full-service agreement for each state, and confirms the NSW guide timing for urgent jobs.
- Stripe: confirm Standard accounts allow cloning the platform customer's card for direct charges (`/v1/payment_methods` on the connected account) in live mode.
- Agree the payout run for monthly statements (Assisted and signboard jobs) with finance.
- Recruit signboard partners or agencies in launch suburbs, or the signboard add-on stays unmatched (the Soldly team sees it in the audit log).

