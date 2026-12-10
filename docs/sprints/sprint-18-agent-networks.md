# Sprint 18: agent networks

Status: **complete (10 December 2026): six sub-sprints, PRs #107 to #112.** Scope approved by the owner on 10 December 2026. Detailed specification written at the start
of the sprint and approved the same day, with the owner's answers on revenue share, payouts,
overseas portals and US scope.

## Why

Wes pointed to Oxbridge Global Real Estate (Milton, Queensland) as a model. Dave Mason at Mantis
says Oxbridge runs about 700 agents on MantisProperty and has spread into the US. Wes likes the
principle but not their website. Oxbridge works as a network, or "cloud brokerage", like eXp:

- agents join as members, associates or partners, and can stay with their current agency;
- they earn extra income by selling and referring buyers to shared development projects;
- everyone works from one CRM, and each agent has their own website and login;
- Oxbridge says its platform sends listings to more than 225 international portals, and it also
  offers finance, migration and insurance.

Soldly's Network plan already covers groups and franchises: unlimited offices and team, group
reporting, the Feed API, and CRM sync. Sprint 18 adds what a network of independent agents needs,
with private sellers as the extra that neither Oxbridge nor Mantis has.

## Scope

1. **Independent agents.**
   - Agents join a network and pay their own monthly fee by Stripe, instead of the agency paying
     for every seat.
   - A licence check for each agent: the agent's own licence, or working under the network's
     licence where the state allows it.
   - Agents can keep their own agency for other work.
2. **A personal website for every agent,** under the network's brand:
   - their listings, sold results, reviews (Sprint 17.2), contact form and appraisal request;
   - on the network's domain, such as `network.com.au/jane-smith`, or the agent's own domain.
3. **Referrals and revenue share.**
   - Agents refer buyers, sellers and new agents.
   - Each referral is tracked to the sale or the agent's fees, and pays out a share by the
     network's rules, through Stripe Connect.
   - Agents get a dashboard of their referrals and earnings, and the network gets a statement.
4. **Shared project stock.**
   - Off-the-plan and new developments, loaded by the network or a developer partner.
   - Any agent in the network can sell them, with commission rules for each project.
   - Lot availability, holds and reservations.
   - Developers have their own login to see sales progress.
5. **International reach.**
   - Feeds to overseas portals, building on Juwai (Sprint 13) and the scheduled XML feeds.
   - Listings in more than one currency and language.
   - Settings for the United States (states, licensing and units), so a network can work in
     both countries.
6. **Network admin.**
   - Recruiting and onboarding new agents, with agreements signed online (Sprint 8 e-sign).
   - Each agent's compliance and licence expiry.
   - Performance across the network: listings, sales, response times and reviews.
   - Fees owed, and suspending or offboarding an agent.

## What the market leaders do and where they fall short

| | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** (Oxbridge's platform) | One CRM and website for a whole network; agent logins; portal feeds | No agent billing, no revenue share, no project stock tools; network sites look dated (Wes's point about Oxbridge) |
| **Oxbridge Global** | Members can stay with their agency; refer buyers to shared projects; revenue share for recruiting members; claims 225+ international portals; finance, migration and insurance | The model mixes selling with recruiting, which needs care under the pyramid rules; no public results or reviews per agent |
| **eXp Australia** | eXp holds the licences; agents pay a monthly fee and a capped split; revenue share in 7 tiers paid from the company's share; stock awards | Heavy, US-built tools; revenue share is complex (eXp's own disclosure says the typical tier 1 agent earns $0 from it); agents can't keep their own agency |
| **Rex, VaultRE, AgentBox** | Strong agency CRMs with agent profiles and websites per agency | Built for one agency paying for seats: no per-agent billing, referrals between independent agents or network revenue share |
| **Development ID, realestate.com.au Marketplace** | Project stock, channel agents request access, reserve lots on behalf of buyers, see commission rates, developer approves reservations | Separate system from the agent's CRM and website; no private-seller or network revenue share; agents re-key buyers |
| **Belle Property, LJ Hooker (franchise groups)** | Group websites with agent profile pages; global listing partners (Leading Real Estate Companies of the World) | Franchise model, not independent agents; no agent-paid billing or referral tracking |

