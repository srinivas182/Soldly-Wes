# Sprint 33: The agent workspace, with agency and HQ controls

Status: approved by the owner on 13 December 2026, with all six recommendations below.

Goal: every agent on Soldly gets the tools the market leaders sell as separate add-ons: a
website, call booking, their own contacts, follow-up plans, newsletters, conversations, goals,
AI lead briefs and paid ads. All of it is **switched on by default for every agent**, under one
login, and costs nothing extra per seat. Only usage that costs us money (text messages and ad
spend) is charged. The agency decides what its agents can change, and Soldly HQ (super admin)
sets the defaults, prices and limits.

## What we have today

| Area | Today |
|---|---|
| Agent home | "My day" (14.4): today's inspections, tasks, offers, follow-ups |
| Pipeline | Deals by stage, activities, appraisals, proposals, authorities (agent/pipeline) |
| Tasks and calendar | Agent tasks and a calendar; agency lead routing with agent availability |
| Inbox | One inbox for chat, email, SMS and WhatsApp; notes, saved replies, take-over |
| Campaigns | Listing moments (just listed, new price, open home, under offer, sold) by email, SMS, social and letterbox; consent and unsubscribe |
| Copilot | Morning brief, reply drafts, follow-ups after inspections, saved searches |
| Scorecard | The agent's own results |
| Agent profile | Public profile on the main site (`/agent/{slug}`) for every agent |
| Agent website | A full website, builder and own domain, but **only for network members** (18.2) |
| Contacts | Agency contacts with an owner (`owner_user_id`), STOP handling, merge |
| Brand | Agent brand kit; agency templates library |
| Message costs | Monthly text allowance per agency, then billed |

Missing: a website for ordinary agents, public call booking, an agent's own contact list and
"who to call today", follow-up plans (automations), newsletters with engagement scores,
two-way email with the agent's own mailbox, goals and coaching, paid ads, and one place where the
agency and HQ control all of this.

## Market leaders

| Feature | Mantis | Rex | MRI Vault (VaultRE) | Reapit Sales (Agentbox) | realestate.com.au | Domain | Others |
|---|---|---|---|---|---|---|---|
| Agent website | Agency site | Rex Sites, sold separately | Through web partners | Website included in plans | Agent profile; bigger "Agent Elevate" profile per agent per month | Agent profile; ranking depends on profile completeness | Buymyplace: none (sellers only) |
| Book a call or appraisal | Enquiry forms | Forms into CRM | Forms | Forms | Appraisal requests to the agency | Appraisal leads in Agent Portal | - |
| Contacts and "who to call" | Contacts, segments, matching | Contacts, pipeline, natural-language search | Prospecting tools, portal leads | Lead scoring, segmentation, map prospecting | Enriched seller leads with propensity scores (Pro) | Appraisal leads | NurtureCloud: AI call list |
| Follow-up automation | Automated workflows (enquiry thanked, assigned, alerts) | "Tracks": tasks, reminders, delays on a listing, contact or deal stage | Set-and-forget email and SMS, follow-ups | Automated follow-ups | - | - | - |
| Newsletters and engagement | Drag-and-drop email designer, SMS | Mail merge, scheduled campaigns | Newsletters, brochures | Email marketing | - | - | ActivePipe: automated newsletters and intent scores, sold separately |
| Paid ads | - | Rex Reach: Facebook, Instagram, Google ads from CRM data, sold separately | Through partners | Through partners | Audience Maximiser: off-portal ads per listing, click-based | Listing promotions | - |
| Goals and KPIs | Dashboard | Live performance data | Reports | Targets dashboard in the app | Ignite reporting | Listing performance reports | - |
| AI | Matching for alerts | Rex AI: drafts, plain-language search | AI automation | - | Seller propensity | - | - |

**Where they fall short**

1. **Paid in pieces.** Websites, ads, newsletters and bigger portal profiles are separate
   products or per-agent add-ons, so most agents in an agency don't get them.
