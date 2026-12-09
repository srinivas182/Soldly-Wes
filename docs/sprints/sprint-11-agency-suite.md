# Sprint 11: Agency suite

Status: **complete.** Approved by the owner on 9 December 2026 with all nine recommendations; built in sub-sprints 11.1 to 11.5 (PRs #75 to #79).
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 11 (team and lead routing, pipeline,
proposals and online listing authority, automatic vendor reports).

Builds on:
- **Sprint 1:** agency storefronts with the free price estimate and "track my property", the agency's
  own seller leads.
- **Sprint 2:** agencies, offices, team invitations and roles (principal, admin, agent), plans
  (Starter, Pro, Network). Pro already promises "weekly vendor reports".
- **Sprints 3–4:** the AI Listing Studio and agency listings.
- **Sprint 5:** portal publishing and the portal statistics (`listing_portal_stats`).
- **Sprint 6:** the shared inbox (conversations with `assigned_to`), enquiries, inspections and
  feedback, the agency action dashboard.
- **Sprint 7:** the offers room and the vendor's offer link.
- **Sprint 8:** e-sign (`Envelopes`), the document vault, sale parties (vendors).
- **Sprint 9:** buyer matching and demand counts.
- **Sprint 10:** Get Help, full-service requests from private sellers, and the weekly seller report
  (`SellerReports`) that 11.5 extends to agency listings.

## Goal

An agency runs its whole sales side in Soldly:
- every enquiry and seller lead reaches the right agent within minutes;
- agents work one pipeline from first contact to settlement;
- a branded proposal goes out from the driveway, and the agent sees when the owner opens it;
- the owner signs the state's listing authority on their phone, and the listing is created from it;
- vendors get a weekly report automatically, with every portal's figures in one place.

The aim is that an agency can drop its separate proposal, forms and reporting subscriptions.

## What the requirement needs

From the scope (sections 7 Agencies, 8 Listings, 10 Enquiries, 14 Reporting, 16 Security and
privacy) and the backlog:

1. **Team and lead routing:** offices, roles, who is working, and rules that assign every enquiry and
   seller lead to an agent, with a time limit for the first reply.
2. **Pipeline:** seller prospects from lead to appraisal, proposal, authority, listed, under offer,
   sold and settled, with next actions and a commission forecast.
3. **Proposals:** a branded digital proposal: agent, price range with comparable sales, marketing
   plan and costs, commission, reviews and buyer demand, with view tracking.
4. **Online listing authority:** the state's agency agreement filled in from the proposal, e-signed
   by every owner and the agent, with each state's rules applied.
5. **Automatic vendor reports:** weekly, branded, with Soldly and portal figures, enquiries,
   inspections and feedback, offers and buyer demand, plus a live vendor page.

## The rules this follows

- **NSW:**
  - Every agency agreement for selling residential property or rural land has a cooling-off period.
    It starts when the agreement is signed and ends at 5pm on the next business day or Saturday.
  - The agent must give the seller the approved guide "Agency agreements for the sale of residential
    property" at least one business day before the agreement is signed (already in Sprint 10's
    config).
  - The cooling-off period can be waived only if the seller was given the proposed agreement and the
    guide one business day before signing, and signs the approved waiver form.
- **Queensland:**
  - An agent can't act for a seller until the seller appoints them in writing on the Form 6
    (residential) or Form 6A (commercial). The current Form 6 took effect on 1 May 2024.
  - A sole or exclusive appointment to sell residential property can run for at most 90 days.
    Reappointment uses Part 10 of the form.
  - An agent who suggests a price must have done a comparative market analysis of at least three
    comparable properties.
- **Victoria:**
  - The sales authority must state the agent's estimated selling price. It must be reasonable and
    take into account the three most comparable sales. It can be a single price or a range of up to
    10%.
  - A seller has no cooling-off period after signing a sales authority.
  - Consumer Affairs Victoria can ask agents for evidence of how they chose the comparable
    properties, and penalties apply if those records can't be produced. So Soldly keeps the chosen
    comparables with the authority.