Soldly's edge: one system for the network, its agents, their own websites, project stock, referrals
and private sellers, with verified results and reviews (Sprint 17.2) on every agent's page.

## Answers to the open questions (recommended, for approval)

1. **Revenue share: each network decides (owner's decision, 10 December 2026).**
   - The network admin turns recruitment revenue share on or off, and sets as many levels as it
     wants (0 = off; Soldly's technical limit is 10), the % for each level, the duration and caps.
   - Two separate things: a **referral fee** for passing on a buyer, seller or landlord (a share
     of the receiving agent's commission on that one sale), and an **agent-recruitment share** (a
     share of the network's own cut from each sale by agents in your levels).
   - Guardrails that stay on whatever the levels: agents pay a monthly fee to join, which the law
     treats as a participation payment, so nothing is ever paid for signing someone up or out of
     anyone's fees, only from commission on settled sales; every agent sees a plain earnings
     disclosure; the network must confirm its plan has had legal review before switching it on, and
     each change is audit-logged. Soldly provides the tools; the network is responsible for its plan.
2. **Licensing: a rule table per state, enforced when an agent joins and when they list.**
   - Each agent is either **fully licensed** (can be a contractor, can keep their own agency) or
     **registered under the network's licensee** (an employee of the network, supervised by a
     named licensee in charge).
   - Queensland and Western Australia registered salespeople must be employees and can work for
     one agent only, so they can't keep another agency; NSW assistant agents must be employed and
     supervised by a class 1 licensee. Soldly blocks the combinations the state doesn't allow and
     shows the licensee on every listing.
   - **Referrers** (members of the public, mortgage brokers, migration agents) can only pass on
     introductions. They never list, negotiate or see buyer details beyond their own referral,
     and every referral fee is disclosed to the client as the state requires.
3. **Money flow: Soldly runs the payouts, each network sets its rules (owner's decision).**
   - Commission itself is paid into the network's trust account, as the state laws require; Soldly
     records it against the sale.
   - Soldly works out referral fees and revenue share and pays them automatically by Stripe Connect
     transfers to each agent's connected account, from funds the network adds to its Stripe balance
     (top-up or Stripe direct debit). Networks that prefer their own bank get an ABA file instead.
   - Each network chooses: pay automatically or approve each run first, weekly or monthly, minimum
     payout amount, and whether GST is added for GST-registered agents.
   - Agent monthly fees are charged by Stripe on the network's connected account, with Soldly's
     per-agent platform fee taken as an application fee.
4. **Overseas portals (owner's decision): Juwai IQI (already built, Sprint 13), Rightmove Overseas,
   PropertyGuru and Kyero**, through the scheduled XML feeds, with a generic feed writer so others
   can be added by configuration. Overseas feeds carry new dwellings, off-the-plan
   projects and land by default, because foreign buyers are banned from buying established
   homes until 30 June 2029 (with limited exceptions); a network can include other homes deliberately.
5. **United States: settings only in this sprint, no MLS.** US states and licence types, square
   feet and acres, USD, US address and phone formats, so a network can run agents and websites
   in both countries. MLS access needs a member broker, so it comes later through a partner
   (for example a RESO Web API feed from the network's own broker), once there's a US customer.
6. **Mantis switch:** extend "Switch to Soldly" (Sprint 5) to import a whole network: agents,
   their listings and contacts, mapped to the right agent. Planned inside 18.6.

## What Soldly builds: parity plus additions

### 18.1 Independent agents and agent billing

- A **network** is an agency on the Network plan with "network mode" on. It sets: membership
  types (member, associate, partner), the monthly fee for each, what each type can do, and its
  licensee in charge per state.
- **Joining:** invite link or public "Join our network" page → application (licence or
  registration number, state, expiry, ABN, PI insurance, current agency) → licence check against
  the state rule table → network approves → agent signs the agreement (Sprint 8 e-sign) → card
  added → active.
- **Billing:** Stripe subscription per agent on the network's connected account, with a free
  trial and pro-rating; Soldly's platform fee per active agent. Failed payments get reminders,
  then the agent is paused (can't publish), never deleted.
- **Keeping their own agency:** allowed only where the licence allows it (see above). Their
  network work and their other agency's work stay separate: different listings, contacts and
  inbox.
- **Licence checks:** stored with evidence; reminders 60, 30 and 7 days before expiry; an expired
  licence pauses publishing. Public register lookups are manual for now, with a link to each state's
  register (no state offers an API); the check records who checked it and when.

### 18.2 Agent websites

- Every active agent gets a site at `network-domain/agent-slug`, or their own domain (reusing the
  storefront domain setup and TLS from Sprint 4).
- Built from the network's brand and templates; the agent can change their photo, bio, areas,
  languages spoken, colours within the network's allowed range, and a hero image.
- Pages: home, listings (theirs, including projects they sell), sold results and reviews (17.2,
  only verified), appraisal request, contact, and "sell privately with my help" (Soldly's private
  seller packages with this agent as the helper, which no competitor offers).
- Enquiries go to the agent's inbox and CRM; SEO per agent (schema.org RealEstateAgent, sitemap);
  WCAG 2.2 AA; fast on mobile.

### 18.3 Referrals and revenue share

- **Refer** a buyer, seller, landlord or agent from anywhere (contact card, inbox, a public
  referral link or a referral form for referrers who aren't agents). The receiving agent accepts or
  declines within 48 hours, or it goes to the next agent the network chooses.
- **Tracking:** the referral follows the contact to the listing, offer, sale and commission
  (Sprint 7 offers, Sprint 8 settlement). Fees are only earned at settlement.
- **Rules per network:** referral fee % by referral type; recruitment share on or off, % of the
  network's cut for each level (any number up to 10), duration, caps per agent per year.
- **Statements and payouts:** each agent sees referrals, status and earnings (pending, approved,
  paid); the network sees a statement per run; payouts go automatically by Stripe Connect (or after
  approval, as the network chooses); CSV and ABA export; GST shown where the payee is registered.
- **Disclosure:** referral fees are added to the agency agreement's disclosure of rebates and
  benefits, and the referrer signs a referral agreement.

### 18.4 Shared project stock

- **Projects** (off-the-plan apartments, townhouses, house-and-land, land estates) with stages,
  lots, plans, price lists, documents and renders, loaded by the network or a developer partner
  (CSV import for price lists).
- **Selling:** any approved network agent can sell; commission rules per project (percentage or flat,
  split by stage: on exchange, on settlement); the developer chooses which agents or the whole network.
- **Availability:** available, on hold, reserved, exchanged, settled, withdrawn. Holds are
  time-limited (default 48 hours, set per project), one per lot, with no double booking (row locks);
  expired holds release automatically.
- **Reservations:** buyer details and the reservation agreement; deposits are paid to the trust
  account or the developer's solicitor, never through Soldly. The developer accepts or declines.
- **Developer login:** sees sales progress, holds, reservations, agent activity and documents for
  their projects only; no access to agents' other data.
- **Portals:** projects go to realestate.com.au and Domain as project listings, to the overseas
  feeds, and to each selling agent's website.

### 18.5 International reach

- Overseas feeds (Rightmove Overseas, PropertyGuru and Kyero added to Juwai, plus a generic writer) with per-feed rules for
  which listings go.
- Prices shown in the buyer's currency using daily rates (`ExchangeRates`, Sprint 13), always with
  the AUD price as the real one.
- Listing text in Simplified Chinese first (then Vietnamese, Hindi and Korean), translated by AI
  on Amazon Bedrock in Australia and reviewed by the agent before publishing; language switcher
  on agent websites and property pages.
- US settings: states, licence types, units, USD, formats; a network can have agents in both
  countries with each listing in its own country's rules.

### 18.6 Network admin

- **Recruiting:** a pipeline of prospective agents (lead, talking, applied, approved, joined),
  referral source, and the join page.
- **Onboarding:** checklist per agent (agreement signed, licence checked, PI insurance, card,
  training), with reminders.
- **Compliance:** licence and insurance expiry, CPD where the state requires it, supervision
  (who supervises each registered agent), and a compliance report.
- **Performance:** listings, sales, days on market, response times, reviews and referrals per agent and
  office.
- **Fees:** fees owed, failed payments, payout runs.
- **Suspend or offboard:** pause publishing, reassign listings and contacts to another agent (with
  the seller told), keep records as the law requires, and end the subscription.
- **Network import from Mantis** (extends Sprint 5).

## Data and design

- New module `app/Domain/Network`: `NetworkMember` (agency, user, type, status, licence basis,
  supervisor, joined/left), `MembershipType`, `LicenceRule` (config per state), `Referral`,
  `RevenueShareRule`, `Earning`, `PayoutRun`, `Project`, `ProjectStage`, `Lot`, `LotHold`,
  `Reservation`, `DeveloperAccess`.
- Everything scoped by `agency_id` (the network); developers see only projects they're linked to.
- Events through the outbox (Sprint 0.5): `MemberJoined`, `ReferralAccepted`, `SaleSettled` →
  earnings, `LotHeld`/`LotReleased` → portals and agent sites.
- Money in cents with currency; all payout runs and rule changes audit-logged.

## Sub-sprints (proposed)

| Sub-sprint | Branch | Scope |
| --- | --- | --- |
| 18.1 | `sprint-18.1-independent-agents` | Network membership, agent billing, licence checks |
| 18.2 | `sprint-18.2-agent-websites` | Agent websites under the network brand |
| 18.3 | `sprint-18.3-referrals-revenue-share` | Referrals, revenue share, Stripe Connect payouts |
| 18.4 | `sprint-18.4-projects` | Shared project stock, lots, reservations, developer login |
| 18.5 | `sprint-18.5-international` | Overseas portals, currencies and languages, US settings |
| 18.6 | `sprint-18.6-network-admin` | Recruiting, onboarding, compliance, performance, fees, Mantis network import |

## Questions for the start of the sprint (answered above)

- Revenue-share rules: how many levels, and paid from the network's share or the agent's.
  Multi-level revenue share needs legal review, so that it is a referral program and not a
  pyramid scheme under the Competition and Consumer Act.
- Licensing: which states allow agents to work under a network's licence, and the network's
  supervision duties.
- Which overseas portals come first, and whether the US launch needs MLS access through a partner.
- Whether a prospect like Oxbridge would move from Mantis. If so, the Mantis import tool
  ("Switch to Soldly", Sprint 5) needs network-wide imports.

## Sprint 18 completion record

| Sub-sprint | PR | What shipped |
| --- | --- | --- |
| 18.1 | #107 | Network mode (Network plan), membership types and fees, licensees in charge per state, "Join our network" page, state licence rules, register check before approval, agreement signed by typed name (versioned, hashed, emailed), monthly fee by Stripe Checkout on the network's account with Soldly's application fee, pause for unpaid fees or expired licences (reminders at 60, 30 and 7 days), renewed licence re-check, leaving and ending memberships |

| 18.2 | #108 | Agent pages at `/agents/<slug>` on the network's storefront (made on joining): listings, recent sales (figures only from 5 sales), verified reviews, message and appraisal request to the agent's inbox, RealEstateAgent schema, sitemap, team page links; the agent edits headline, bio, suburbs, languages, accent colour and banner; their own domain with DNS checks (TXT and A/CNAME), certificates allowed once live, and the page served at its home address |
| 18.3 | #109 | Referrals from agents (to a chosen agent or the network) and from anyone on the storefront's "Refer someone" page; 48 hours to accept or it goes back to the network; accepted sellers and landlords go to the agent's pipeline; buyers are linked to the home they bought. On settlement: referral fees from the commission and revenue share from the network's cut only, any number of levels up to 10, months and yearly cap, legal-review confirmation required, GST for registered agents, plain earnings disclosure. Payout runs weekly or monthly (approve or automatic), paid by the network by card then sent to each agent's Stripe Express account, or an ABA bank file; sponsor links on the join page |
| 18.4 | #110 | Projects with stages and lots (CSV price lists), selling rules (whole network or chosen agents, percent or flat commission, paid on exchange/settlement), live availability; time-limited holds with a per-agent limit and row locks against double booking; reservations with buyer, solicitor and foreign-buyer flag (deposits never through Soldly); the developer's own login to accept reservations and record exchange and settlement; exchange creates the agent's pipeline deal so settlement pays referral fees and revenue share; documents for agents; a public project page with enquiries. Portal and overseas feeds for projects come with 18.5 |
| 18.5 | #111 | Overseas feeds: Kyero (version 3, euros) and a plain overseas XML for Rightmove Overseas (pounds), PropertyGuru (Singapore dollars) and any portal added in `config/feeds.php`, with the AUD price, approved translations and available project lots; overseas feeds (Juwai too) leave out established homes unless the agency chooses, with a "brand new" field in the studio. Daily Reserve Bank rates for 14 currencies; property pages show the price in the buyer's currency. Listing translations (Simplified Chinese, Vietnamese, Hindi, Korean) drafted by AI in Australia and approved by a person, shown with a language switcher. United States settings: networks can take US agents (US states, broker and salesperson licences, designated broker per state) and sell US projects (ZIP codes, US dollars, square feet); Australian portals and overseas feeds take Australian homes only |
| 18.6 | #112 | Recruiting pipeline (lead, talking, invited, applied, joined, lost) with invitations to the join page and automatic moves when people apply and join; agents from a Mantis or other import invited in one step, and their imported listings follow them when they join; compliance report (licence and insurance expiry, register checks, CPD against a target, supervision) with CSV and insurance reminders; onboarding checklist; performance by agent and office (listings, sales, days to sell, first reply, reviews, referrals); membership income and overdue fees; offboarding that moves listings, open deals, contacts and referrals to another agent, tells sellers, and ends the membership |

Notes from 18.1: state licence registers have no public API, so the network records its own check
(who, when, a note) against the regulator's register. Listings by paused or referral-only members
can't be submitted or approved; listings already on the market stay there.

## Acceptance checklist

- [x] An agent can join a network, pass the state licence rules, sign the agreement and pay their own monthly fee
- [x] Every active agent has a branded website with listings, verified results and reviews, on the network's domain or their own
- [x] Referrals are tracked to settlement, earnings follow the network's rules (levels set by each network, from the network's share only), and Soldly pays out by Stripe Connect or ABA on the network's schedule
- [x] Project lots can be held, reserved and sold by any approved agent without double booking, and developers see progress
- [x] Listings reach the overseas feeds with the foreign-buyer default, show other currencies and translated text, and US settings work
- [x] The network can recruit, onboard, check compliance, see performance, and suspend or offboard agents, and import a network from Mantis
- [x] Tests for every item with Stripe, translation and feeds faked; WCAG 2.2 AA; CI green; each sub-sprint merged before the next

Notes from 18.5: each overseas portal confirms its feed with a test agency before launch (as with
Juwai), so element names may change in that step. US homes are created through US projects for
now; US listings through the studio and MLS come with a partner broker, when there is a US
customer.