2. **Booking is a form.** A visitor fills in a form and waits for a call back. Fast replies win
   listings, but in most tools nobody can book a time straight into the agent's calendar.
3. **Automations take setup.** Workflows exist, but agencies must build them. Small agencies
   rarely do, so leads go cold.
4. **Data in many places.** Portal leads, ad results, newsletter clicks and website visits live
   in different systems, so "who should I call today" is guesswork.
5. **Little control for the agency over agent marketing.** Agencies either lock agents out or
   lose control of brand, spend and compliance.

## Our plan

Rules for every part:
- On by default for every agent. The agency can switch any tool off for everyone or for one agent.
- Mobile-first: every screen works on a phone. Agents spend most of the day out of the office.
- Australian rules: Spam Act consent and identification, an unsubscribe that takes effect within
  five working days (ours is immediate), quiet hours for texts, and privacy (Australian Privacy Principles). Records are
  kept in Sydney.
- AI uses the Claude API, drafts only. A person approves anything sent in their name, unless they
  have turned on an approved plan.

### 33.1 Contacts: the agent's own list and "who to call today"

- **My contacts.** The agent's contacts within the agency. The agency sets the sharing rule: shared
  with the whole team (default), or private to the agent with the principal able to see them.
  Every contact has a timeline of every touch: enquiries, inspections, emails, texts, calls, notes,
  website visits, newsletter opens, bookings.
- **Add and import.** Quick add on the phone, scan a business card (AI reads it), import from a
  CSV or the phone's contacts. Duplicates are found and merged.
- **Consent record.** For each channel: when and how the person agreed, and what they agreed to.
  Marketing only goes to people with consent; replies to someone who wrote first are always fine.
- **Who to call today.** A short, ranked list with the reason for each person: looked at a listing
  twice, opened the market update, sale anniversary, a similar home sold nearby, an appraisal with
  no listing after 90 days, a booking with no follow-up. One tap to call, text or email; the
  outcome is logged.
- **Tags and lists** (buyer, vendor, investor, past client, suburb), used by plans and newsletters.

### 33.2 A website for every agent

- Every agent gets a website, not only network members. It uses the drag-and-drop builder from
  Sprint 30 with AI draft and review, and has the agent's listings, sold results, verified
  reviews, profile, video and a booking button (33.3).
- Address: `agency-site/agents/<name>` by default, or the agent's own domain.
- **Agency brand lock.** The agency chooses what agents can change: text and photos only (default),
  also layout, or everything. Optionally, changes wait for the principal's approval before going live.
- Profile completeness meter, like Domain's: what is missing and why it matters.
- Search friendly: page titles, structured data for the agent and their listings, fast pages.

### 33.3 Book a call, video call or appraisal

- On the agent's website, profile, listings and emails: "Book a time". The visitor picks a
  15-minute phone call, a video call, or an appraisal visit at their address, sees the agent's free
  times, and books.
- Free times come from the agent's working hours, existing inspections and appointments, and the
  busy times in their Google or Microsoft 365 calendar. Only busy blocks are read, never event
  details. Travel buffers are added for visits.
- Confirmation and reminders by email and text, with links to move or cancel. The booking adds
  the person to the agent's contacts and the deal pipeline with an AI lead brief (33.7).
- No-shows and cancellations are recorded. The agency can send bookings to the next free agent
  when the chosen agent is away (uses the existing lead routing).

### 33.4 Follow-up plans (automations)

- A plan is a trigger followed by steps: send an email, send a text, create a task, wait, or check
  a condition. It stops when the person replies, books, makes an offer or unsubscribes.
- **Ready-made plans, switched on for every agent**, with wording the agency can edit:
  new buyer enquiry; after an open home (attended or no-show); appraisal done but not listed
  (12-month nurture); vendor during the campaign (weekly report); after settlement (thank you,
  review request, anniversaries); renter thinking of buying.
- **Build your own.** A simple step list, not a flowchart, plus a preview of the next 10 people
  it would reach.
