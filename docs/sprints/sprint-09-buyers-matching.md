# Sprint 9: Buyers and matching

Status: **complete.** Approved 9 December 2026 with all ten recommendations; built in 9.1 to 9.5 (PRs #65 to #69).
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 9 (buyer accounts, saved searches, instant
alerts, matching v1 with rules and scoring, buyer dashboard (mockup 05), buyer-wanted briefs).

Builds on:
- Sprint 1:
  - buyer alerts (saved searches with suburbs, types, price and bedrooms, confirmed by email);
  - the matched-buyer count with its threshold of 3;
  - suburb pages.
- Sprint 4: storefront search and listing pages.
- Sprint 5: listing changes in the outbox.
- Sprint 6: contacts, verified mobiles, inspections and the inbox.
- Sprint 7:
  - offers with private buyer links;
  - ID verification through ConnectID or a document check;
  - finance badges, which Sprint 7 promised to carry across devices "in Sprint 9 buyer accounts".
- Sprint 8: disclosure links, signing links and the sale tracker, all by private link today.

A gap found while writing this spec: **Sprint 1 alerts are saved and confirmed, but no alert emails
are sent yet** (nothing listens for new listings). Buyers who signed up are waiting. Sending them is
the first job of 9.2.

## Goal

Buyers have one account that holds everything:
- their searches and saved homes;
- every offer, inspection, document and signature from Sprint 6 to 8, on any device.

They hear about a matching home within minutes of it going live, with a plain reason why it
matches. They can say what they want in a brief, without giving their contact details to anyone.

Sellers and agencies see real demand: how many buyers match their home, how closely and from where.
With the buyer's permission, they can put a home in front of the buyers it suits, before or after it
goes live.

## What the requirement needs

From the scope (sections 6 Buyers, 10 Matching, 11 AI, 16 Security and privacy) and the backlog:

1. **Buyer accounts:**
   - sign in without a password to remember;
   - one place for searches, saved homes, offers, inspections, documents and signatures;
   - a reusable "ready to buy" profile (ID, finance, conveyancer).
2. **Saved searches and instant alerts:**
   - richer criteria;
   - instant, daily or weekly alerts;
   - alerts for saved homes (price change, inspection added, under offer, sold).
3. **Matching v1:**
   - rules plus a score for every listing and saved search, with reasons;
   - the score replaces the Sprint 1 counter;
   - it ranks alerts and powers demand figures for sellers and agencies.
4. **Buyer dashboard (mockup 05):** new matches, saved homes, inspections, offers and the next thing
   to do.
5. **Buyer-wanted briefs:**
   - buyers (or their buyer's agent) describe what they want;
   - sellers and agents in those areas see the demand and can reply with a home, through Soldly.
6. **Demand for sellers and agencies:** real, privacy-safe numbers on the estimate, the seller
   dashboard, the listing and the suburb pages.

## The rules this follows

- **Spam Act 2003:** alert and invitation emails need the buyer's consent (Sprint 1 records it),
  identify Soldly, and carry a working unsubscribe link that is honoured promptly. Each search's
  frequency, including off, is set from the email and the account.
- **Privacy Act, APP 1.7 to 1.9 (from 10 December 2026):** APP entities must say in their privacy
  policy when a computer program makes or informs decisions that could significantly affect people.
  Ranking alerts and choosing which buyers see a pre-market home is unlikely to reach that bar. Even
  so, the regulator advises a cautious approach. Soldly will publish a plain section on how
  matching works, the kinds of information it uses, and that no decision about a person is made by
  it (decision 4).
- **Anti-discrimination and fairness:** matching uses only what a buyer asked for and what they did
  on Soldly. It never uses age, gender, background, nationality or similar attributes. Sellers
  never see who a buyer is until the buyer replies.
- **Real estate advertising:** a pre-market preview is still offering a property for sale, so the
  Sprint 8 gates apply. NSW needs the contract, and the ACT the required documents, before any
  preview goes out.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Agents set buyer preferences on contacts and use the Buyer Match System; automated property alerts; "hot" and "warm" buyers flagged automatically; workflows when a contact becomes a hot buyer. | Agent-entered and agent-only. Buyers can't keep their own search; private sellers see no demand; no reasons for a match; no briefs. |
| **Rex, VaultRE, AgentBox** | Buyer requirements on contacts, automatic match emails, enquiry pipelines. | Same as Mantis: matches only the agency's own database, kept up to date by agents. |
| **realestate.com.au, Domain** | Saved searches with email and app alerts; Domain off-market alerts; realestate.com.au sells buyer "lead enrichment" (a readiness score and search history) to premium agents. | Demand data is sold to agents, not shown to sellers. Private sellers can't reach the buyers looking. Alerts on some searches are daily or weekly. |
| **Homely** | Instant alerts by email and push within minutes of listing. | Speed only: no match reasons, no seller-side demand, no briefs. |
| **Listing Loop, Property Whispers, The Quiet List** | Off-market matching: buyers register criteria and are alerted to matching off-market homes; Property Whispers swaps contact details on a match; The Quiet List is agent-only. | Contact details swapped automatically, or agent-only access. No link to the on-market search or to offers and settlement. |
| **Buyer's agents (Propertybuyer and others)** | Send a client's brief to thousands of agents to hear about homes before they list. | Paid, manual and email-based; a private seller never sees the brief. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 9.1 Buyer accounts

- **P** Sign in with an emailed code or link: no password to remember, and an optional password
  later. Existing alert sign-ups (Sprint 1 made accounts with random passwords) simply sign in.
- **A** Claim your history: once a buyer's email (and, where used, mobile) is verified, their past
  items attach to the account:
  - offers (Sprint 7), inspection bookings (Sprint 6) and enquiries;
  - disclosure links (Sprint 8), signing requests and sale trackers.

  Private links keep working, so nothing breaks for buyers who never sign in.
- **A** Ready-to-buy profile:
  - ID verified (Sprint 7, reused);
  - finance badge (Sprint 7, reused while it is current);
  - conveyancer's name and email;
  - a verified mobile.

  Filled once, it fills every offer form. Sellers see only the badges, exactly as in Sprint 7.
- **P** Privacy controls in one place:
  - download my data;
  - delete my account;
  - stop all emails;
  - "let sellers and agents send me matching homes" (off by default, decision 5).

### 9.2 Saved searches and alerts

- **P** Richer searches:
  - several suburbs, or a radius around a suburb;
  - property types, price range, bedrooms, bathrooms, car spaces and land size;
  - must-have features (pool, study, garage and so on);
  - sale method;
  - "private sales only";
  - keywords.

  A buyer can name a search and keep several.
- **P** Save a search from any storefront's results page. Saving needs an account; one is created
  by email code on the spot.
- **A** Instant alerts that actually go out:
  - **When:** a new listing (or one back on the market) goes live; matched through the outbox;
    emailed within minutes, or bundled into a daily or weekly digest if the buyer prefers.
  - **What each alert shows:** the match reasons in plain words, for example "3 bed in Manly,
    within your budget, has a pool".
  - **Order:** in a digest, the strongest match comes first.
- **A** Web push (installable web app) for instant alerts on phones without a native app (decision
  3). Push uses standard VAPID with keys written in-house, like the Sprint 7 crypto.
- **P** Saved homes, with alerts when one:
  - changes price;
  - adds an inspection;
  - goes under offer, sells, or comes back on the market.
- **P** One-click unsubscribe per search, and from everything; the frequency can be changed from
  the email.
- **A** Search hygiene: a search that hasn't been opened or clicked for 12 months asks whether to
  keep going; with no answer it stops (decision 10).

### 9.3 Matching v1 and demand

- **A** One score from 0 to 100 for every live listing against every live search. It is made from:
  - **location:** the chosen suburb, or distance for nearby suburbs and radius searches;
  - **price fit:** inside the range, or just outside;
  - **property type;**
  - **beds, baths, cars and land:** at least what was asked;
  - **must-have features** and keywords;
  - **signals from the buyer's own activity:** homes they saved, inspected or offered on.

  Hard rules (wrong state, far outside the price range, a missing must-have) exclude a listing
  rather than lowering its score. Every score keeps its reasons. Weights live in config, so
  tuning them is a change and a test.
- **A** The scored engine replaces the Sprint 1 counter everywhere, keeping its privacy threshold
  (fewer than 3 is never shown as a number). Demand shows:
  - on the free estimate;
  - on the seller dashboard and the listing studio, by strength: "14 buyers match closely, 22
    more partly";
  - on the agency listing and the suburb pages;
  - against the asking price: "6 more buyers match if the price guide starts at $1.2m".
- **A** Invite matched buyers (decision 6): Plus and Assisted sellers and Pro and Network agencies
  can send their listing to buyers who opted in to hearing from sellers. Who receives it:
  - only buyers whose score is at least 70;
  - at most 3 invitations a week per buyer, across all senders.

  The buyer gets it from Soldly, without the seller learning who they are, and replies if they
  want to.
- **A** Pre-market preview (decision 8): before going live, a seller or agency can show the home
  ("coming soon") to opted-in matched buyers. The rules:
  - the Sprint 8 gates apply first;
  - previews aren't sent to the portals;
  - interest goes to the inbox.

  It tests the price on real buyers without days-on-market counting.
- **P** Agencies see a demand view across their area: matched buyers by suburb and price band, at
  the same privacy threshold. This is for prospecting, never for identities.

### 9.4 Buyer dashboard (mockup 05)

- **P** One screen on a phone, showing:
  - **new matches**, with scores and reasons;
  - **saved homes**, with what changed;
  - **upcoming inspections**, with add-to-calendar;
  - **offers and where each stands;**
  - **documents to confirm** and **contracts to sign;**
  - **steps to settlement** for any home they're buying.
- **A** "Your next step" at the top, for example:
  - "Confirm the Form 2 for 12 Harbour St before signing";
  - "Your pre-approval expires in 9 days";
  - "Inspection tomorrow at 10:15".
- **P** Search homes inside the account, with the same filters as saved searches.
- **A** The ready-to-buy profile shown as a checklist with what each item gets them, for example
  "Sellers see 'ID verified' on your offers".

### 9.5 Buyer-wanted briefs

- **A** A buyer (or a licensed buyer's agent for a client, decision 7) describes what they want.
  The brief covers:
  - **what:** areas, property type, size and must-haves;
  - **money:** budget, and finance status (from the finance badge if they have one);
  - **when:** timing, for example "ready now" or "within 3 months";
  - **a short note.**

  Posting needs a verified mobile. Briefs are anonymous and expire after 90 days unless renewed.
- **A** Sellers and agents in those areas see the briefs that fit, as cards with no names or
  contact details: "Family looking for a 4-bed in Manly or Balgowlah, up to $2.4m, pre-approved,
  ready now".
- **A** Replying is through Soldly only:
  - a seller or agent replies with a listing, a pre-market preview or a short description of an
    off-market home;
  - the buyer sees the reply in their account and decides whether to reveal themselves;
  - each reply is counted against the sender, limited, and can be reported.
- **A** Briefs feed demand: suburb pages and estimates count them alongside saved searches,
  de-duplicated by buyer.
- **P** Moderation:
  - briefs and replies are checked automatically for phone numbers, emails and links (the Sprint 3
    wording checks);
  - reported items go to the Soldly team;
  - senders who reply to many briefs with homes that don't fit are slowed down.

## Data and design

- `users`: buyers are users with the buyer area. A sign-in code table (hashed, 10 minutes, five
  tries) sits beside the existing password sign-in.
- `buyer_searches` (extended from Sprint 1):
  - name, frequency (instant, daily, weekly, off), channels (email, push);
  - bathrooms, car spaces, land size, features, keywords, sale methods, private sales only;
  - radius in km; last opened and last sent; a 12-month prompt.
- `buyer_profiles`:
  - user, verified mobile;
  - the conveyancer's name and email;
  - open to contact (default no);
  - links to the Sprint 7 buyer verification and finance proofs (by the existing keyed hashes).
- `buyer_links`: which contacts, offers, inspection bookings, disclosure links and signers belong to
  which user (claimed by verified email or mobile).
- `saved_homes`: user, listing, note, notify, last seen price and status.
- `match_scores`: listing, buyer search, score, reasons (JSON) and computed time. Refreshed through
  the outbox when a listing or a search changes, and pruned when either ends.
- `alert_deliveries`: search, listing, score, channel; sent, opened and clicked. One per search and
  listing, so nobody is alerted twice.
- `push_subscriptions`: user, endpoint, keys, device label and last used.
- `buyer_invitations`: listing, buyer search (never shown to the sender), sender, kind (invite or
  preview), status (sent, opened, replied).
- `buyer_briefs`: user, posted as (buyer or buyer's agent with a licence), criteria (JSON), budget,
  finance status, timing, note, status, expiry.
- `brief_replies`: brief, sender (user and agency), listing or preview or text, status (sent, seen,
  buyer replied, reported).
- Outbox:
  - **events:** `buyer.search_saved`, `match.computed`, `alert.sent`, `invitation.sent`,
    `brief.posted`, `brief.replied`;
  - **new consumers:** a matching consumer (for listing events) and an alerts consumer.
- Security and privacy:
  - sellers and agents never see a buyer's identity until the buyer replies;
  - counts under 3 are never shown;
  - every invitation and reply is in the audit log;
  - alert and invitation emails carry one-click unsubscribe.
- AI (Amazon Bedrock, Sydney): turns a buyer's free-text note ("walk to the beach, quiet street")
  into search criteria for them to check, and writes the plain match reasons. Neither sees anything
  but the buyer's own search and the listing.

## Decisions needed from the owner

1. **Sign-in:** an emailed code or link, with an optional password. Google and Apple sign-in come
   later. **Recommendation:** yes.
2. **Claiming history:** past offers, inspections, enquiries, documents and signing requests attach
   to the account when the email or mobile matches and has been verified; private links keep
   working. **Recommendation:** yes.
3. **Alert channels:** instant email, plus web push from the installable web app. Daily and weekly
   digests on request. No SMS for alerts (cost and spam risk). Native apps come later.
   **Recommendation:** yes.
4. **Matching inputs and transparency:** only the buyer's own criteria and their activity on Soldly.
   No protected attributes and no bought data. Publish a plain "How matching works" section in the
   privacy policy for APP 1.7, and have the lawyer confirm it. **Recommendation:** yes.
5. **Buyer visibility:** anonymous by default. Buyers opt in to "let sellers and agents send me
   matching homes"; even then their details are revealed only when they reply.
   **Recommendation:** yes.
6. **Inviting matched buyers:**
   - who can send: Plus and Assisted sellers and Pro and Network agencies;
   - who receives: only opted-in buyers with a score of at least 70;
   - at most 3 invitations a week per buyer across all senders.

   Essentials sellers and Starter agencies see counts only, with an upgrade prompt.
   **Recommendation:** yes.
7. **Who can post briefs:**
   - buyers with a verified mobile;
   - licensed buyer's agents, with their licence checked like agencies' in Sprint 2.

   Who can reply: any seller with a listing or estimate in the area, and Pro and Network agencies.
   Briefs last 90 days. **Recommendation:** yes.
8. **Pre-market previews:**
   - who: Plus and Assisted sellers and Pro and Network agencies;
   - only to opted-in matched buyers, after the Sprint 8 gates;
   - not sent to portals; capped at 30 buyers per listing per week.

   **Recommendation:** yes.
9. **Demand numbers:** counts only, at 3 or more, never identities. Shown on the estimate, the
   seller dashboard, the listing, agency demand views and suburb pages, de-duplicated across
   searches and briefs. **Recommendation:** yes.
10. **Keeping buyer data:**
    - searches not opened for 12 months are stopped after a reminder;
    - alert and invitation logs are kept 2 years;
    - expired briefs are deleted 6 months after expiry;
    - deleting an account removes searches, saved homes and briefs at once (offers and sale records
      stay with the seller's records, as Sprint 7 and 8 set).

    **Recommendation:** yes.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 9.1 | `sprint-9.1-buyer-accounts` | Sign-in codes, buyer area shell, claiming history, ready-to-buy profile filling offer forms, privacy controls; this spec |
| 9.2 | `sprint-9.2-alerts` | Extended searches, save from search results, alerts consumer with instant and digest sending, saved homes and their alerts, web push, unsubscribe and frequency links, 12-month hygiene |
| 9.3 | `sprint-9.3-matching` | Scoring engine with reasons and config weights, match refresh through the outbox, scored counts replacing the Sprint 1 counter, demand on estimate, dashboard, studio, agency and suburb pages, price-guide hint, invitations, pre-market previews |
| 9.4 | `sprint-9.4-buyer-dashboard` | Mockup 05 dashboard, next step, search inside the account, readiness checklist, add-to-calendar |
| 9.5 | `sprint-9.5-briefs` | Briefs (buyers and licensed buyer's agents), brief cards for sellers and agents, replies through Soldly, moderation and limits, briefs in demand counts; verification against this spec and the completion record |

## Also tidied in this sprint

- The seller menu's "Documents" and "Compliance" placeholders point to the Sprint 8 Legal and
  documents page for the seller's listing.
- The privacy policy page gains a "How matching works" section (decision 4).

## Out of scope (later sprints)

- Native iPhone and Android apps (web push and the installable web app instead).
- Google and Apple sign-in.
- The local agent marketplace (Sprint 10), where briefs can later be routed to a buyer's agent.
- Bought data, credit or income signals: not planned.
- Rental and holiday searches: later, with property management.

## Acceptance checklist

- [x] Buyers sign in with an emailed code; existing alert sign-ups sign in without a reset
- [x] Offers, inspections, enquiries, disclosure links, signing requests and sale trackers attach to
      a verified account; private links still work
- [x] The ready-to-buy profile fills offer forms; sellers see only the Sprint 7 badges
- [x] Buyers can download their data, delete their account and stop all emails
- [x] Searches have the full criteria, can be saved from any storefront and named
- [x] New and back-on-market listings alert matching buyers within minutes, or in daily or weekly
      digests, with match reasons; nobody is alerted twice
- [x] Web push works from the installed web app
- [x] Saved homes alert on price, inspections, under offer, sold and back on the market
- [x] One-click unsubscribe works per search and for everything
- [x] Every live listing is scored against every live search with reasons; hard rules exclude
- [x] Demand counts use scores everywhere and never show fewer than 3; the price-guide hint is
      shown
- [x] Invitations and pre-market previews reach only opted-in buyers at 70 or above, within the
      weekly caps and Sprint 8 gates, without revealing buyers
- [x] The buyer dashboard shows matches, saved homes, inspections, offers, documents, signatures and
      settlement steps, with the next step first
- [x] Briefs are posted with a verified mobile (or a checked licence), shown anonymously, answered
      only through Soldly, moderated and limited, and counted in demand
- [x] The privacy policy explains matching
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item; CI green; each sub-sprint
      merged before the next starts

## Completion record

Each item was checked against the code and its tests before the sprint was called complete.

| Item | Where | Tests |
| --- | --- | --- |
| Emailed sign-in code (once, 15 minutes, five tries), redirect back | `LoginTokens`, `SignInLinkController::code`, `passwordless.tsx` | `BuyerAccountTest` |
| Claiming history by verified email or mobile; private links still work | `BuyerHistory`, `buyer_links` | `BuyerAccountTest` |
| Ready-to-buy profile fills the offer form; confirmed mobile skips the code | `BuyerProfiles`, `OfferFormController::prefill` | `BuyerAccountTest` |
| Download my data, stop all emails, delete a buyer-only account | `BuyerAccountController` | `BuyerAccountTest` |
| Full search criteria, named, from any storefront ("Save this search") | `BuyerSearches`, `AlertsController`, `properties.tsx` | `AlertsTest` |
| Instant alerts and digests with reasons, once per search and home | `Alerts`, `AlertsConsumer`, `NewHomesAlert` | `AlertsTest` |
| Web push (RFC 8291 and 8292, in-house), service worker, web app manifest | `WebPush`, `WebPushChannel`, `public/sw.js` | `AlertsTest` (RFC example vector) |
| Saved homes and their alerts | `SavedHomesController`, `Alerts::savedHomeChanged` | `AlertsTest` |
| One-click unsubscribe, frequency links, stop all; 12-month hygiene | `BuyerAlertController`, `AlertMail`, `Alerts::hygiene` | `AlertsTest` |
| Scores for every live listing and search, refreshed through the outbox | `ListingMatcher`, `MatchScores`, `MatchingConsumer` | `AlertsTest`, `MatchingTest` |
| Demand from scores everywhere, never under 3, price-guide hint | `DemandCounter` (replaces `MatchedBuyerCounter`) | `MatchingTest`, `BuyerAlertTest` |
| Invitations and pre-market previews with opt-in, 70+, weekly caps, legal gate | `Invitations`, `ListingBuyersController`, `HomeForYouController` | `MatchingTest` |
| Agency demand by suburb and price band | `AgencyDemandController` ("Listings and buyers") | `MatchingTest` |
| Buyer dashboard (mockup 05) with the next step first; search inside the account | `BuyerDashboard`, `SearchController` | `BuyerDashboardTest` |
| Briefs: post, licence check, anonymous cards, replies, moderation, limits, demand | `Briefs`, `BriefsController`, `BriefAnswersController`, `TrustController` | `BriefsTest` |
| "Describe what you want" (Bedrock, Sydney) fills a search for the buyer to check | `SearchFromWords` | `SearchFromWordsTest` |
| Privacy policy "How matching works" (APP 1.7 to 1.9) | `legal/privacy.tsx` | page renders in `MatchingTest` |
| Seller menu "Legal and documents" | `SellerDocumentsController` | `BuyerAccountTest` |

Deliberate differences from the spec:

- **Opens are counted only from clicks and the manage page.** Alerts carry no tracking pixel, which keeps them private. `alert_deliveries` records when an alert was sent, pushed and clicked.
- **The agency's demand page replaces the "Listings" placeholder** in the agency menu as "Listings and buyers", because the menu is at its 16-item limit. It also links to the briefs.
- **Previews are capped as homes near a buyer's chosen suburbs are.** A home only near (not in) those suburbs is capped at a partial match (60), so previews and invitations only reach buyers who chose that suburb or set a radius.
- **The match reasons are written by the rules, not by AI.** They are short and exact, so AI is used only to turn a buyer's own words into search criteria.

Before launch:

- Generate VAPID keys with `php artisan soldly:push:keys` and set them in the environment.
- Have the lawyer review the "How matching works" section and the brief and invitation emails.
- Make sure the Soldly team checks buyer's agent licences on the state registers (Trust & safety).
