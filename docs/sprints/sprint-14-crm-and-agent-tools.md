# Sprint 14: CRM sync and agent tools

Status: **complete.** Approved by the owner on 10 December 2026 with all nine recommendations; built in PRs #90 to #94. See the completion record below.

Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 14. The backlog lists these deliverables:

- two-way CRM sync with MRI Eagle, Rex, VaultRE and AgentBox (Eagle needs an MRI partner
  agreement);
- an AI agent copilot;
- the agent back office (mockup 04).

The outcome the backlog promises is "No double entry; more selling time."

This is the last sprint before hardening and the beta launch for Wes to review (owner decision,
9 December 2026). Sprint 15 follows that review.

Builds on:
- **Sprint 5:** the outbox and its consumers, the connector framework (live status, plain-English
  errors, retries with backoff, delivery history) and the "Switch to Soldly" listing import.
- **Sprint 6:**
  - contacts with recorded marketing consent;
  - the inbox (email, SMS, WhatsApp) with saved replies;
  - inspections and attendees;
  - the action dashboards (mockup 03).
- **Sprint 7:** offers. **Sprint 8:** the sale journey and settlement dates.
- **Sprint 9:** buyers, saved searches and matching.
- **Sprint 11:**
  - teams, offices and lead routing;
  - the pipeline with activities and appraisals, and the commission forecast;
  - proposals, listing authorities and vendor reports;
  - the contact import from other CRMs' CSV files.
- **Sprint 12:** campaigns and the brand kit.
- **Sprint 13:** API v2 and webhooks. These are the outside view of the same records this sprint
  syncs.
- **AI:** Claude on Amazon Bedrock with the Australian inference profiles (Sydney and Melbourne),
  already used by the Listing Studio, the buyer assistant, vendor reports and translation.

## Goal

An agency that already runs Rex, VaultRE, AgentBox or MRI Eagle connects it once:
- contacts, listings and the work done in Soldly (enquiries, inspection attendees, offers,
  appraisals and notes) appear in the CRM by themselves;
- changes made in the CRM come back.

Nobody types anything twice, and nothing is overwritten without a record of it.

Every agent opens one page in the morning, "My day". It shows:
- what to do, in order;
- the day's appointments, from Soldly and the agent's own calendar;
- the agent's pipeline and earnings.

The copilot drafts the replies, follow-ups, call notes and briefs that fill an agent's admin time.
The agent always checks and sends. The copilot never sends anything on its own.

## What the requirement needs

From the scope (sections 9 Agency tools, 10 Integrations, 12 AI, 16 Security and privacy) and the
backlog:

1. **Two-way sync with four CRMs:**
   - contacts both ways;
   - listings in the direction the agency chooses;
   - Soldly's activity into the CRM;
   - the CRM's changes back.

   Each CRM gets a clear status, a log, and a way to fix problems.
2. **An AI copilot for agents** that works across everything Soldly holds: listings, buyers,
   enquiries, inspections, offers, compliance, pipeline and the inbox.
3. **An agent back office:** tasks, appointments and calendar, pipeline and earnings, in one place
   that works on a phone.

## The rules this follows

- **Privacy Act 1988 and the APPs:**
  - Syncing with an agency's own CRM is a use for the agency's own purposes. The CRM vendor acts as
    the agency's service provider, as Soldly does.
  - **APP 8:** all four CRMs host in Australia. VaultRE's API runs in `ap-southeast-2`; the others
    say so in their terms, and we confirm this with each vendor before launch.
  - **APP 10 (quality):** sync must not spread wrong details. Merges follow the rules below, and
    every change is logged with its source.
  - **APP 11 (security):** CRM credentials are encrypted at rest. They are never shown again after
    saving, and they are removed when the agency disconnects.
  - **APP 13 (correction):** a correction made in either system reaches the other. A contact's
    deletion request removes the contact in Soldly and flags it in the CRM for the agency to
    delete, because Soldly can't delete records in another company's system without its agreement.
- **Automated decisions (APP 1.7 to 1.9, in force from today, 10 December 2026):**
  - Privacy policies must now say when a computer program uses personal information to make, or
    substantially help make, decisions that could significantly affect people.
  - The copilot only drafts and suggests, and an agent decides. Lead routing (Sprint 11) and buyer
    matching (Sprint 9) are automated, though.
  - Soldly's privacy policy gets an automated-decisions section covering all three. Agencies get
    wording for their own policies. See decision 9.