- Marketing texts follow the telemarketing calling hours in the person's own time zone (weekdays
  9am to 8pm, Saturday 9am to 5pm, none on Sundays or public holidays). Today's quiet hours are
  8pm to 8am Sydney time for every text, so this extends them. Plus sending limits, and a clear
  log of what was sent and why.

### 33.5 Newsletters and market updates

- A monthly market update, sent automatically from each agent: their new and sold listings,
  suburb sales and prices from Soldly's data, and one short article. AI drafts it; the agency
  approves the template once.
- One-off newsletters with the drag-and-drop email designer and the existing template library.
- **Engagement score.** Opens, clicks, listing views and site visits build a score. Hot contacts
  rise to the top of "who to call today" and send an alert to the agent.
- Reports for each send: delivered, opened, clicked, unsubscribed, complaints.

### 33.6 Conversations: the agent's mailbox and number

- **Email sync.** Connect Gmail or Microsoft 365. Emails with known contacts are logged on their
  timeline, and the agent can send from their own address. Only emails with contacts are stored,
  and the agent can mark any thread private.
- **Own text number.** Each agent can have their own Australian mobile number for two-way texts,
  landing in the inbox. Usage counts against the agency's text allowance.
- **Click to call** from the phone, with an outcome prompt after the call ("left message",
  "booked appraisal") that updates the contact and plans.
- AI reply drafts in the agent's tone (the existing copilot), always edited or approved.

### 33.7 Goals, KPIs and AI lead briefs

- **Goals.** The agent and principal set monthly goals: calls, appraisals, listings, sales,
  commission. Activity is counted automatically from calls, bookings, appraisals and listings,
  with no manual entry.
- **Scorecard** shows progress against goals, conversion at each step (lead to appraisal to
  listing to sale), speed to reply, and the source of each win (portal, website, booking, ad,
  referral).
- **AI lead brief** on every new lead and booking: who they are, what they looked at, what they
  asked, whether they also need to sell, the suggested next step and a draft reply.
- **Weekly coach.** A short Monday summary: what went well, what slipped, three people to call.

### 33.8 Paid ads for listings and agents

- From a listing or the agent's page: "Promote". Pick a goal (more buyers for this listing, or
  more appraisal requests for me), a budget and dates. AI writes the ad in several sizes from the
  listing photos and the agent's brand. The agent or principal approves before it runs.
- Runs on Facebook and Instagram (Meta) and Google, through Soldly's ad accounts by default.
  Agencies with their own ad accounts can connect them instead.
- Audiences: the suburb and nearby area, people who visited the listing or the agent's site, and
  contacts who consented to marketing. Contacts are uploaded only as hashed values, under the ad
  platforms' rules for property ads.
- Spend is paid by card or added to the agency invoice, with Soldly's margin set by HQ. Results:
  reach, clicks, enquiries and bookings, and cost per enquiry, shown on the listing and in the
  vendor report.

### 33.9 Agency and HQ controls

**Agency (principal):**
- One "Agent tools" page: each tool on or off for everyone or per agent (all on by default).
- Brand lock and approvals: websites, newsletter templates, plans, ads.
- Limits: monthly ad budget per agent, texts per agent, who can spend without approval.
- Oversight: every agent's pipeline, plans running, bookings, goals and ad spend, plus a team
  leaderboard. Contacts follow the sharing rule.
- When an agent leaves: their contacts, plans and website pages stay with the agency. Plans move
  to a chosen agent. Export of personal contacts only with the principal's approval. Their own
  domain can be pointed elsewhere.

**HQ (super admin):**
- Defaults per agency plan: which tools are on, ready-made plans and templates for new agencies.
- Prices: text messages, own numbers, ad margin, and any premium limits.
- Health and safety: unsubscribe and complaint rates per agency (sending is paused over a
  threshold), ad approvals rejected by the platforms, unusual spend, and a switch-off per agency
  or agent with a reason.
- Usage and revenue: texts, numbers, ad spend and margin, per agency and per month.

## Rules this follows

