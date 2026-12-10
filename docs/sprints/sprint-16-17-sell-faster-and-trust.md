# Sprints 16 and 17: sell faster, reach further, prove it, stay safe

Status: **approved by the owner on 10 December 2026 ("agreed to all … complete in one or two sprints"), with the recommended decisions below; in build.**

Sprint 15 (mobile apps, super admin analytics and revenue) follows Wes's beta review as planned.
Its trust and safety work moves here, into 17.4, at the owner's request.

## Why

Soldly already matches or beats the private-sale leaders on features. Sellers judge us on three
things: selling **faster**, at the **right price**, **without risk**. Private sales are weakest on
speed: Domain's figures show Buymyplace listings averaging 153 days on market. These eight items
target that number and the trust a private seller needs.

| # | Item | Sprint |
| --- | --- | --- |
| 1 | Price and speed coach for private sellers | 16.1 |
| 2 | AI phone line for each listing | 16.2 |
| 3 | Soldly listings inside ChatGPT and Claude | 16.3 |
| 4 | Video reels and 3D walkthroughs | 16.4 |
| 5 | Contract of sale ready before listing | 17.1 |
| 6 | Published, verified results and reviews | 17.2 |
| 7 | Rentals and leasing for agencies | 17.3 |
| 8 | Scam and fake-buyer protection | 17.4 |

## What the market leaders do and where they fall short

| Item | realestate.com.au / Domain | Mantis | Buymyplace and other private-sale sites | Where they fall short |
| --- | --- | --- | --- | --- |
| 1 Coach | realAssist explains a homeowner's realEstimate valuation; Domain has agent-side AI prospecting | Agent CRM reports | Static "tips"; one price review | Nobody coaches a live private sale week by week from its own campaign data |
| 2 Phone | Agent's phone on the listing | Agent's phone | Seller's own number, or none (portals restrict private contact details) | Private sellers either expose their number or miss calls |
| 3 AI assistants | A realestate.com.au app inside ChatGPT (Feb 2026); AI search for all users | None | None | Private-sale and agency-storefront homes aren't in AI assistants at all |
| 4 Video | NextGen Now: walkthrough reels and iGUIDE 3D tours, for agents who pay for them | Video links | Video link field | Reels cost money and time; private sellers rarely have them |
| 5 Contract | Not their product | Contracts module for agents | Buymyplace partners with Lawlab for contracts | The contract is a separate purchase, so listings go up without one in states that require it first |
| 6 Results | Agent profiles with sales | Not public | Headline claims ($16k saved, 86% get their asking price) | Self-reported, not per agency, not verifiable |
| 7 Rentals | Rental listings | Full Office at $299 a month: sales and property management | Buymyplace does rentals | A sales-only system can't be an agency's main system |
| 8 Trust | Scam warnings in help pages | None in product | None in product | Private sellers face fake buyers and deposit-redirection scams with no help |

## What Soldly builds: parity plus additions

### 16.1 Price and speed coach