- **Spam Act 2003:**
  - An unsubscribe in either system wins and is synced within a minute, both ways.
  - Consent is never created by sync. A contact who arrives from a CRM with no recorded consent is
    not marked as agreeing to marketing.
- **Recording calls:** state surveillance laws differ, and NSW, VIC and WA require everyone's
  consent to record a private conversation. The copilot takes notes from what the agent says or
  types after a call. It does not record calls (decision 8).
- **AI accuracy:**
  - Every draft shows its sources (the listing, the enquiry, the offer), so the agent can check
    figures.
  - Prices always come from the listing (underquoting rules, NSW and VIC).
  - The copilot never gives legal or financial advice. Contract and cooling-off questions get the
    Sprint 8 compliance guidance for the listing's state and "ask your conveyancer".
- **Vendor terms:**
  - Rex's API terms forbid using the API to reach data beyond what the documentation allows.
  - VaultRE's integrator terms say the API key identifies the integrator and must stay secret.
  - MRI and Reapit give access under partner agreements.

  Soldly uses each API only as its documentation allows and keeps to its rate limits.
- **Accessibility:** "My day" and the sync pages meet WCAG 2.2 AA. They work by keyboard and screen
  reader, and on a 360-pixel-wide phone.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | A full CRM (sales, rentals, business broking) with iOS and Android apps, hot-buyer detection from enquiries and views, Zapier, and CSV imports. | It replaces the agency's CRM rather than syncing with it, so an agency on Rex or VaultRE must switch completely. Its AI is mostly lead scoring and marketing. |
| **Rex** | An open REST API with more than 2,600 operations and 50+ webhook events, sold as an add-on. Two-way calendar sync with Google and Outlook. Rex AI drafts emails and SMS, searches the CRM in plain language and runs admin, with Prospecting and Nurture rolling out in 2026. An agent ledger with Xero. | The API is a paid add-on with a soft limit of 3,600 calls an hour per agency. Rex AI only sees Rex. Private-sale buyers and Soldly's portal data aren't in it. |
| **VaultRE (MRI Vault CRM)** | The most open API in the sector: published OpenAPI documents (v1.3, 450+ operations), signed webhooks, and scoped tokens the agency creates for each integrator. | Integrators must register and be approved. Webhooks are set up by emailing VaultRE. No sandbox data. |
| **MRI Eagle** | A GraphQL Partner API for contacts, properties and compliance checks. Accounts are opened to a partner by Eagle. AI tools added in 2026. Sends off-market listings to Listing Loop. | Partner access is set up by Eagle support for named accounts. No published list of webhook events, so changes have to be fetched. |
| **AgentBox (Reapit Sales)** | A REST API for contacts, listings, properties, staff and offices. Reapit AI (RAI) is promised with lead scoring, automatic follow-ups and a listing concierge. | No public documentation. Each office asks Reapit support for its own API key, client ID and office ID, and the integrator application is reviewed first. Custom API access is on the top ReapitOne plan. |
| **Tools that connect to CRMs (Auctions Live, Domo, Birdeye, STAFFLINK)** | Read listings and contacts from the CRM, usually hourly or daily. | One-way. They rarely write back, so the CRM never learns what happened in the tool. No conflict handling, and a later run overwrites changes. |

**What none of them do:**
- **Two-way sync in practice:** each CRM syncs well only with its own products. Outside tools read
  from the CRM but rarely write back.
- **AI that sees the whole sale:** every CRM's AI sees only that CRM. None sees the private seller's
  dashboard, matched buyers, the offers room, the compliance wizard and the inbox together, as
  Soldly can.

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 14.1 Sync framework and VaultRE

The framework comes first, so the four CRMs share one engine and one set of screens. VaultRE goes
first because its API is documented, versioned and has signed webhooks.

**Connecting**
- **P** On a new "Your CRM" page, the agency picks its CRM and enters what that CRM issues:
  - VaultRE: a token the agency creates in VaultRE for Soldly;
  - Rex: a user sign-in;
  - AgentBox: an API key, client ID and office ID;
  - Eagle: partner access opened by Eagle.

  Soldly checks the details straight away and says in plain words what's wrong if they fail.