- Spec first, market leaders compared, owner approval before building (this document).
- One branch and one PR per part (`sprint-33.<n>-<slug>`), green CI and merged before the next.
- Agency-owned data is scoped by `agency_id`. Every change to a contact, plan or ad is audited.
- Sending and ad changes go through the outbox and queued jobs, never inside a web request.
- WCAG 2.2 AA, plain copy, mobile-first.

## Outside dependencies

- Google and Microsoft app approval for calendar and mail access (33.3, 33.6). Verification can
  take a few weeks; until then it works for test accounts.
- Meta business verification and a Google Ads developer token, plus a card or credit line on
  Soldly's ad accounts (33.8). Until then, ads run in a test mode that shows the preview and plan
  but doesn't spend.
- Twilio Australian mobile numbers for agents (33.6): Australian numbers need regulatory details
  for each business.

## Decisions to confirm

1. **Contacts belong to the agency**, shared with the team by default. An agent can mark a contact
   private (the principal still sees it). When an agent leaves, contacts stay. Recommended.
2. **Ads run through Soldly's accounts by default**, with the agency's own accounts as an option.
   Soldly bills spend plus a margin set in admin (suggested 15%). Recommended.
3. **Ready-made follow-up plans are on for every new agency**, with sending held until the
   principal approves the wording once. Recommended.
4. **Email sync stores only emails with known contacts**, never the whole mailbox. Recommended.
5. **Order.** Contacts, website, booking, plans, newsletters, conversations, goals, ads, controls
   (each part also ships its own on/off switch). Ads go late because of the outside approvals.
6. **Sprint 34 before 33?** Wes wants Real Estate Geelong off MRI by 19 December. That needs the
   import from MRI (Sprint 34's migration desk) more than these tools. Recommended: build the MRI
   import part of 34 first (about two days), then Sprint 33.

## Order and size

| Part | Needs | Size |
|---|---|---|
| 33.1 Contacts and who to call | - | M |
| 33.2 A website for every agent | 33.1 | M |
| 33.3 Booking | 33.1, 33.2 | M |
| 33.4 Follow-up plans | 33.1 | L |
| 33.5 Newsletters and engagement | 33.1, 33.4 | M |
| 33.6 Mailbox, number, calls | 33.1 | L |
| 33.7 Goals, KPIs, lead briefs | 33.1, 33.3 | M |
| 33.8 Paid ads | 33.2; Meta and Google approvals | L |
| 33.9 Agency and HQ controls | all | M |

## Owner decisions (13 December 2026)

All six recommendations approved: contacts belong to the agency (shared, can be marked private,
stay when an agent leaves); ads through Soldly's accounts by default with a margin set in admin
(15% suggested); ready-made plans on, held until the principal approves the wording once; email
sync keeps only emails with known contacts; the order above; and the MRI move (Sprint 34.1) first.

## Built (33.1)

- **Who sees what.** Contacts belong to the agency. Principals and admins see all of them. The
  principal chooses on the Contacts page: the whole team sees shared contacts (default), or each
  agent sees the contacts they look after. Agents can mark their own contacts private.
- **Agent contacts** (`/agent/contacts`): mine or the whole team, search (name, email, mobile,
  address), tag filter, one-tap call, quick add matched on email or mobile (never a duplicate),
  marketing consent only when confirmed, scan a business card (Claude API; nothing saved until the
  agent checks it), and phone contacts (.vcf) or a CSV imported as the agent's own, with a dry run.
- **Contact page** (agent and agency): call, text or email in a tap and say what happened; other
  phone, address, tags, their agent (principals assign), private; consent record; and a timeline
  built from the records themselves: calls and notes, messages, open home bookings and visits,
  offers, purchases, campaign emails (opened, clicked), deals and consent.
- **Who to call today** (`/agent/call-list`, top five on My day and on Contacts): unanswered
  enquiries, calls the agent planned, open home visitors not followed up, email clicks, people
  looking at three or more homes this month, appraisals not listed after 90 days, a home sold in a
  vendor's suburb, and purchase anniversaries. Each shows its reasons. Logging a touch takes the
  person off the list for three days; reaching an open home visitor marks them followed up. People
  who opted out only appear if they wrote first.
- Agency contacts: filter by agent; the export now includes other phone, address, tags, agent and
  date added.

## Built (33.2)

- **Every agent has a website**, not only network members, in the same drag-and-drop builder as
  the agency (`/agent/website-builder`, site key `agent:<id>`), with AI draft, rewrite and review.
  The first page is filled in from what Soldly knows: name, title, headline, photo, about,
  suburbs, video, then their homes for sale, verified reviews and a contact form. Homes, figures
  and reviews on an agent's site are theirs only, and messages go to them.
- **Public address** `/agents/<name>` on the agency storefront (plus extra pages at
  `/agents/<name>/<page>`), or the agent's own domain as before. Search engines get the
  RealEstateAgent details and a canonical address.
- **Brand lock** (Storefront > Agent websites, principals): text and photos only (default); also
  sections and up to five pages; or also the look. Checked on the server, so the editor can't
  get around it.
- **Approval**: on by default. "Ask to publish" emails the principals, who preview, approve or
  send back with a note (the agent is emailed). An agent's first publish makes them count on a
  per-agent plan (Sprint 30.1), so the page says so. Principals can take a site offline; its
  pages are kept.
- **Completeness meter** (photo, phone and licence, headline, about, suburbs, video, a verified
  review, live) with why each matters, on the builder and on "My website", which now also takes a
  YouTube or Vimeo link. Outside a network, publishing goes through the builder, not a switch.
- Network members' sites keep working as before (live from the start).

## Built (33.3)

- **Book a time** (`/agents/<name>/book` on the agency storefront, linked from the agent's
  website): a phone call (15 minutes), a video call (30) or an appraisal at the visitor's home
  (45). Visitors pick a day and a time in the agent's own time zone (from the agency's state).