- **Other states and territories:** the lawyer confirms each form and its rules before launch.
  SA, WA, TAS, ACT and NT agreements use the same flow, with the state's own terms.
- **Electronic signing:** the Electronic Transactions Acts allow agency agreements to be signed
  online. Sprint 8's e-sign records who signed, when and how.
- **Privacy:**
  - The view tracking on proposals and vendor reports is disclosed on the page itself.
  - Private sellers' details reach an agency only when the seller chooses that agency (Get Help or
    full service). Soldly never passes on private sellers as leads.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | CRM with contacts assigned to agents or the whole agency, lead management and matching. Its sales app sends a branded digital proposal, shows when the owner opens it, and gets the agency agreement signed online. Vendor and tenant portals. | No published routing rules or reply-time targets. Vendor reporting is limited to its own data, not the portals'. Built around property management; the sales side is a separate app. |
| **Rex** | Pipeline from appraisal to settlement, lead routing by territory, property type, workload or source, automated vendor reports, and a self-serve vendor portal (Rex Hub). | Proposals and listing authorities come from separate products (Realhub Engage, Realtair, Forms Live) joined by integrations. Pricing is per user and on request. |
| **VaultRE, AgentBox** | Full agency CRMs. AgentBox (Reapit) has digital appraisals and proposals. VaultRE fills proposal and signing tools such as Realtair from its records. | The same split: proposals, forms and signing are often separate subscriptions. Vendor reports need the agent to assemble them. |
| **Realhub Engage, Realtair, ProposalPoint, RP Proposals** | Branded digital proposals. RP Proposals shows when the owner opens or shares the proposal and links to REI forms in most states. | Separate tools, each a separate subscription. Comparable sales and portal data come from yet another subscription (RP Data, Pricefinder). No buyer demand. |
| **REI Forms Live, Forms Live** | Lawyer-maintained state forms with built-in e-signing (DocuSign or their own), filled in from CRMs. | Another subscription, priced by the number of users. Re-keys data the agency already has. |
| **realestate.com.au Ignite** | Campaign reports agents send to vendors, updated daily, with an AI-written campaign summary. | Covers only realestate.com.au. Agents still stitch Domain, other portals, inspections and offers into the vendor's picture by hand. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 11.1 Team, offices and lead routing

- **P** Offices and team (Sprint 2) gain:
  - each agent's office, suburbs (territory) and property types;
  - "working now / away until" with a holiday cover agent.
- **P** Routing rules, set by the principal, checked in order:
  1. the listing's lead agent, for enquiries about a listing;
  2. a seller lead's suburb, against agents' territories;
  3. property type, price band and source (portal, storefront, estimate, Get Help, full service);
  4. otherwise, in turn among the office's agents who are working now (round robin), skipping anyone
     at their cap of open leads.
- **A** A reply-time target (decision 2):
  - the default is 15 minutes in business hours;
  - if the assigned agent hasn't replied in time, the lead goes to the next agent and the principal
    is told;
  - each move is shown on the lead and recorded.