- **P** Staff matching: each CRM user is linked to a Soldly agent by email, with a screen to fix
  the ones that don't match. Records then go to the right agent on both sides.

**Choosing what syncs.** One screen, with sensible defaults (decision 1):

| Record | Default direction | Notes |
| --- | --- | --- |
| Contacts | Both ways | Name, main email and mobile (others go in the notes), kind (buyer, vendor), marketing consent and unsubscribes |
| Listings | The agency chooses | "My CRM is where listings start" (CRM to Soldly) or "Soldly is where listings start" (Soldly to CRM) |
| Enquiries | Soldly to CRM | A contact plus an activity on the listing, with the source (portal, widget, partner) |
| Inspection attendees | Soldly to CRM | The open-home attendee list, with follow-up interest |
| Offers | Soldly to CRM | A note on the listing and contact (amount, conditions, status) |
| Appraisals and prospects | Both ways | Sprint 11 pipeline deals match the CRM's appraisals |
| Notes and activities | Both ways | Calls, emails and SMS logged in either system |
| Sale and settlement | Soldly to CRM | Sold date, price (if disclosure is agreed) and settlement date |

**First sync**
- **A** A preview before anything is written: "1,240 contacts will come in; 86 look like people you
  already have (we'll merge them); 12 need you to choose". The agency confirms, and can undo it for
  7 days, using the Sprint 11 import's undo.

**Matching people.** In order:
1. same email;
2. same mobile (normalised to +61);
3. same name and street address.

Anything less certain goes to the review list. It is never merged automatically.

**Keeping in step**
- **P** Soldly's changes go out through the outbox, using the same consumer pattern as portals and
  webhooks.
- **P** CRM changes come in by webhook where the CRM has them (VaultRE and Rex). Otherwise Soldly
  asks for changes every 5 minutes, using the CRM's "changed since" filter (AgentBox and Eagle).
- **P** Each CRM's limits are respected, for example Rex's 3,600 calls an hour per agency. Large
  first syncs are spread out and show progress.

**When both sides change the same thing**
- **A** Field by field, not whole records. If an agent changes the mobile in Rex and the email in
  Soldly, both changes are kept.
- **A** When both change the same field, the newest change wins. The other value is kept in the
  record's history, with a one-click "use the other value".
- **A** Unsubscribes and "do not contact" always win, whichever side is older.
- **A** Deletions are never synced blindly. A contact or listing deleted on one side is archived on
  the other and listed for review.

**Health**
- **P** A status for each CRM: "In step", "Catching up (340 to go)", "Needs attention".
- **P** A log of every change: what, which way, when and the result. Problems are explained in plain
  English with a fix link, for example "Rex refused this contact: mobile number is too short.
  Fix it in Soldly".
- **A** One-click "send again" for anything that failed, and a full re-check that compares counts
  on both sides and lists the differences.
- **A** An email to the principal when a CRM has been failing for an hour. It doesn't repeat for
  the same problem.

**VaultRE specifics**
- REST v1.3 at `ap-southeast-2.api.vaultre.com.au`, with Soldly's integrator key plus the agency's
  token.
- `GET /scopes` checks that the agency granted everything Soldly needs, and names anything missing.
- Signed webhooks, with the `X-VaultRE-Signature` header checked on every call.
- Residential, land, rural and commercial listings are mapped. Holiday rentals and livestock are
  skipped and listed.

### 14.2 Rex and AgentBox

**Rex**
- **P** The REST API, signed in as a Rex user that the agency creates for Soldly.
- **P** Uses Rex's webhooks for contacts, listings, appraisals and notes. Partial field reads keep
  calls down.
- **P** Soldly's activity goes in as Rex notes and feedback.
- **A** The Rex API is a paid add-on for agencies (Custom Integrations). The connect screen says so
  plainly, before the agency starts.

**AgentBox (Reapit Sales)**
- **P** The API key, client ID and office ID, one set per office. Multi-office agencies connect each
  office and link it to the matching Soldly office (Sprint 11).
- **P** Changes are fetched every 5 minutes.
- **A** A guided request: Soldly prepares the email the agency sends to Reapit support to ask for its
  credentials, with the exact wording Reapit needs.

### 14.3 MRI Eagle

- **P** The GraphQL Partner API, with a partner client ID and secret for Soldly. Eagle opens each
  agency's account to Soldly.
- **P** Contacts, properties, listings, notes and appraisals are mapped. Changes are fetched every 5
  minutes.
- **A** Eagle already sends off-market listings to Listing Loop, and Soldly does too (Sprint 13.5).
  When an agency uses both, Soldly asks which one sends, so Listing Loop doesn't get the same
  listing twice.
- Built against recorded examples until MRI signs the partner agreement, as Listing Loop was. The
  CRM shows as "available soon" until then (decision 2).

### 14.4 Agent back office: "My day"

One page for agents, and the home page for agents on phones. Mockup 04 is the layout reference
(decision 7).

**Today**
- **P** A list of what to do now, in order, built from:
  - the Sprint 6 and Sprint 11 actions (enquiries to answer, appraisals without a proposal,
    authorities ending, offers waiting);
  - the agent's own tasks.

  Each item has one button that does it, or opens the page where it's done.
- **P** Today's appointments on a timeline: inspections, appraisals, auctions, settlements, and
  events from the agent's own calendar.
- **A** "Running late" on the next inspection sends registered attendees an SMS from the agency's
  number. The agent picks 10, 15 or 20 minutes and sees the message before it's sent.

**Tasks**
- **P** Tasks with a due date, a person and a link to a contact, listing or prospect. Tasks can be
  created from any of those pages, or by voice or typing on the phone.
- **P** Repeating tasks: "call the vendor every Monday while the listing is live".
- **P** Tasks sync with the agency's CRM where the CRM has tasks (Rex, VaultRE, Eagle).

**Calendar**
- **P** Two-way sync with Google Calendar and Microsoft 365 (decision 5):
  - Soldly's appointments appear in the agent's calendar;
  - the agent's busy times block inspection and appraisal booking times (Sprints 6 and 11);
  - changes made in the calendar come back.
- **A** Private events show only as "Busy". Soldly never reads their titles.

**Pipeline and earnings**
- **P** The agent's Sprint 11 pipeline and listings on one screen.
- **A** An earnings view by stage (decision 6):
  - forecast, from the pipeline;
  - under contract, from offers;
  - unconditional and settled, from the Sprint 8 journey;
  - the agent's take-home after the split the principal sets.

  Principals see everyone's; agents see their own. CSV export. No trust accounting or invoices.

**On the phone**
- **P** Mobile-first. One-tap call, SMS and directions on every appointment.
- **P** Works offline for viewing the day: the page is cached and changes sync when the agent is
  back online. This uses a service worker, not an app; the iOS and Android apps are Sprint 15.

### 14.5 AI agent copilot

The copilot is a panel on every agency page, and a chat on "My day". It works from what is on the
screen and what Soldly holds. It drafts, summarises and suggests. The agent checks and sends
(decision 3).

**What it does**
- **P** Drafts replies to enquiries, follow-ups after inspections, vendor updates and offer
  responses, in the agency's tone (Sprint 12 brand kit). The agent edits and sends from the inbox.
- **P** Answers questions about the database in plain language: "buyers who inspected 12 Harbour St
  but haven't made an offer", "my listings with no enquiry this week". The copilot turns the question
  into a Soldly search, shows the results, and can save the search as a list.
- **A** A morning brief at 7 am:
  - the five things that matter most today, each with its reason and a button;
  - the day's appointments, with a one-paragraph brief for each: who's coming, what they've seen,
    what they've said and the open questions.
- **A** Notes after a call or appraisal: the agent speaks or types a few lines on the phone. The
  copilot turns them into a tidy note, tasks with dates, and pipeline updates. The agent confirms
  each one before it's saved.
- **A** Follow-up suggestions after an inspection:
  - who to call first: buyers who registered interest, asked about price or came twice;
  - a draft message for each.
- **A** An offer summary for the vendor: every offer side by side in plain words, with conditions
  and finance status. Settlement advice still comes from the conveyancer.
- **A** Price conversations: the agency's sold results nearby, the Sprint 1 price estimate and buyer
  feedback, set out for the agent. The copilot never suggests a price below the listing's advertised range to buyers.

**Guard rails**
- **A** Nothing leaves Soldly without the agent pressing Send. No automatic emails, SMS or CRM
  writes from the copilot.
- **A** Every draft shows its sources and links to them. Figures are taken from the record, not
  written by the model.
- **A** Questions about contracts, cooling-off, tax or finance get the Sprint 8 compliance guidance
  and a pointer to the conveyancer or adviser.
- **A** Agents see only what their role allows. The copilot reads with the agent's own permissions,
  so it can't reveal another agent's prospects.
- **P** Requests run on Bedrock in Australia and aren't used to train models (Bedrock's terms).
  Prompts and answers are kept for 30 days for support, then deleted.