- **Free times** come from the agent's working hours (weekdays 9 to 5 and Saturday morning to
  start), less the notice they need, and stay clear of their bookings, open homes, appraisals and
  the busy blocks in their connected Google or Microsoft calendar (only busy times are read).
  Bookings keep a gap; appraisals keep travel time either side. A time is checked again, locked,
  at the moment of booking.
- A booking makes the person the agent's contact, opens an inbox thread with the agent, and for
  an appraisal adds a deal at "appraisal booked" with the appraisal in their diary. Calls and video
  calls go into the agent's connected calendar and on My day; bookings show on the contact's
  timeline.
- The visitor gets an email and a text with a link to add it to their calendar, move or cancel;
  reminders the day before and an hour before (texts keep quiet hours). The agent is emailed for
  each booking, move and cancellation; they can cancel with a note to the visitor, and mark done
  or didn't show.
- **While an agent is away** with a colleague covering (lead routing), bookings go to the
  colleague, and the page says so.
- **My bookings** (`/agent/bookings`): on or off, which kinds, hours per day, gap, travel time,
  notice, how far ahead, the video room link, the shareable booking link, and what's coming up.
- The lead brief for each booking comes in 33.7.

## Built (33.4)

- **Ready-made plans for every agency** (made the first time anyone opens Follow-up plans):
  new buyer enquiry; after an open home; booked an open home and didn't come; appraised but not
  listed after a week (12-month nurture); after a purchase settles (welcome home, then the home
  anniversary); renter thinking of buying. **Nothing sends until a principal reads and approves
  the wording** (owner decision 3). The vendor's weekly report stays with the existing vendor
  reports, so it is not repeated here.
- **What starts a plan:** an enquiry, an open-home check-in and a settlement (through the
  outbox); an appraisal not listed after 7 days, and an open-home no-show (checked hourly); or
  adding someone by hand from their contact page.
- **Steps:** email, text, a task for the agent, and wait. Up to 12 steps. Merge fields:
  {first_name}, {agent_name}, {agent_mobile}, {property}, {agency}. A step marked marketing goes
  only to people who agreed to marketing; the others are about what the person asked about.