- **A** Routing is explained: every lead shows which rule placed it and why ("Seaview is Sam's
  territory"), and the principal can test the rules with a sample lead before saving them.
- **P** Reports: leads by source and agent, time to first reply, and leads moved on.
- Leads covered: listing enquiries and conversations (Sprint 6), appraisal requests and "track my
  property" from the agency's storefront (Sprint 1), and full-service requests (Sprint 10).

### 11.2 Pipeline and appraisals

- **P** One pipeline for seller prospects. The stages are:
  - new lead;
  - appraisal booked;
  - appraised;
  - proposal sent;
  - authority signed;
  - listed;
  - under offer;
  - sold;
  - settled;
  - lost, with a reason.

  Listings move along the later stages by themselves, from their status (Sprints 4, 7 and 8).
- **P** A board and a list for each agent ("My pipeline" goes live), and an agency view for
  principals with filters by office, agent and source.
- **P** Each prospect has:
  - the owners;
  - the property;
  - the expected price and commission;
  - the next action with a date;
  - an activity history (calls, notes, emails, appraisal visit).
- **P** Appraisal booking: a time in the agent's calendar, a reminder to the owner, and an appraisal
  checklist.
- **A** The commission forecast is drawn from the pipeline, weighted by stage. Principals see the
  agency's forecast; agents see their own (decision 7).
- **A** Nudges on the agent's day (Sprint 6 dashboard):
  - prospects with no next action;
  - appraisals without a proposal after 2 days;
  - authorities ending within 14 days (QLD: 90-day sole or exclusive appointments).
- **P** "My listings" goes live for agents: their listings with status, days on market, enquiries
  and next inspection.

### 11.3 Digital proposals

- **P** A proposal builder with the agency's brand. Sections:
  - the agent and team;
  - the price range with comparable sales;
  - the method of sale;
  - the marketing plan with costs;
  - the commission and fees;
  - reviews (Get Help reviews from Sprint 10);
  - recent sales.

  Each agency has saved section templates.
- **P** Comparable sales come from:
  - Soldly's own sold data;
  - the agent's own entries (address, price, date, notes).

  The proposal keeps the chosen comparables. VIC and QLD need these records (decision 8 covers
  paid data).
- **A** Buyer demand in the proposal: "37 buyers on Soldly are looking for a home like this", from
  Sprint 9 matching. No proposal tool can show this.
- **A** One price for every portal: the marketing plan lists portal packages (realestate.com.au,
  Domain and others from Sprint 5) next to the agency's own items, and the vendor sees the total.
- **P** Sent by link (email or SMS). It is mobile-first, with no app or account for the owner.
- **P** View tracking (decision 6): the agent is told the moment the proposal is first opened. They
  see which sections were read and for how long. The proposal says that views are recorded.
- **P** The owner can ask a question or accept from the proposal. Accepting opens the listing
  authority (11.4) already filled in.
- **P** The proposal can be downloaded as a PDF.

### 11.4 Online listing authority

- **P** The state's agency agreement is filled in from the proposal:
  - the owners;
  - the property and title;
  - the type of authority (sole, exclusive, general or auction);
  - the start and end;
  - the price or price range;
  - the commission;
  - marketing costs;
  - any rebates and referral fees the law requires to be disclosed.
- **A** The state's rules run automatically:
  - **NSW:** the guide and the proposed agreement are sent first, and signing opens 1 business day
    later. The cooling-off period is tracked and nothing is published until it has ended. The waiver
    form is offered only when the guide went out a business day earlier.
  - **QLD:** the official Form 6 is filled in. Sole and exclusive appointments are capped at 90 days,
    with a reappointment reminder.
  - **VIC:** the estimated selling price is required. It must be a single price or a range of up to
    10%, with the three comparables recorded. A price change after signing prompts the written notice
    and the updated authority.
- **P** Every owner and the agent e-sign (Sprint 8 `Envelopes`, several signers in order). The
  signed PDF goes to the listing's vault.
- **A** The listing is created on signing: a draft agency listing with the vendors as sale parties,
  the price, the authority dates and the marketing plan, ready for the Listing Studio.
- **P** An agency can still upload its own form (REI Forms Live, Forms Live) as a PDF and send it for
  signing (decision 1).
- **P** Authority register: every authority with its type, dates, status and expiry reminders. It is
  exportable for audits.

### 11.5 Automatic vendor reports and verification

- **P** A weekly report for every agency listing, in the agency's brand. It is built on Sprint 10's
  `SellerReports` and includes:
  - views and enquiries on Soldly and the storefront;
  - each portal's views where the portal gives them (`listing_portal_stats`), and portal enquiries;
  - inspections, attendees and buyer feedback (Sprint 6);
  - offers (Sprint 7);
  - buyer demand (Sprint 9);
  - price changes and days on market;
  - the agent's note.
- **A** It is sent automatically on Monday morning (decision 5). Before then the agent can:
  - add a note;
  - hold one week's report;
  - change the frequency (weekly, fortnightly, off) for the listing.

  An AI draft of the note (Amazon Bedrock, Sydney) is offered from the figures. The agent edits it,
  and it is never sent without them.
- **A** The vendor gets a live page from a private link, with no account needed. It shows:
  - this week's figures and every past report;
  - inspections and feedback;
  - the offers summary;
  - documents shared with the vendor.

  It replaces chasing the agent for updates. It joins Sprint 7's vendor offers link into one page.
- **P** One-click "send now" for a mid-week update. The report can be downloaded as a PDF.
- Verification against this spec, and the completion record.

## Data and design

- **`agent_settings`:** agency, user, office, territory suburbs, property types, working status,
  away until, cover agent, open-lead cap.
- **`lead_routing_rules`:**
  - agency, priority;
  - what it matches: source, suburbs, property types, price band;
  - who it assigns to: a user or a round-robin pool;
  - active.
- **`lead_assignments`:**
  - the lead (conversation, enquiry, appraisal request or full-service move);
  - agent, rule, assigned at, first reply at;
  - moved at and moved to, with the reason.
- **`pipeline_deals`:**
  - agency, owner agent, office;
  - contacts (owners), property address and suburb, source;
  - stage, expected price, commission percent;
  - next action and its date;
  - lost reason;
  - the listing once listed.
- **`pipeline_activities`:** deal, user, kind (note, call, email, appraisal, stage change), body,
  when.
- **`appraisals`:** deal, agent, when, location, checklist (JSON), outcome.
- **`proposal_templates`:** agency, name, sections (JSON), brand.
- **`proposals`:**
  - the deal, agent and template;
  - a private token;
  - sections (JSON), the price range, chosen comparables (JSON), marketing items (JSON), commission;
  - status, sent at, first viewed at, accepted at.
- **`proposal_views`:** proposal, section, seconds, device class, when. No IP addresses are kept.
- **`listing_authorities`:**
  - deal and listing, state and form;
  - authority type, start and end;
  - price, or the estimated selling price and its range, with the comparables;
  - commission and marketing (JSON);
  - disclosures (JSON);
  - NSW timing: when the guide was sent and when signing can open; the cooling-off end; whether it
    was waived;
  - the envelope, status, and when it was signed.
- **`vendor_report_settings`:** listing, frequency, recipients, held until, agent note and when it was
  written.
- **`seller_reports`** (Sprint 10) gains the agency's listings and a `sent_to` list.
- **Outbox events:** `lead.assigned`, `lead.moved`, `deal.stage_changed`, `proposal.viewed`,
  `proposal.accepted`, `authority.signed`, `vendor_report.sent`. The notifications, dashboard and
  matching consumers use them.
- **Menus:**
  - The agency menu is at its 16-item limit, so "Listings and buyers" becomes "Listings and
    pipeline", with tabs: Pipeline, Listings, Buyers (decision 3).
  - The agent's "My pipeline" and "My listings" go live.
- **Security:**
  - Agents see their own leads and deals; principals and admins see the agency's.
  - Proposal and vendor-page tokens are random, revocable and rate-limited.
  - Every assignment, authority and report send is audit-logged.

## Decisions needed from the owner

1. **Listing authority forms:**
   - **(a)** Soldly's own state forms, drafted by the property lawyer, filled in and signed in Soldly.
     QLD uses the official Form 6 itself.
   - **(b)** Integrate REI Forms Live or Forms Live. Agencies keep paying for those subscriptions.
   - **(c)** Both: Soldly's forms, plus uploading a PDF from those tools to sign.

   **Recommendation:** (c). Soldly's own forms make the flow complete and remove a subscription. The
   upload path keeps agencies that are tied to their institute's forms. A Forms Live API connection
   can join the Sprint 14 connectors if agencies ask for it.
2. **Lead routing defaults:**
   - the listing's lead agent first, then territory, then round robin among agents working now;
   - a 15-minute first-reply target in business hours (8am–6pm, the office's state). After that the
     lead moves to the next agent and the principal is told;
   - after hours, leads wait for the morning, with the AI buyer assistant (Sprint 6) answering
     buyers.

   **Recommendation:** yes.
3. **Agency menu:** "Listings and buyers" becomes "Listings and pipeline", with tabs (Pipeline,
   Listings, Buyers). **Recommendation:** yes. The menu stays at 16, and Sprint 12 still has
   "Templates & brand kit".
4. **Vendor reports:**
   - sent automatically every Monday at 8am (the listing's state);
   - factual figures, with the agent's note if they wrote one;
   - an AI draft of the note is offered, but only the agent's own words are sent;
   - the vendor's live page opens from a private link, with no account.

   **Recommendation:** yes.
5. **Which plans include what:**
   - routing, pipeline, proposals and online authorities in every paid plan;
   - automatic vendor reports and the AI note in Pro and Network, which matches what Pro already
     promises.

   **Recommendation:** yes.
6. **View tracking:**
   - the agent is told when a proposal or vendor page is opened, with the sections read and the time
     spent;
   - the page states this;
   - no IP addresses or locations are kept.

   **Recommendation:** yes.
7. **Who sees forecasts:** principals and admins see the agency's pipeline and commission forecast;
   agents see their own. **Recommendation:** yes.
8. **Comparable sales data:**
   - at launch: Soldly's sold data plus the agent's own entries;
   - CoreLogic (RP Data) or PropTrack data needs a paid licence and can follow when the volume
     justifies it.

   **Recommendation:** yes, with a licence quote obtained before the beta.
9. **Private sellers stay private:** an agency only sees private sellers who chose it (Get Help or
   full service), and their routing starts from that choice. **Recommendation:** yes.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 11.1 | `sprint-11.1-lead-routing` | Agent settings and territories, routing rules with a tester, reply-time target and hand-on, lead reports; this spec |
| 11.2 | `sprint-11.2-pipeline` | Pipeline deals and stages, boards for agents and the agency, appraisals, forecast, nudges, "My pipeline" and "My listings" |
| 11.3 | `sprint-11.3-proposals` | Proposal templates and builder, comparables, buyer demand, marketing plan, tracked link, accept, PDF |
| 11.4 | `sprint-11.4-listing-authority` | State authorities (NSW, QLD Form 6, VIC first; the rest from the lawyer's forms), state rules, multi-signer e-sign, listing created on signing, upload path, register |
| 11.5 | `sprint-11.5-vendor-reports` | Agency vendor reports, settings and AI note, vendor live page, send now and PDF; verification and completion record |

## Out of scope (later sprints)

- Brand kits and the template marketplace (Sprint 12). Proposals use the agency's logo and colours
  from its storefront until then.
- Two-way CRM sync with Rex, VaultRE, AgentBox and MRI Eagle, the AI agent copilot and the agent back
  office (Sprint 14).
- Paid comparable-sales data (decision 8).
- Rentals and property management.

## Acceptance checklist

- [x] Agents have offices, territories, property types, working status and cover
- [x] Every enquiry and seller lead is assigned by the agency's rules, shows why, and moves on when
      the first-reply target is missed; the principal can test the rules
- [x] Lead reports by source and agent, with time to first reply
- [x] One pipeline from lead to settled, with boards for agents and the agency, next actions,
      appraisals and a forecast by stage
- [x] Listings move through the later stages from their own status
- [x] Branded proposals with comparables, buyer demand, marketing plan and commission, sent by link,
      tracked, accepted online, downloadable as a PDF
- [x] State listing authorities filled in from the proposal, with the NSW, QLD and VIC rules applied,
      signed by every owner and the agent, creating the listing; agencies can also upload their own
      form
- [x] An authority register with expiry reminders
- [x] Weekly branded vendor reports with Soldly and portal figures, sent automatically, with the
      agent's note and a hold option
- [x] The vendor's live page with reports, inspections, feedback, offers and documents
- [x] "My pipeline" and "My listings" for agents; "Listings and pipeline" for the agency
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item; CI green; each sub-sprint
      merged before the next starts

## Completion record

Each item was checked against the code and its tests before the sprint was called complete.

| Item | Where | Tests |
| --- | --- | --- |
| Agents' offices, territories, property types, working status, cover and lead caps | `AgentSetting`, `RoutingController`, `areas/agency/routing.tsx`, `AvailabilityCard` on My day | `LeadRoutingTest` |
| Every enquiry and seller lead assigned by the rules, with the reason, moved on after 15 business minutes, principal told; rule tester | `LeadRouter`, `soldly:leads:run`, `Inbox::conversationFor`, `SellerLeads` | `LeadRoutingTest` |
| Lead reports by source and agent with time to first reply | `RoutingController::show` | `LeadRoutingTest` |
| Pipeline from lead to settled: board and list, filters, next steps, activities, appraisals with owner reminders, weighted forecast, nudges | `Pipeline`, `DealsController`, `pipeline/index.tsx`, `pipeline/deal.tsx`, `soldly:appraisals:remind` | `PipelineTest` |
| Listings move linked prospects (listed, under offer, sold, settled) | `Pipeline::listingChanged`, `Pipeline::settled`, `MarketplaceConsumer` | `PipelineTest` |
| Proposals: template, comparables, buyer demand, marketing, fees, state checks, tracked link, accept and ask, PDF | `Proposals`, `ProposalsController`, `ProposalPublicController`, `proposal/show.tsx` | `ProposalsTest` |
| Listing authorities with NSW, QLD and VIC rules, every owner and the agent signing, listing and vendors created, upload path, listing gate | `Authorities`, `AuthoritiesController`, `ListingApprovals::approve`, `soldly:authorities:run` | `AuthoritiesTest` |
| Authority register with CSV and expiry nudges and reminders | `AuthoritiesController::register`, `ActionDashboard` | `AuthoritiesTest` |
| Weekly vendor reports (Pro and Network): Soldly and portal figures, the agent's note with an optional AI draft, hold, fortnightly, send now | `VendorReports`, `VendorReportsController`, `soldly:vendors:weekly-report` | `VendorReportsTest` |
| Vendor's live page: reports, inspections and feedback, offers, shared documents | `VendorPageController`, `vendor/show.tsx` | `VendorReportsTest` |
| "My pipeline", "My listings", and "Listings and pipeline" with tabs | `navigation.ts`, `PipelineTabs`, `ListingsController` | `PipelineTest`, `navigation.test.ts` |

Deliberate differences from the spec:

- **"Track my property" sign-ups are not seller leads.** That consent covers a monthly estimate email only. Agency storefronts now have "Ask for an appraisal", with its own consent, and those become leads.
- **The draft listing is made when the authority first goes out**, so the e-signing has a listing to belong to. It is deleted if the authority is cancelled before signing, and it can't go live until the authority is signed (and, in NSW, its cooling-off has ended).
- **Queensland:** Soldly's document carries the Form 6 particulars in the form's order; the official Form 6 itself (or the agency's own, through the upload path) must be in place before launch.
- **Proposals and vendor reports use the storefront's logo and colour** until brand kits arrive in Sprint 12.
- **Comparable sales come from Soldly sales whose price was disclosed**, plus the agent's own entries (decision 8).

Before launch:

- The property lawyer drafts or approves the agency agreement wording for each state, and confirms the QLD Form 6 approach.
- Add a public holiday calendar per state: business hours (lead reply times, the NSW guide day and NSW cooling-off) currently skip weekends only.
- Get a CoreLogic or PropTrack quote for comparable-sales data (decision 8).