- **A** Usage is shown to principals by agent and feature, with a monthly allowance per plan
  (decision 4).

## Data and design

**New tables**
- `crm_connections`: agency, office (for AgentBox), CRM, status, encrypted credentials, granted
  scopes, the direction chosen for each record type, sync cursor, last success, last error.
- `crm_user_links`: connection, CRM user ID, Soldly user.
- `crm_links`: connection, local type and ID, remote type and ID, a hash of the last synced values
  on each side, last synced. This is how Soldly knows which record is which, and what changed.
- `crm_changes`: the log. Connection, direction, record, fields changed, result, error, attempts.
  Kept for 12 months.
- `crm_conflicts`: record, field, Soldly's value, the CRM's value, chosen value, resolved by, when.
- `crm_reviews`: uncertain matches and deletions waiting for a person.
- `tasks`: agency, assignee, title, notes, due, repeat rule, linked record, source (agent, copilot,
  rule or CRM), done at.
- `calendar_connections`: user, provider (Google or Microsoft), encrypted tokens, calendar ID, sync
  token, status.
- `calendar_events`: user, provider event ID, start, end, busy, Soldly appointment (if it's one of
  ours). Titles of private events are not stored.
- `commission_splits`: agency, agent, split percentage, from date.
- `copilot_requests`: user, feature, model, input and output tokens, sources used, outcome (used,
  edited or discarded), created. Prompt and answer text is deleted after 30 days.