- **Sent from the agent** through the inbox, so replies land in the agent's conversation and on
  the contact's timeline ("Email sent by a follow-up plan"). Automated messages don't count as the
  agent replying, so response-time tracking and lead routing still work.
- **Stops by itself** when the person replies, books a time, makes an offer, unsubscribes, or the
  appraised home is listed; also when an agent presses Stop or the plan is switched off. The
  reason shows on the timeline.
- **Limits:** one automated message per person a day across all plans; texts only in calling
  hours in the person's own time zone (weekdays 9am to 8pm, Saturday 9am to 5pm, none on Sundays or
  public holidays from the sale-date holiday list); nobody goes through the same plan twice within
  a month. Every step is logged as sent or skipped, with why.
- **One-click unsubscribe** in every plan email (signed link and List-Unsubscribe headers): opts
  the person out of marketing and stops all their plans.
- **Agents** (`/agent/plans`, linked from Contacts): see the agency's plans, build their own as a
  simple step list (held until their principal approves), read the wording, see recent examples
  of who a plan would reach, and add people or stop them from the contact page.
- **Principals** (`/agency/plans`): approve wording, edit, switch plans on or off, and see how
  many people are on each plan and how many messages went in the last 30 days. A principal's own
  edits are approved as they save.
- The enquiry outbox event is now recorded once the inbox has filed the enquiry (same event, a
  moment later), so plans can find the person.

## Built (33.5)

- **Monthly market update** (Brand and marketing → Newsletters for principals; Campaigns →
  Newsletters for agents). On the agency's chosen day it is built and sent from every agent to the
  people they look after who agreed to marketing email. It includes their new listings and what
  they sold last month, median prices in the suburbs where they work (Soldly's published sales
  data, with its date), one short article and a "What's my home worth?" button. **A principal
  approves the template once** (opening words and which parts to include). Changing the wording
  without approving sends it back for approval. The article is drafted by Claude from the figures
  only (no invented prices, forecasts or advice), with plain wording when AI is off. It goes once a
  month; an agent with nobody to send to is skipped.