- **The weekly check** (Mondays at 8am in the listing's state, and on demand). For each live
  private-sale listing it compares:
  - views, saves and enquiries per week with similar Soldly listings in the suburb and price band;
  - what inspection visitors said about price ("too high", "about right", "good value");
  - offers against the price guide;
  - days on market against the suburb median;
  - the Listing Score (photo and text quality).
- **One recommendation in plain words**, with the reasons and the figures behind it:
  - **Hold**: things are on track.
  - **Review the price**: most visitors say it's too high, or offers are well under the guide.
  - **Refresh the listing**: views are low and so is the Listing Score.
  - **Add inspections**: lots of views and enquiries, but few inspection bookings.
  - **Get help**: 35+ days with no offers. This links to Get Help.
- **Rules make the decision and write the words.** No AI is involved, and every figure comes from Soldly.
- **The coach never names a price to advertise.** It shows what buyers said and how similar homes
  sold. The seller decides, and any new price must still meet the state's underquoting rules
  (Sprint 7).
- **Stale-listing alert** at day 21 if enquiries are falling and there are no offers. Again at day 35.
- **Seller dashboard card** with the latest check and a 6-week trend.
- **Email**, with the in-app copy in the notification bell.
- Agencies see the same check on their own listings (an addition: Mantis and REA only report).

### 16.2 AI phone line

- **A phone number for each listing.** On packages that include it, the listing gets its own
  Australian number. On other packages it shares the Soldly number, with the listing's 4-digit
  code shown on the listing. The number replaces the seller's on Soldly and on the portals, so the
  seller's own number stays private.
- **An AI voice answers.** The AI voice is Twilio speech recognition with an Australian English
  neural voice, turn by turn. It answers from the listing's details only, with the same guard rails
  as the buyer assistant: no price negotiation, no legal or finance answers. It books open homes
  and asks for a private inspection.
- **Hot buyers go to the seller.** A buyer who wants to make an offer, or who asks for a person,
  is texted to the seller straight away. During the seller's chosen hours the call can be put
  through, with both numbers masked.
- **Every call shows in the inbox** as a conversation with a transcript. Calls are not recorded;
  the caller is told at the start that an automated assistant is answering.
- **Agency listings use the same line,** answered as the agency and handed to the listing agent.
- **Usage and limits:**
  - each call counts against the listing's call minutes;
  - the line is switched off when the listing is withdrawn or sold;
  - after that, callers hear "This home has sold" and the agency's number if there is one.

### 16.3 Soldly in ChatGPT and Claude

- **A public MCP server** at `/mcp` (Streamable HTTP, the protocol both ChatGPT apps and Claude
  connectors use), with read-only tools:
  - `search_homes`: suburb, price, bedrooms, features, sale or rent, in plain words or filters;
  - `get_home`: the details, photos, inspection times and price guide as shown on the listing;
  - `inspection_times`.
- **One action tool, `send_enquiry`.** The buyer's message goes to the seller's inbox. It is only
  sent after the assistant shows the buyer exactly what will be sent and they confirm. Rate-limited.
- **Only what's public is returned:** live listings with their public fields. Private sellers'
  homes and agency storefront homes are included, which is our edge over portal-only apps.
- **Results link back** to the Soldly listing page, with a referral tag so enquiries are credited.
- **Admin settings** to switch it on and off, and a page showing usage.
- **Submission** to the OpenAI app directory and the Anthropic connector directory is a business
  step after launch.

### 16.4 Reels and 3D walkthroughs

- **An automatic vertical reel** (1080×1920, 20 to 30 seconds) from the listing's photos:
  - slow pan and zoom on each photo;
  - captions with the headline, beds, baths and cars, the price guide and the next open home;
  - the agency's brand colours and logo, or Soldly's for private sellers;
  - no music, to avoid licensing.
- **Built with ffmpeg in a queued job** and remade when the photos or price change. It can be
  downloaded for Instagram, TikTok and Facebook, and is shown on the listing page.
- **3D tours:** iGUIDE and Matterport links are checked and embedded on the listing page. They
  are sent to the portals in the REAXML feed's virtual tour field.
- **Video walkthroughs** uploaded by the seller or agent get a cover image and captions.

### 17.1 Contract of sale before listing

- **Already built (Sprint 8):** in states where the contract must exist before advertising (NSW,
  ACT), the listing can't go live until the contract is attached.
- **New: a fixed-price contract bundle** at checkout, as an add-on per state, priced by the super
  admin. Buying it orders the contract from Soldly's partner conveyancing firm. The firm gets a
  secure link with the property details and the seller's ID. It uploads the contract and documents
  straight into the seller's document vault, and those count as the compliance items. The seller
  sees the progress: ordered, in progress, ready.
- **The listing goes to the portals the moment the contract is ready,** with no extra step.
- **In other states,** the bundle prepares the contract and vendor statement in time for buyers
  (for example the Section 32 in Victoria).
- **The partner firm** is chosen by the owner: Wes Gelong to start, editable in admin. The bundle
  shows as "available soon" until the partner has an email address for the secure link.

**17.1 detail (written at the start of the sub-sprint):**

| | Market | Soldly |
| --- | --- | --- |
| Buymyplace | Lawlab contract sold separately; listing can go live without it | Bundle at checkout, priced per state |
| Mantis | Contracts module for agents to fill in | The partner firm prepares it; the seller does nothing legal |
| Gap | Nobody ties the contract to going live | A listing the reviewer has approved waits only for the contract, then goes live by itself |

- Bundle contents by state: NSW contract with prescribed documents; ACT draft contract and building
  enquiry documents; VIC Section 32 and contract; QLD Form 2, certificates and contract; SA Form 1
  and contract; WA Offer and Acceptance; TAS and NT contract.
- Steps: paid → the seller confirms the owners' names and title reference → the partner gets a
  private link (plus an emailed code) → in progress → each document is uploaded into the vault and
  ticks its checklist item → ready when every item in the bundle is in. Due in 5 business days.
- The reviewer can approve a listing that is only waiting for the bundle: it goes live, with its
  portals, the moment the last document arrives.

### 17.2 Published, verified results

- **Results pages** for Soldly (`/results`) and for each agency storefront, built only from sales
  recorded in Soldly. They show the median days on market, the sale price against the first price
  guide, the share of homes sold within their expected time, and commission saved (for private
  sales, against a typical 2.2% commission plus marketing).
- **Results are only shown once there are 5 sales.** Each figure says how many sales it's based
  on and the period.
- **Verified reviews:** after settlement, the seller (and the buyer, optionally) is asked to
  review. Each review is marked "Verified sale" and the agency can reply.
- **No hidden reviews:** any review with a complaint stays up. Only reviews that break the rules
  are removed, by moderation.
- **Results appear on the listing pages and the storefront,** and in the search-engine data on
  the page (schema.org).

**17.2 detail (written at the start of the sub-sprint):**

| | Market | Soldly |
| --- | --- | --- |
| realestate.com.au / Domain | Agent profiles list sales and ratings | Every figure is worked out from sales recorded in Soldly, per agency |
| Buymyplace, Purplebricks-style sites | Headline claims, not per period, not checkable | Shown only from 5 sales, each figure with its count and period |
| Review sites | Anyone can review; agencies chase good ones | Only the seller and buyer of a settled sale are asked, and complaints stay up |

- Figures (last 12 months, unconditional or settled sales, no rentals): median days from first live
  to unconditional; median sale price as a share of the first price guide (kept when a listing first
  goes live); share sold within 60 days; for private sales, the saving against 2.2% commission plus
  $4,000 marketing, less what was paid to Soldly. All four are platform settings.
- Reviews: asked the day after settlement, reminded once after 7 days, by private link (no account).
  First name and initial shown. The agency (or Soldly for private sales) can reply and report; a
  moderator keeps or removes with the rule it breaks; every step is audit-logged.
- Shown on `/results` (with schema.org AggregateRating), in the storefront menu once there's
  something to show, and as a small box on each listing page.

### 17.3 Rentals and leasing

- **Rental listings** in the studio and on the portals. The rental fields already exist, and the
  REAXML rental export is checked.
- **Rental inspections** use the open home tools.
- **An online rental application:**
  - applicants, occupants and pets;
  - employment and income;
  - rental history;
  - ID check, using the buyer verification from Sprint 7;
  - document upload.

  The application is saved once and can be reused for other homes. Application documents are
  deleted 90 days after the decision.
- **Shortlist and compare** for the agent or landlord: income-to-rent ratio, references and
  verified ID.
- **Approve or decline** with a message. Declined applicants are told politely and don't see the
  reasons.
- **Hand-off** of the approved tenancy to PropertyMe or Console Cloud, so property management
  stays in the agency's tool. The connectors are built against the providers' documentation and
  show as "available soon" until partner access is granted.
- **Private landlords** can lease their own home, with the same tools as private sellers.

**17.3 detail (written at the start of the sub-sprint):**

| | Market | Soldly |
| --- | --- | --- |
| 2Apply, Snug, Ignite | Free reusable renter profiles, run outside the agency's sales system; documents kept indefinitely | Built into the listing page, with the renter's ID check reused from buying, and documents deleted 90 days after a decision |
| realestate.com.au Ignite | Agents only | Private landlords too |
| Mantis | No rentals | Rental listings, applications and (17.4) hand-off to property management |

- Start a rental listing: agencies from Listings, private landlords from their home page (or any
  signed-in person). It opens in the studio as a draft; REAXML sends it as `<rental>` with rent
  and bond.
- Renters sign in with a code emailed to them (no password), save household, pets, work, income,
  rental history and documents once, verify their ID (result only, shared with buyer checks for 12
  months) and apply with a move-in date, lease length and offered rent.
- Documents are encrypted. Removing one from the saved list keeps it only while an open application
  uses it; withdrawn or decided applications' documents are deleted 90 days later
  (`soldly:rentals:purge`).
- The landlord or agency gets an email and sees each application: household, pets, income against
  rent, work, history, ID status and documents (each viewing is audit-logged). Shortlisting,
  comparing, decisions and hand-off follow in 17.4.

**17.4 detail (written at the start of the sub-sprint):**

- Shortlist, then compare side by side (the shortlist, or all open applications): income against
  rent, ID, references, people, pets, move-in, lease, rent offered, documents.
- Approve with a message to the applicant; optionally mark the home leased (it comes off the
  portals) and let the other applicants know. Decline keeps a private note; applicants only ever get
  a kind, general message. Decisions are audit-logged and start the 90-day document deletion.
- Hand-off of the approved tenancy (agency listings): PropertyMe and Console Cloud through one
  connector (OAuth client credentials, tenant contact, then the tenancy). Both APIs are open to
  integration partners only, so each shows "available soon" until Soldly's credentials are set
  (`config/tenancy.php`); the endpoint paths are confirmed when access is granted. A tenancy summary
  (CSV, spreadsheet-formula safe) can always be downloaded for any other system.

### 17.4 Scam and fake-buyer protection

- **A risk score for each buyer contact,** from these signals:
  - disposable email domains and VOIP or virtual numbers;
  - many offers across distant suburbs in a short time;
  - ID verification failed or a name mismatch;
  - messages copied across listings.

  Sellers see a plain warning, never a hidden block.
- **Deposit-redirection protection:**
  - bank details (BSB and account numbers, PayID) typed into a Soldly message are detected. The
    sender is warned before sending, and the recipient sees a banner: "Never pay a deposit to
    bank details sent in a message. Call your conveyancer on a number you already know."
  - Soldly never asks for bank details (Sprint 8).
- **Duplicate listing detection:** the same address listed twice, by different sellers or
  agencies, goes to admin review.
- **A report button** on listings, messages and profiles.
- **An admin trust queue** with the evidence, and actions: warn, suspend or remove. Every action
  is audit-logged.
- **Scam advice** in the seller and buyer help pages.

**17.5 detail (written at the start of the sub-sprint):**

| | Market | Soldly |
| --- | --- | --- |
| realestate.com.au / Domain | Scam warnings in help pages; listings moderated by agents' own systems | Warnings where the seller is working: the inbox and the offer room |
| Banks (scam-check prompts) | Warn at payment time, too late for a redirected deposit | Warn when bank details are typed into a message, and show the reader a banner |
| Buymyplace and other private-sale sites | No buyer checks | Signals shared across Soldly by email and mobile (hashed), like ID checks |

- Signals (kept 90 days): throwaway email domains (`config/trust.php`), 05 internet numbers,
  overseas numbers, offers on 3+ homes over 150 km apart in a week, a failed ID check (buying or
  renting), the same 40+ character message sent about 3+ homes in a week. A current verified ID
  outweighs the email and number signals. Levels: low, medium, high, with the plain reasons.
- Bank details (BSB with account, labelled account numbers, PayID, IBAN/SWIFT) in any message get
  the banner; senders in the inbox must tick "I'm sure" first (checked on the server too).
- Duplicate listings: same normalised address and type, live or waiting, different seller or
  agency, checked on submission and hourly (`soldly:trust:duplicates`); the trust team sees them
  and can mark "not a duplicate", which isn't raised again. Full actions come in 17.6.

**17.6 detail (written at the start of the sub-sprint):**

| | Market | Soldly |
| --- | --- | --- |
| realestate.com.au / Domain | "Report listing" form; no word back, and no reports on messages | Report on listings, messages, agent profiles and agency storefronts; the person reported is told why when the team acts |
| Mantis / Buymyplace | Contact form only | A trust queue with the evidence captured at the time of the report |
| Rex, VaultRE, AgentBox (CRMs) | Nothing for scam reports from the public | Paused agents and storefronts come off the public site straight away |

- **Report button:** on every property page, each agent on "Our team", the agency's storefront
  footer, and every message received in the inbox (seller, agent and agency). Reasons: scam, not
  real, wrong details, offensive, harassment, other. Guests give an email; at most 10 reports a
  day per person; a message can be reported once by each person.
- **Evidence** is copied when the report is made (listing address, status and seller; the
  message text and the sender's warnings; the agent's or agency's name and licence; how many
  reports there are), so it survives later edits.
- **Trust queue** (`/admin/trust`): dismiss, warn, pause or remove, with a note (required except
  to dismiss) that is kept and sent in the email. Listings are withdrawn (pause) or archived
  (remove); messages are hidden and the conversation marked spam; agents come off the storefront;
  agencies' storefronts are paused. Duplicate reports ask which listing is the problem. Other open
  reports about the same thing close with the decision. Everything is audit-logged.
- **Scam advice:** a "Staying safe from scams" page on every storefront (linked in the footer),
  and a question in the platform help.

## Decisions (recommended options, approved on 10 December 2026)

1. The coach uses rules only, with no AI. It never suggests an advertised price.
2. The phone line: a dedicated number on paid packages, and a shared number plus listing code
   otherwise. There is no call recording, and transcripts go to the inbox.
3. The MCP server is public and read-only, plus a confirmed enquiry tool.
4. Reels have no music, are made with ffmpeg on our servers, and 3D tours come through iGUIDE and
   Matterport links.
5. The contract bundle has one national partner conveyancing firm, chosen by the owner, and fixed
   prices per state.
6. Results need at least 5 sales, and only reviews of verified sales are shown.
7. Rentals cover leasing only, and property management is handed off to PropertyMe or Console.
8. Trust tools warn and explain, never silently block. Admins act from a queue.

## Data and design

- `listing_coach_checks`: listing, week, recommendation, reasons (JSON), figures (JSON), sent_at.
- `listing_phone_lines`: listing, number, kind (dedicated or shared), code, status, seconds_used.
  The calls themselves go in the existing conversations and messages, with channel `voice`.
- `mcp_requests`: tool, anonymous client, result count, created_at, for usage only. No query text
  is kept.
- `listing_reels`: listing, status, path, made_from (hash of photos and price), error.
- `contract_orders`: listing, state, price, partner, status, token, due_at, timestamps.
- `seller_reviews`: sale, reviewer, rating, text, reply, status. Results are computed and cached.
- `rental_applications`, `rental_applicants`, `rental_application_documents`, and
  `tenancy_handoffs` (provider, status, remote_id).
- `trust_signals` and `trust_reports`, plus `contacts.risk_level`.

## Sub-sprints and branches

| Sub-sprint | Branch |
| --- | --- |
| 16.1 | `sprint-16.1-price-coach` |
| 16.2 | `sprint-16.2-phone-line` |
| 16.3 | `sprint-16.3-ai-assistants` |
| 16.4 | `sprint-16.4-reels-tours` |
| 17.1 | `sprint-17.1-contract-bundle` |
| 17.2 | `sprint-17.2-results-reviews` |
| 17.3 | `sprint-17.3-rental-applications` (rental listings, inspections, reusable applications, private landlords) |
| 17.4 | `sprint-17.4-tenant-selection` (shortlist, approve or decline, 90-day deletion, PropertyMe and Console hand-off) |
| 17.5 | `sprint-17.5-scam-detection` (risk warnings, bank-detail detector, duplicate listings) |
| 17.6 | `sprint-17.6-trust-queue` (report button, admin trust queue, scam advice) |

Approved on 10 December 2026: Sprint 17 is split into these six sub-sprints. The contract
partner firm starts as **Wes Gelong** (name editable by the super admin, with its email address).

## Sprint 16 completion record

| Sub-sprint | PR | What shipped |
| --- | --- | --- |
| 16.1 | #97 | Weekly price and speed coach (rules only, never an advertised price), stale alerts at days 21 and 35, coach card and pipeline column |
| 16.2 | #98 | AI phone line per listing (own number or shared number plus code), open-home booking, handover by SMS and call transfer in the seller's hours, transcripts in the inbox, numbers sent to portals |
| 16.3 | #99 | Public MCP server at `/mcp` for ChatGPT and Claude: search, home details, open homes, and enquiries sent only after the buyer confirms; admin switch and usage page. Also fixed the business-hours loop behind the CI hangs |
| 16.4 | #100 | Automatic 1080 × 1920 reels with ffmpeg (captions, brand end card, no music), shown on the listing page and downloadable; iGUIDE and Matterport tours embedded and sent to portals; walkthrough videos with a cover and captions, loaded only on play |

Before launch: install ffmpeg on the app servers (in the deploy notes), list the MCP server in the
OpenAI app directory and the Anthropic connector directory, and buy the Twilio AU regulatory bundle
for dedicated phone numbers.

## Sprint 17 completion record

| Sub-sprint | PR | What shipped |
| --- | --- | --- |
| 17.1 | #101 | Fixed-price contract of sale add-on; the partner firm (Wes Gelong, editable) uploads to the vault; the listing waits for the contract before going live |
| 17.2 | #102 | Results pages with verified figures (from 5 sales), verified reviews from buyers and sellers, agency replies, reporting and moderation |
| 17.3 | #103 | Rental listings (agencies and private landlords) and one reusable online application with ID check and documents |
| 17.4 | #104 | Shortlist, compare, approve or decline, 90-day deletion, and hand-off to PropertyMe or Console |
| 17.5 | #105 | Buyer risk warnings, bank-details banner and send check, duplicate listing detection |
| 17.6 | #106 | Report button, trust queue with evidence and actions, scam advice page and help |

## Acceptance checklist

- [x] Each live private sale gets a weekly check with one plain recommendation, its reasons and
      figures, a stale alert at days 21 and 35, and never a suggested advertised price
- [x] Each listing can have a phone line that answers from the listing, books inspections, passes
      hot buyers on, keeps the seller's number private and logs a transcript in the inbox
- [x] ChatGPT and Claude can search and open Soldly listings through `/mcp`, and send an enquiry
      only after the buyer confirms
- [x] Every listing with photos gets a branded vertical reel. iGUIDE and Matterport tours show on
      the listing and go to the portals
- [x] A seller can buy a fixed-price contract at checkout. The partner uploads it to the vault,
      and the listing goes live when it's in
- [x] Results pages show verified figures (only once there are 5 sales), and verified reviews with
      agency replies
- [x] Agencies can list rentals, take reusable online applications, shortlist, approve, and hand off
      to PropertyMe or Console
- [x] Risky buyers and bank details in messages are flagged with plain warnings, duplicates and
      reports reach an admin queue, and every action is logged
- [x] Tests for every item, with Twilio, AI, ffmpeg and partners faked; WCAG 2.2 AA; CI green;
      each sub-sprint merged before the next

## Before launch

- Twilio: an Australian regulatory bundle for local numbers, the voice webhook URLs, and a call
  minutes budget per package.
- Choose and sign the partner conveyancing firm, and set the contract prices per state.
- Partner access for PropertyMe and Console Cloud.
- Submit to the OpenAI app directory and the Anthropic connector directory.
- Lawyer review of the results claims ("commission saved"), the review rules and the scam wording.
- ffmpeg on the app servers (already in the demo server notes).

## Sources

- realestate.com.au realAssist: onlinemarketplaces.com, "REA Group partners with OpenAI…" (2026)
- realestate.com.au app for ChatGPT: itbrief.com.au, 12 February 2026
- realestate.com.au NextGen Now: ecommercenews.com.au, August 2026
- Buymyplace figures and Lawlab partnership: buymyplace.com.au/sell, /why-choose-us, /help
- Buymyplace on portal contact rules: Trustpilot reply, March 2026
- Buymyplace average days on market: domain.com.au agency profile
- MantisProperty plans: mantisproperty.com.au