**Changes**
- `pipeline_deals` gets `commission_status` and `commission_settled_at`.
- `contacts` gets `external_updated_at`. Unsubscribes use the existing `opted_out_at`
  (Sprint 6), and consent the existing `contact_consents`.
- A new outbox consumer, `crm`. Sandbox agencies never sync (as with portals in Sprint 13).

**Code**
- `app/Domain/Crm/`:
  - the sync engine: mapping, matching, merging, conflicts, the change log and health checks;
  - a `CrmConnector` interface with `VaultReConnector`, `RexConnector`, `AgentBoxConnector` and
    `EagleConnector`;
  - fake connectors for tests, driven by recorded examples of each API.
- `app/Domain/Agent/`: tasks, "My day", calendar sync (Google Calendar API and Microsoft Graph,
  through Laravel's HTTP client) and earnings.
- `app/Domain/Copilot/`:
  - one service per feature (drafts, search, brief, notes, follow-ups, offers summary);
  - a source collector that gathers the records a request may use, checked against the agent's
    permissions;
  - the usage meter.
- Voice notes are turned into text by Amazon Transcribe in Sydney (decision 8). The audio is
  deleted once transcribed.

**No new Composer packages**, as in earlier sprints:
- the CRM APIs, Google and Microsoft are called with Laravel's HTTP client;
- GraphQL for Eagle is plain HTTP POST;
- Transcribe uses the AWS signature code already used for Bedrock.

## Decisions needed from the owner

1. **Which way records sync:**
   - contacts, appraisals and notes both ways;
   - Soldly's activity (enquiries, inspection attendees, offers, sale dates) into the CRM;
   - listings in the direction each agency chooses.

   **We recommend this.** Agencies that list in their CRM keep doing so, and agencies that list in
   Soldly don't have to re-enter anything.
2. **Order and access:**
   - Soldly applies this week to all four vendors: VaultRE integrator registration, Rex API terms,
     the Reapit integrator application and the MRI Eagle partner agreement.
   - We build in this order: VaultRE, Rex, AgentBox, Eagle.
   - Any CRM without access by the end of the sprint ships as "available soon", tested against
     recorded examples, and is switched on when access arrives.

   **We recommend this.** VaultRE and Rex document their APIs openly; AgentBox and Eagle depend on
   their vendors.
3. **What the copilot may do on its own:** nothing that leaves Soldly.
   - It drafts, summarises and suggests, and the agent sends.
   - The one automatic output is the morning brief to the agent.

   **We recommend this.** It matches the Spam Act, avoids messages agents haven't seen, and keeps
   any decision about a person with the agent.
4. **Copilot pricing:**
   - included in every agency plan, with a monthly allowance per agent: Starter 100, Pro 500,
     Network 1,500 requests;
   - the brief and search don't count;
   - top-ups available.

   **We recommend this.** Rex AI and Reapit's RAI are bundled with their CRMs, so a separate charge
   would be hard to sell. The allowance stops one heavy user from running up costs.
5. **Calendar sync:**
   - Google Calendar and Microsoft 365, both ways.
   - Google requires an app verification for calendar access, which usually takes a few weeks.
     Microsoft requires publisher verification.

   **We recommend both, and applying for the verifications this week.** Calendar sync is what Rex
   offers, and most agents use one of the two.
6. **Earnings:**
   - commission tracking by stage, with agent splits set by the principal, and a CSV export;
   - no invoices or trust accounting;
   - Xero later, if agencies ask.

   **We recommend tracking only.** Trust accounting is regulated in every state, and agencies keep
   their trust software (as agreed in Sprint 8).
7. **Mockup 04:**
   - The backlog names mockup 04 for the agent back office, but it isn't in the repository.
   - If Wes has it, we follow it. Otherwise we build the layout described in 14.4 and show it to Wes
     before 14.4 is merged.

   **We recommend sending it now if it exists.**
8. **Voice notes:**
   - the agent records their own summary after a call or appraisal, turned into text by Amazon
     Transcribe in Sydney;
   - no recording of calls.

   **We recommend this.** Recording calls needs everyone's consent in NSW, VIC and WA, and varies
   elsewhere.
9. **Privacy policy (automated decisions, in force from today):**
   - Soldly's policy gets an automated-decisions section covering lead routing, buyer matching and
     the copilot;
   - agencies get suggested wording for their own policies;
   - the lawyer reviews both.

   **We recommend doing this in 14.1, before anything else ships.** The obligation applies to
   decisions made from 10 December 2026.

## Sub-sprints and branches

| Sub-sprint | Branch | Scope |
| --- | --- | --- |
| 14.1 | `sprint-14.1-crm-sync-vaultre` | Sync engine (connections, staff matching, record mapping, matching people, first-sync preview and undo, field-level merging, conflicts and reviews, change log, health, re-check, failure emails), "Your CRM" page, VaultRE connector with webhooks; privacy policy section on automated decisions |
| 14.2 | `sprint-14.2-rex-agentbox` | Rex connector (webhooks, rate limit), AgentBox connector (per-office credentials, polling, guided credentials request) |
| 14.3 | `sprint-14.3-eagle` | MRI Eagle connector (GraphQL, polling), Listing Loop overlap check, "available soon" state for any CRM still waiting on access |
| 14.4 | `sprint-14.4-my-day` | "My day", tasks with repeats and CRM sync, Google and Microsoft calendar sync, busy times in booking, "running late" SMS, earnings and splits, offline viewing |
| 14.5 | `sprint-14.5-copilot` | Copilot panel and chat, drafts, plain-language search, morning brief, voice and typed notes with Transcribe, follow-up suggestions, offer summary, usage meter and allowances; verification and completion record |

## Out of scope (later sprints)

- iOS and Android apps (Sprint 15). "My day" works in the phone's browser until then.
- Other CRMs (Box and Dice, LockedOn, PropertyMe, Mantis):
  - Mantis has no sync API;
  - the others can be added with the same connector interface if agencies ask.
- Property management records (tenancies, rent and maintenance) in sync: Soldly doesn't do
  rentals yet (Phase 4).
- Forms Live or REI Forms Live (Sprint 11 decision 1): offered for the backlog if agencies ask.
- Xero and commission invoices (decision 6).
- Recording or transcribing phone calls (decision 8).
- A copilot that sends messages or changes records on its own (decision 3).

## Acceptance checklist

- [x] An agency connects VaultRE, Rex, AgentBox or Eagle in one screen, matches its staff, previews
      the first sync and can undo it for 7 days
- [x] Contacts sync both ways; listings sync in the chosen direction; enquiries, inspection
      attendees, offers and sale dates reach the CRM; CRM changes come back within 5 minutes (or
      at once by webhook)
- [x] People are matched by email, mobile, then name and address; anything uncertain goes to
      review, never merged automatically
- [x] Changes merge field by field; same-field conflicts keep both values and the newest wins;
      unsubscribes always win; deletions are reviewed, never synced blindly
- [x] Every change is logged with a plain-English result, failures can be sent again, a re-check
      lists differences, and the principal is emailed when a CRM is failing
- [x] Each CRM's rate limit is respected and large syncs show progress
- [x] "My day" shows actions, tasks, appointments (with the agent's calendar), pipeline and earnings
      on a phone, with one-tap actions and offline viewing
- [x] Tasks repeat, link to records and sync with the CRM where it has tasks
- [x] Google and Microsoft calendars sync both ways, and busy times block booking slots without
      reading private events
- [x] The copilot drafts replies and follow-ups, answers database questions, writes the morning
      brief, turns notes into tasks and pipeline updates, and summarises offers. Each output shows
      its sources and is sent only by the agent
- [x] The copilot reads with the agent's own permissions, gives no legal or financial advice, and
      takes prices only from the listing
- [x] Copilot usage is metered by agent and feature, with plan allowances
- [x] Privacy policy updated for automated decisions; WCAG 2.2 AA on new pages
- [x] Tests for every item (each CRM, Google, Microsoft, Transcribe and Bedrock faked); CI green;
      each sub-sprint merged before the next starts

## Completion record

Every item was checked against the code and its tests before this sprint was closed.

| Sub-sprint | PR | What was built | Tests |
| --- | --- | --- | --- |
| 14.1 | #90 | Sync engine, "Your CRM" page, VaultRE connector with signed webhooks, privacy section on automated decisions | `Crm/CrmSyncTest`, `Crm/VaultReConnectorTest` |
| 14.2 | #91 | Rex (login token, webhooks, 3,600 calls an hour) and AgentBox (per-office keys, polling) | `Crm/RexAgentBoxConnectorTest` |
| 14.3 | #92 | MRI Eagle (GraphQL partner API, polling), Listing Loop overlap choice, "available soon" state | `Crm/EagleConnectorTest` |
| 14.4 | #93 | My day, tasks with repeats and CRM sync, Google and Microsoft calendars, busy times in booking, running-late texts, earnings and splits, offline viewing | `Agent/MyDayTest`, `my-day.test.tsx` |
| 14.5 | #94 | Copilot panel, reply drafts, follow-ups, offer summary, notes (typed and voice via Amazon Transcribe in Sydney), plain-language and saved searches, morning brief (page and 7am email), usage by agent and feature, allowances and top-ups, 30-day text deletion | `Copilot/CopilotTest`, `copilot.test.tsx` |

How each checklist item is met:

- **Connect, match staff, preview, undo**: `CrmConnections::connect`, `staff`, `preview`, `undo` (7 days); `crm.tsx`.
- **Directions and timing**: `CrmConnection::DEFAULT_DIRECTIONS`, `CrmConsumer` (outbox events to the CRM),
  `soldly:crm:sync` every 5 minutes, webhooks for VaultRE and Rex.
- **Matching**: `CrmSync::match` (email, then mobile, then name and address to review).
- **Merging**: `CrmSync::merge` field by field; `crm_conflicts`; `opted_out` always wins; deletions go to `crm_reviews`.
- **Log, retry, re-check, failure email**: `crm_changes`, `CrmConnections::retry` and `recheck`, `CrmFailing`.
- **Rate limits and progress**: `CrmSync::spend` per connection and per agency; `progress` on the connection.
- **My day**: `MyDay`, `my-day.tsx`, service worker cache of `/agent` only, cleared on sign-out.
- **Tasks**: `Tasks` (repeats, links), mapper `task` for VaultRE and Rex (AgentBox and Eagle have no task API).
- **Calendars**: `CalendarSync` with Google and Microsoft; `ensureFree` blocks booking; private events are stored as busy times only.
- **Copilot outputs**: `Copilot::draftReply`, `followUps`, `ask`, `brief`, `notes` and `applyNotes`, `offerSummary`; sources on every answer; nothing is sent by Soldly.
- **Copilot guard rails**: listings through `ActionDashboard::listingIds`, conversations through `InboxAccess`,
  inspections through `InspectionAccess`, prospects through the agent scope; `Guard::needsAdviser` and `Guard::figures`.
- **Metering**: `copilot_requests` (agent, feature, counted, tokens, outcome); `CopilotUsage`; Team → Copilot use.
- **Privacy and accessibility**: privacy page sections; new pages use labelled controls, live status
  messages, `role="alert"` errors, 40px+ targets and table captions.
- **Tests**: every CRM, Google, Microsoft, Transcribe, Stripe and Bedrock faked; CI green for each sub-sprint before the next started.

Deliberate differences from the spec:

- Earnings are worked out from pipeline stages and sale dates, so `pipeline_deals` didn't get
  `commission_status` and `commission_settled_at` columns.
- Eagle syncs contacts and listings only: its partner API has no notes or tasks.
- An inspection moved in the agent's calendar becomes a task to confirm the move, so buyers are never
  told a new time without the agent checking it.
- Connectors are built against each vendor's documented examples until live access is granted.
- The morning brief is written from Soldly's own rules; the AI only polishes the appointment
  paragraphs, and the brief still works when the AI is unavailable.
- Copilot searches are fixed search types that Soldly runs itself; the model only chooses the type,
  so it can never read outside the agent's permissions.

## Before launch (known now)

- **CRM access:**
  - VaultRE integrator registration and key;
  - Rex API terms accepted, and test agency access;
  - the Reapit integrator application approved;
  - the MRI Eagle partner agreement and partner credentials.
- **Calendar verifications:** Google app verification for calendar access, and Microsoft publisher
  verification.
- **AWS:**
  - Amazon Transcribe enabled in `ap-southeast-2` on Soldly's AWS account;
  - a Sydney S3 bucket for voice notes with a 1-day lifecycle rule, and an IAM user limited to it;
  - Bedrock model access in Sydney for the copilot models.
- **Stripe:** the copilot top-up pack price (500 requests for $25) confirmed with Wes.
- **Lawyer review:**
  - the automated-decisions section of the privacy policy, and the suggested wording for agencies;
  - the copilot's guard-rail wording.
- **Testing:** each CRM tested with a real agency account before the beta.

## Sources

- VaultRE: [technical guide](https://docs.api.vaultre.com.au/guide.html),
  [getting started](https://docs.api.vaultre.com.au/basics.html),
  [webhooks](https://docs.api.vaultre.com.au/webhooks.html),
  [OAuth](https://docs.api.vaultre.com.au/oauth.html)
- Rex: [API terms](https://www.rexsoftware.com/legal/rex-crm-api-terms),
  [Custom Integrations add-on](https://www.rexsoftware.com/features/custom-integrations),
  [integrations and two-way sync](https://www.rexsoftware.com/features/integrations-data-connectivity),
  [calendar two-way syncing](https://www.rexsoftware.com/uk/features/two-way-syncing),
  [Rex AI](https://www.rexsoftware.com/products/real-estate-ai),
  [API rate limit and webhooks](https://www.13labs.au/guides/zapier-vs-custom-build-crm-automation)
- MRI Eagle: [API documentation](https://api.eaglesoftware.com.au/),
  [Partner API](https://api.eaglesoftware.com.au/partner_index.html),
  [MRI real estate CRMs](https://www.mrisoftware.com/au/solutions/real-estate-crm/)
- AgentBox (Reapit Sales): [API profile](https://github.com/api-evangelist/agentbox),
  [credentials request example](https://auctionslive.com/knowledge-hub/obtaining-reapit-agentbox-api-credentials),
  [ReapitOne plans](https://www.reapit.com.au/pricing/reapit-one),
  [Reapit AI (RAI)](https://thenegotiator.co.uk/news/proptech/ai-innovation-set-to-transform-estate-agency-operations/)
- Mantis: [home page](https://www.mantisproperty.com.au/),
  [AI features](https://www.mantisproperty.com.au/blog-the-future-of-ai-in-real-estate-why-mantisproperty-is-leading-the-way-82.aspx)
- One-way CRM readers: [STAFFLINK and Rex](https://au.intercom.help/stafflink-australia/en/articles/30479-rex-api)
- Automated decisions: [OAIC](https://www.oaic.gov.au/news/media-centre/new-resources-on-transparency-for-use-of-ai-and-automated-decision-making),
  [Allens](https://www.allens.com.au/insights-news/insights/2026/10/mandatory-automated-decision-making-disclosure-requirements-are-coming-key-takeaways-from-the-oaic-guidance/)