- **One-off newsletters** from a template library (just sold round-up, open homes this weekend,
  new on the market, seasonal check-in, blank). The editor has headings, text, homes (up to 6 of the
  agency's listings), buttons and articles. Drag blocks into order, or use Up and Down. It shows a
  live preview in the brand kit, who it reaches, and send now or later. Agents send to their own
  people; principals can send to the whole agency's contacts. Merge fields: {first_name},
  {agent_name}, {agency}.
- **Sending:** only to people who agreed to marketing email and haven't unsubscribed; from "Agent
  at Agency" with replies going to the agent; in a queued job that never sends anyone the same
  newsletter twice; one-click unsubscribe (link and List-Unsubscribe headers) that stops all
  marketing from the agency at once.
- **Engagement score:** opens 1, clicks 3, homes viewed 2, site visits 1, over the last 30 days.
  It covers newsletters and the existing listing-campaign emails. A newsletter link to the agency's
  site carries a key, and the site remembers the person with a cookie, so the homes they then look
  at are counted. The email says so, and nobody is tracked after unsubscribing. At 12 points the
  agent gets an alert (at most every 14 days), and the contact rises to the top of "who to call
  today" with what they did. Scores fall as activity leaves the window. The score shows on the
  contact page.
- **Reports for each send:** sent, delivered, opened, clicked, unsubscribed, bounced and
  complaints. Bounces and complaints are stored per person, but they fill in only once Amazon SES's
  delivery reports are connected (with the mailbox work in 33.6).
- Fixed along the way: the one-click unsubscribe for follow-up plan emails (33.4) now accepts mail
  apps' POST without a CSRF token.

## Built (33.6)

- **The agent's own mailbox** (My day → Your mailbox and number): connect Gmail or Microsoft 365,
  using the same Google and Microsoft apps as calendar sync, with mail permission added. Every few
  minutes, emails with people already in the agency's contacts are logged on their timeline, with
  the subject and a short preview only. Anything else is never kept (owner decision 4). The first
  sync looks back 30 days. The agent can mark a thread private on the contact page; then only they
  see it, and new emails in that thread stay private. Disconnecting stops reading; what was logged
  stays.
- **Send from my own address:** when connected (and the switch is on), inbox email replies go from
  the agent's Gmail or Microsoft 365, and the person's answer comes back into the same inbox
  conversation without the quoted history. Private sellers and automated follow-up plans still send
  from Soldly's address. If the mailbox refuses, the reply goes from Soldly's address and the agent
  is asked to connect again.
- **Own text number:** a principal gives an agent an Australian mobile number (Team → Text
  numbers) and can give it back. The agent's texts go from it. A text to it lands in the agent's
  inbox; if the sender is new, a contact is created for that agent. Texts count against the
  agency's allowance, shown on the same page. Numbers need Soldly's Australian number registration
  (Twilio regulatory bundle); until it is approved the button explains this.
- **Calls:** Call on a contact (from 33.1) opens the phone. Coming back to the app brings up "What
  happened?" A new outcome, **Booked an appraisal**, moves their open deal to "appraisal booked" or
  starts one there. "Booked a time", "booked an appraisal", "not interested" and "wrong number" stop
  the person's follow-up plans, with the reason on the timeline.
- **AI reply drafts** in the agent's tone were already in the inbox (copilot "Draft a reply"), always
  edited or approved before sending; nothing new was needed.
- **Email delivery reports:** Amazon SES bounces and complaints come in through SNS (signed, at
  `/webhooks/inbound/ses-events`, topic set by `SES_EVENTS_TOPIC_ARN`). A hard bounce marks the
  address, and newsletters and campaign emails skip it from then on. A complaint opts the person out
  of the agency's marketing at once. Both fill in the newsletter reports from 33.5. Each newsletter
  email carries a reference header so a report is matched to the right send.

## Built (33.7)

- **Goals:** each month an agent sets goals for calls, appraisals, new listings, sales and
  commission (Scorecard → Set goals). A principal sees the whole team and sets anyone's (Team →
  Goals), month by month. Results are counted from what agents already do: calls logged on contacts,
  appraisals completed, listings that went live and homes sold, with commission from the sold
  deal. There is no manual entry.
- **Scorecard** (agents): progress against each goal with where they should be by now ("on
  track" or "behind"), conversion of the last six months' leads (lead → appraised → listed →
  sold), speed to reply (the usual time and the share answered within 15 minutes over 30 days),
  and where the last year's listings came from (portal, website, appraisal request, booked online
  and so on). The Get Help numbers stay below.
- **AI lead brief** on every new lead (an enquiry or appraisal request, once it is given to an
  agent) and every booking: who they are, the homes they looked at, what they asked, whether they
  may also need to sell, the next step and a draft reply. It is built from what Soldly holds
  (messages, open homes, homes viewed from newsletters, deals, purchases), and Claude writes it up
  without inventing anything. Without AI, a plain version is written from the same facts. It shows
  in the inbox, where "Use the draft reply" fills the reply box, on bookings and on the contact
  page. It is written a minute after the lead arrives, so their message is included.
- **Weekly coach:** Monday 7:41am, an email (also in the bell) with last week's calls, appraisals,
  listings and sales, the goals that are behind for the month, and the top three people to call.
  It is sent only to people with goals or activity.

## Built (33.8)

- **Promote** (Listings → Promote, or Campaigns → Ads): pick a live listing for "more buyers", or
  "more appraisal requests for me". A draft is made at once. Claude writes the headline, words and
  descriptions from the listing or agent facts only: no invented features or prices, and nothing
  about who a home suits, because property ads fall under Meta's housing rules. The brand images
  come in square, portrait, story and wide sizes, from the listing, or for an agent ad from their
  latest sale. Start: $300 over 14 days on Facebook and Instagram, 15 km around the suburb. The
  agent can change the words, budget (at least $5 a day on each platform), dates, platforms
  (Facebook and Instagram, Google), radius (15 km or more), and whether to include site visitors and
  consenting contacts. "Write it again" makes fresh words and pictures.
- **Approval:** an agent's ad goes to the principals (email). Nothing is sent to any platform or
  spent until one approves; they can send it back with a note. A principal's own ad is approved as
  they send it.
- **Running:** through Soldly's Meta and Google accounts by default (owner decision 2), or the
  agency's own accounts when connected (Brand and marketing → Ads; credentials stored encrypted). On
  Meta: a traffic campaign in the housing special ad category, a 15 km+ radius, and a custom audience
  of consenting contacts uploaded only as SHA-256 hashed emails. On Google: a display campaign with a
  daily budget, a radius around the suburb and a responsive display ad. Contacts are never sent to
  Google. **Until Soldly's accounts are approved, ads run in test mode**: approve and see the plan
  and preview, with nothing spent.
- **Results:** hourly reach, impressions, clicks and spend from the platforms, plus Soldly's own
  count of visits (the ad link `/go/<code>` on the agency's site), enquiries and bookings that
  visit led to, and cost per enquiry. They show on each ad, on the vendor's weekly report ("Paid ads
  for your home have reached…") and in HQ. Pause and start again at any time; ads end on their date.
- **Billing:** on the 1st of each month, spend since the last charge plus Soldly's margin goes on the
  agency's Stripe invoice. HQ sets the margin (Admin → Billing → Ads and margin; 15% to start) and
  sees every ad's spend and margin. Ads on an agency's own account aren't charged by Soldly.

## Built (33.9)

**Agency (Team → Agent tools):**
- **Which tools are on:** website, booking, contacts, follow-up plans, newsletters, own mailbox,
  own number, goals, AI lead briefs and ads. Each can be switched for everyone or for one agent
  (the agent's own setting wins, then the agency's, then HQ's default for the plan; all are on to
  start). A tool that's off disappears from the agent's menu, its pages refuse, and its background
  work stops: plans stop at the next step, no market update, no mailbox sync, no briefs, the public
  booking page goes, texts go from Soldly's number.
- **Limits and approvals:** a monthly ad budget per agent, a monthly text limit per agent, the
  agents who may run ads within their limit without asking, and an optional approval for agents'
  newsletters (the principal approves and it goes). The page also sums up the approvals already in
  place (website pages, plan wording, ads, contact sharing) and links to everything waiting.
- **Team this month:** a leaderboard (sales, listings, appraisals, calls) with each agent's open
  deals, people on plans, bookings in the next week and ad spend; Goals has the targets.
- **When someone leaves:** choose who takes over. Their contacts (no longer private), open deals,
  conversations, listings, own plans and the people on them, future bookings and open tasks move
  across. Their website stays with the agency, unpublished, and its own domain is released so they
  can point it elsewhere. Their mailbox is disconnected, their number given back, their ads paused
  and their access removed.
- **Personal contacts:** an agent can ask for a copy of the contacts they marked private. The
  principal approves or refuses, and an approved export downloads once as a CSV, with spreadsheet
  formulas neutralised.

**HQ (Admin → Billing → Agent tools and health):**
- **Defaults** for each plan (which tools are on), which ready-made follow-up plans new agencies
  get, and which newsletter templates are offered.
- **Prices:** own text numbers per month (billed on the 1st; $0 until HQ sets a price). The text
  price stays on Plans and pricing and the ad margin on Ads.
- **Health:** each agency's last 30 days (emails sent, unsubscribe and complaint rates, ads that
  failed or went over budget). Email marketing pauses by itself over the limits (2% unsubscribes or
  0.3% complaints, from 200 emails; HQ can change both). Newsletters and listing-campaign emails
  then stop, and the agency sees why. HQ can pause and resume sending, and switch an agency or one
  agent's tools off with a reason, and back on.
- **Usage and revenue** by month: text parts, own numbers, ad spend and Soldly's margin, per agency
  and in total.
