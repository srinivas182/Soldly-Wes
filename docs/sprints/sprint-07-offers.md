# Sprint 7: Offers

Status: **approved by the owner, 9 December 2026, with all ten recommendations.**
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 7 (digital offers room: submit, compare,
counter, best-and-final; buyer ID verification; finance pre-approval badge).

Builds on:
- Sprint 2: packages and plans. "Online offers room" is already sold on the Plus and Assisted seller
  packages and the Pro and Network agency plans. The `offers_room` feature flag exists.
- Sprint 4: listing pages, brochures and QR codes.
- Sprint 6:
  - contacts, the inbox and messaging;
  - verified mobiles;
  - inspection attendance;
  - the AI buyer assistant, which hands price and offer questions to a person;
  - the action dashboards.

## Goal

Every serious buyer can put an offer in writing in two minutes, from the listing page, a brochure QR code or the
inspection thank-you. The seller (private or with an agency) sees every offer side by side, with
what makes it strong or weak: price, conditions, settlement, deposit, verified identity and finance.
They answer each one (accept, counter, decline, or ask everyone for their best and final) from their
phone. Each buyer always knows where their offer stands. Nothing is lost in email or a phone call.
Each state's rules are built in, so agencies stay compliant without thinking about it.

## What the requirement needs

From the scope (sections 5 Sellers, 6 Buyers, 7 Offers and negotiation, 11 AI, 16 Security and
privacy) and the backlog:

1. **Make an offer**: buyers submit price and terms online for private treaty, offers-over and
   expressions-of-interest listings, and as pre-auction offers or tenders when the seller allows it.
   Offers made by phone, email or SMS can be entered by the seller or agent, so every offer is in
   one place.
2. **Offers room**: the seller or agency compares offers and answers each one: accept, counter,
   decline, or best and final. Vendors of agency listings see offers and can respond.
3. **Buyer ID verification**: buyers can prove who they are. Sellers can choose to deal only with
   verified buyers.
4. **Finance pre-approval badge**: buyers can show that a lender has pre-approved them, or that
   they have the funds, without sending their documents to strangers.
5. **State rules**: what agents must pass on, tell buyers and update, per state.
6. **Hand-over to the sale**: an accepted offer moves the listing to "under offer" and starts the
   contract. The compliance wizard, e-sign and conveyancer hand-off come in Sprint 8.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Digital Offers: buyers submit offers online, which land in the CRM; the agent sends them to the vendor, who can accept, reject or counter from a phone or computer; buyers can submit updated offers. | Agent-only. Private sellers on Mantis-run portals get no offers room. No identity or finance proof on the offer, no state rules built in, no view for the buyer of where they stand. |
| **Realtair** | "Make an Offer" on its own listing pages, and a button on realestate.com.au listings for joint customers (private treaty only). Offer ranking that buyers can see, counter-offers, defer for later, offers entered from phone or SMS, QR codes at open homes, offers feeding into e-sign. | A separate paid product for agents. The realestate.com.au button needs both subscriptions and an exact address match. No private sellers. Ranking is the only transparency choice. ID and finance proof are left to the agent. |
| **Openn (Openn Offers and Openn Negotiation)** | Buyers get qualified, then track their offer in real time. The agent can show or hide offer prices, but buyers always see their rank. A final-offer stage runs under a countdown. Openn Offers is on OnTheHouse.com.au. | Agent-run, and a campaign format the agent must choose up front. Qualifying a buyer means pre-signing terms, which is heavy for a normal private treaty sale. No private sellers. |
| **Rex** | Offers & Chains add-on: records offer details, expected exchange and completion dates, conditions and purchaser details. Reports on fallen-through offers. Offers appear in vendor reports. | A paid add-on, and an internal record only: buyers can't submit online, and there is no comparison view or buyer status. |
| **VaultRE, AgentBox** | Offers recorded against the listing and contact, with contract forms through REI Forms Live. AgentBox links to Realtair. | Recording, not a negotiation space; online offers need a third-party tool. |
| **view.com.au** | A native "Make an Offer" on for-sale and EOI listings (not auctions), with a verification check of the buyer. | One portal only, and the offer goes to the agent outside any shared room. |
| **realestate.com.au, Domain** | realestate.com.au shows "Make an offer" only through Realtair. realestate.com.au Home Loans (with NAB and a broker panel) gives buyers online conditional approval. | No offers room of their own for agents or private sellers. Pre-approval stays with the buyer and the lender; sellers never see it. |
| **Buymyplace** | Private sellers download a "Letter of Intention to Purchase" and send it to buyers, plus written tips on handling multiple offers. | Paper and email. No comparison, no record, no verification, and no help with state rules. |

What the regulators say, which the design follows:
- **WA:** online offer platforms are just another way to manage offers. The selling agent may tell
  buyers there are competing offers and ask for their best. They don't have to say where an offer
  ranks, but they must act honestly and take reasonable steps to check offers are genuine. An
  online offer is usually a signed Offer and Acceptance, which binds once the seller accepts.
- **NSW:** the agent must tell a buyer promptly when a later offer is made, and tell them they can
  keep making offers until contracts are exchanged.
- **Victoria:**
  - Agents must pass every verbal and written offer to the seller unless the seller has instructed
    otherwise in writing.
  - The advertised price can't be lower than a price in a written offer the seller has rejected.
    Online advertising must be updated within one business day.
- **AML/CTF (AUSTRAC):** from 1 July 2026, a seller's agent who brokers a sale has both the seller and
  the buyer as customers. Customer due diligence typically starts when the buyer's offer is
  accepted and the contract signed. Private sales of residential property by individuals are not
  captured.

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 7.1 Make an offer

- **P** "Make an offer" on the listing page for private treaty, offers-over and EOI listings. Each
  offer records:
  - price;
  - deposit;
  - settlement period;
  - conditions: finance (with lender and days), building and pest, sale of another home, other;
  - inclusions and exclusions;
  - the date the offer is open until;
  - buyers' names as they will appear on the contract;
  - their conveyancer;
  - a message.
- **A** Works the same for private sellers and agencies (Mantis, Realtair and Openn are agent-only).
- **A** Two-minute form on a phone, with no account: the buyer confirms their mobile with a code
  (the Sprint 6 verification) and gets a private link to their offer. A buyer who has inspected is
  recognised, and their details are filled in.
- **P** Buyers update or withdraw their offer from their link. Every version is kept.
- **P** The seller or agent can add an offer received by phone, email or SMS, or turn an inbox
  message into an offer in one click. The buyer is sent a link to confirm it.
- **A** State-aware notices in plain words. Shown before submitting:
  - what happens next;
  - that nothing is binding until a contract is signed (or, in WA, an Offer and Acceptance is signed
    by both sides);
  - the cooling-off rules for that state.
- **P** Pre-auction offers on auction listings, only when the seller switches them on. Tenders and
  EOI with a closing date: offers stay sealed until it passes.
- **A** One offer link everywhere: listing page, brochure and door-sign QR code (Sprint 4 templates),
  the inspection thank-you (Sprint 6), and the AI assistant. The assistant still never discusses
  price; it points buyers to the form.
- **P** Each offer also joins the buyer's conversation in the inbox, so it sits next to everything
  else they have said.

### 7.2 Offers room

- **P** All offers for a listing on one screen, side by side:
  - price, deposit, settlement and conditions;
  - expiry, with a countdown;
  - ID verified, pre-approval seen;
  - whether the buyer inspected (and how often);
  - the history of each offer.

  Sort by price or by fewest conditions.
- **A** Plain-words summary at the top, for example: "3 offers. Highest $1.25m, subject to finance
  (21 days). Fewest conditions: $1.21m, unconditional, 30-day settlement." Written from the offers
  only. It never says which offer to accept.
- **P** Accept, counter, decline or defer each offer. Counters change the price or terms and set
  their own expiry. The buyer accepts, counters back or withdraws.
- **P** Best and final: one deadline sent to every active buyer, who can confirm or improve. Offers
  stay sealed from the seller until the deadline, if the seller chooses.
- **A** Transparency the seller chooses per listing:
  - hidden (the default, like a normal private treaty);
  - rank only ("your offer is the highest" or "not the highest");
  - or show the highest price, like Openn.

  Only offers from mobile-verified buyers count, so there are never "dummy" offers. Any switch is
  logged, and buyers are told which mode applies before they offer.
- **A** Vendor access for agency listings: the vendor gets every offer on their phone with a secure
  link. Victoria requires every offer to be passed on. The agency chooses per listing whether the
  vendor responds themselves or tells the agent. The vendor's written instruction not to see
  certain offers (for example pre-auction offers in Victoria) is recorded, and buyers are told.
- **A** State rules built in:
  - **NSW:** earlier buyers get an automatic, honest notice when a later offer arrives (no amount),
    and every buyer is told they can keep offering until exchange.
  - **Victoria:** declining a written offer above the advertised price prompts, and for agencies
    requires, a price update within one business day. The listing and portals update from the
    same screen.
  - **WA:** the offer form explains that acceptance makes an Offer and Acceptance binding. The
    signed form itself comes in Sprint 8.
- **P** Accepting an offer marks the listing "under offer" (portals update through Sprint 5) and
  tells the other buyers politely. The accepted offer's details are ready for the contract
  (Sprint 8).
- **A** Offers register: a permanent, time-stamped history of every offer, version and response,
  which can be downloaded as a PDF. It serves as the agency's record and settles "I offered first"
  disputes.
- **P** Fallen-through: if the sale falls over, the listing goes back to active, other buyers can
  be told, and the reason is recorded (Rex parity).

### 7.3 Buyer ID and finance

- **A** Verify ID with your bank: ConnectID (run by Australian Payments Plus, live with CommBank,
  NAB, ANZ Plus and Westpac) confirms name and date of birth from the buyer's bank, with consent.
  Soldly keeps the result, not documents. If the buyer's bank is not available, a document check
  confirms a driver licence or passport against the government Document Verification Service.
  Soldly stores only the result, the method, the date and the provider's reference; never the ID
  number or images.
- **A** The seller can require verified ID before an offer can be made on their listing, or only
  for offers they accept.
- **A** Agencies (AML/CTF): the verified ID on the accepted offer appears in the deal record as a
  supporting record for the agency's customer due diligence. Whether an agency can rely on it
  depends on its own AML/CTF program. Soldly says so; it doesn't claim to do the agency's CDD.
- **A** Finance badge: the buyer uploads their lender's pre-approval letter, or proof of funds for
  cash. The AI reads the lender, amount, expiry and name, and checks the name matches the verified
  buyer.

  The badge says what was actually checked, for example: "Pre-approval letter seen: Westpac,
  expires 3 Mar. Not confirmed with the lender." The buyer chooses whether the seller sees the
  amount or only "covers this offer".

  The badge disappears when the pre-approval expires. The letter is deleted after 90 days, or
  sooner if the buyer asks.
- **A** Strength in plain words: each offer card shows its verified items as ticks, so a seller can
  see that a lower, verified, unconditional offer may be the safer one.
- **P** Buyers carry their verification across listings: one check, used for every offer they make
  on Soldly.

### 7.4 Dashboards, AI summary and reporting

- **A** Offers on the action dashboards (Sprint 6):
  - new offers to answer;
  - offers expiring today;
  - best-and-final deadlines;
  - counters waiting on the buyer;
  - Victorian price updates due.
- **P** Offers in the vendor inspection report (Sprint 6): offers received per week, highest and
  status. Amounts are shown to the vendor only.
- **P** Notifications:
  - new offers reach the seller or agent at once (email, SMS or WhatsApp);
  - buyers hear about every change to their offer;
  - nothing goes to anyone in quiet hours unless it is a reply to them.
- **P** Outbox events `offer.submitted`, `offer.updated`, `offer.countered`, `offer.accepted`,
  `offer.declined`, `offer.withdrawn`, for later sprints and the Listings API v2 (Sprint 13).

## Data and design

- `offers`:
  - listing_id, contact_id, conversation_id, agency_id or seller owner;
  - status: submitted, countered, accepted, declined, withdrawn, expired, lapsed;
  - current version id, source (web, entered, portal), open_until, sealed_until;
  - verified mobile and ID flags.
- `offer_versions` (immutable):
  - price_cents, deposit_cents or percent, settlement_days;
  - conditions as JSON (type, days, lender), inclusions, exclusions;
  - buyer names, conveyancer, message;
  - made_by (buyer, seller, agent, vendor), created_at.
- `offer_responses`: accept, decline (with reason), counter (links to the version it creates),
  defer, by whom, and when.
- `offer_rounds`: best and final, deadline, sealed flag, buyers invited.
- `listing_offer_settings`:
  - offers on or off, pre-auction offers, transparency mode;
  - require verified ID;
  - vendor response mode, plus vendor instructions (with when and how they were given).
- `buyer_verifications`:
  - contact or buyer identity key, method (connectid or document), result, matched name;
  - date of birth: year only;
  - provider reference, verified_at, expires_at.

  No ID numbers or images are stored.
- `finance_proofs`: kind (pre-approval or funds), lender, amount, expiry, name match, file path
  (deleted after 90 days), buyer's sharing choice.
- Contracts are not generated here. Sprint 8 takes the accepted offer's version.
- Security:
  - buyer links are signed and expire;
  - offers are visible only to the seller, the listing's agency staff and the vendor's secure link;
  - every view of an offer by anyone is recorded in the audit log.
- AI (Amazon Bedrock, Sydney): reading pre-approval letters, and the plain-words offers summary.
  Both are written from the offers only, and neither gives advice.

## Decisions needed from the owner

1. **Who gets the offers room:** buyers can make an offer on every listing. Plus and Assisted
   sellers and Pro and Network agencies get the full room, as already advertised:
   - compare, counter and best and final;
   - transparency modes, vendor access and the register;
   - ID and finance badges.

   Essentials sellers and Starter agencies receive offers as structured messages in the inbox,
   with an upgrade prompt. **Recommendation:** yes.
2. **Transparency default:** hidden by default. The seller or agency can switch to rank only or
   show highest, per listing, before offers arrive or with notice to buyers.
   **Recommendation:** yes.
3. **Binding or not:** a Soldly offer is a written offer, not a contract, in every state. In WA
   the Offer and Acceptance form is signed in Sprint 8 (e-sign), and the WA wording says so.
   **Recommendation:** yes; have a property lawyer review the wording for each state before
   launch.
4. **ID provider:** ConnectID (bank) first; a government DVS document check as the fallback.
   Both keep data in Australia. **Alternative:** Stripe Identity, which is simpler because
   Stripe is already used, but processes images outside Australia. **Recommendation:**
   ConnectID plus a DVS document check (the provider to be confirmed on price, for example GBG
   greenID or IDVerse).
5. **Who pays for ID checks:** free for buyers. The cost sits in the seller package or agency
   plan, with a monthly allowance like messages (Sprint 6) and the admin setting the price.
   **Recommendation:** yes.
6. **ID required to offer?** A verified mobile is always required. Verified ID is the seller's
   choice per listing (off by default). Agencies can make it their default.
   **Recommendation:** yes.
7. **Finance badge wording:** "Pre-approval letter seen, not confirmed with the lender". Lender
   confirmation (a link sent to the lender or broker) is a later addition. The buyer chooses
   whether to show the amount. Letters are deleted after 90 days. **Recommendation:** yes.
8. **Vendor access (agency listings):** every offer goes to the vendor automatically. The agency
   chooses per listing whether the vendor responds in Soldly or through the agent.
   **Recommendation:** yes; the default is "vendor sees, agent responds".
9. **Telling earlier buyers about new offers:** automatic for NSW agency listings, where it is
   required. A choice for everyone else, on by default. **Recommendation:** yes.
10. **Keeping offer records:** declined, withdrawn and expired offers are kept for 2 years after
    the sale ends, like messages. The accepted offer and the offers register are kept with the
    sale record for 7 years. **Recommendation:** yes; confirm with the lawyer in decision 3.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 7.1 | `sprint-7.1-make-an-offer` | Offers and versions, listing offer settings, the buyer form with state notices, buyer status link (update, withdraw), offers entered by the seller or agent, inbox link, offer links in brochures, thank-you emails and the assistant, plan check |
| 7.2 | `sprint-7.2-offers-room` | Offers room (compare, summary, accept, counter, decline, defer), best and final, transparency modes, vendor access, state rules (NSW, VIC, WA), under offer and fallen through, offers register PDF |
| 7.3 | `sprint-7.3-buyer-verification` | ConnectID and document checks, verified-only listings, finance and funds badges with AI reading, expiry and deletion, ID and check allowances in billing |
| 7.4 | `sprint-7.4-offers-dashboards` | Offers on the action dashboards and vendor report, notifications, outbox events; verification against this spec and the completion record |

## Out of scope (later sprints)

- Contracts of sale, the WA Offer and Acceptance form, e-sign, conveyancer hand-off and the
  compliance wizard: Sprint 8.
- Buyer accounts with saved offers across devices: Sprint 9 (until then, private links).
- A local agent negotiating offers for Assisted sellers: Sprint 10 marketplace.
- Online auctions and live bidding: not planned.
- Holding deposits or any money for buyers: not planned. Soldly never holds deposits.
- Lender confirmation of pre-approvals and open-banking finance checks: later.

## Acceptance checklist

- [x] Buyers make, update and withdraw offers from the listing page on a phone, with a verified
      mobile, state-aware notices and a private status link; offers by phone or email can be entered
      and confirmed by the buyer
- [x] Offers work for private sellers and agencies; plans and packages decide who gets the full room
- [x] The offers room compares every offer with its conditions, verification and history, and the
      seller or agent can accept, counter, decline, defer and run best and final
- [x] Transparency modes behave as chosen, count only verified offers, and are logged and shown to
      buyers before they offer
- [x] Vendors of agency listings receive every offer and respond as the agency set; vendor
      instructions are recorded
- [x] NSW, Victorian and WA rules are applied automatically
- [x] Buyers verify ID through their bank or a document check without Soldly storing ID numbers or
      images; sellers can require it; finance badges say exactly what was checked and expire
- [x] Accepting an offer marks the listing under offer on Soldly and the portals; the register shows
      the full history and downloads as a PDF
- [x] Offers appear on the action dashboards and vendor report, with notifications and outbox events
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item; CI green; each sub-sprint
      merged before the next starts

## Completion record

Delivered in PRs #56 (7.1 make an offer, with this spec), #57 (7.2 offers room), #58 (7.3 buyer ID
and finance) and the 7.4 PR (dashboards, notifications, and the items found missing when checking
the sprint against this document). Each was merged only after its full CI run was green. The suite
has 491 PHP tests and 121 frontend tests, all passing on SQLite and PostgreSQL.

How each checklist item was verified:

- **Making offers**: `MakeOfferTest` covers:
  - the form with a verified mobile, the state's notice and a genuine-offer tick;
  - every term stored as a version;
  - the private link to update, withdraw and confirm;
  - offers entered from a call or an inbox conversation, confirmed by the buyer;
  - sealed tenders;
  - pre-auction offers only when switched on;
  - expiry;
  - links from the thank-you email (with details filled in) and the AI assistant;
  - the assistant never answering an offer.
- **Plans**: `MakeOfferTest` and `OfferRoomTest` check that Plus, Assisted, Pro and Network get the
  room. Everyone else gets offers as inbox messages and an upgrade prompt.
- **The room**: `OfferRoomTest` covers:
  - the side-by-side summary;
  - counter and the buyer accepting or declining it;
  - decline with a note;
  - putting an offer aside;
  - accepting, which puts the listing under offer and tells the other buyers their offer stays
    as a backup;
  - "fell through";
  - lapsing open offers on sale;
  - the register PDF.
- **Best and final**: deadline, sealed terms, buyers confirming or improving, closing on schedule
  with the seller told.
- **Transparency**: hidden, rank only and show highest. Only mobile-verified (or confirmed) offers
  count, changes are logged, and buyers are told.
- **Vendors**: every offer is passed on except where the recorded written instructions say
  otherwise. The vendor's page answers or messages the agent, as the agency set.
- **State rules**:
  - NSW: earlier buyers are told, with the "until exchange" wording.
  - Victoria: the price update is due within one business day, there is a 10% range limit, and
    buyers are told of the vendor's pre-auction instruction.
  - WA: the Offer and Acceptance wording.
- **Buyer ID**: `BuyerVerificationTest` covers:
  - a full ConnectID round trip against fake bank endpoints: PAR with a PS256 request object,
    client assertion, PKCE, and an ID token checked against the bank's JWKS;
  - a mismatched nonce being refused;
  - offers held until ID and released after;
  - accepting blocked until ID;
  - agency defaults;
  - the hosted document check with signed results;
  - reuse across listings without a second charge;
  - allowances billed separately from messages.

  `JwsTest` cross-checks PS256, ES256 and RS256. The PSS code was also checked against OpenSSL's
  own PSS in both directions.
- **Finance**: badges say exactly what was checked; there is a name check that ignores titles; the
  amount is shown only if the buyer chooses; badges expire; files are deleted after 90 days or on
  request.
- **Dashboards and notifications**: `OfferDashboardTest` covers:
  - offers to answer, expiring today, best-and-final deadlines, counters and Victorian price
    updates on the dashboard, each opening the room;
  - sealed offers kept off;
  - offers in the vendor report;
  - new offers texted to the seller outside quiet hours;
  - every change written to the outbox.
- **Accessibility and mobile**: frontend tests for every new page (make an offer, the buyer's
  offer page, the room, the vendor page, the offers list). Labelled controls, live regions for a
  buyer's standing, and phone-first forms. The pages were checked by hand at phone width; an
  automated axe audit in CI is still to come (carried from Sprint 6).

Found missing when checking against this spec, and built in 7.4:

- a countdown on each offer in the room;
- telling buyers about the vendor's written pre-auction instruction;
- the verified ID shown on the accepted offer (and in the register) as a supporting record for the
  agency's AML/CTF checks.

### Differences from the spec, on purpose

- **Summary:** the plain-words offers summary is worked out from the offers by code, not written by
  AI. It is always right, costs nothing, and never strays into advice. AI is used only to read
  finance letters.
- **Seller alerts:** new offers reach the seller or agent by email and SMS. WhatsApp alerts for the
  team are left out until agencies ask for them.

### Before launch (needs Wes or an outside account)

- **Property lawyer:** review the offer notices for each state (`config/offers.php`), the WA Offer
  and Acceptance wording, and the record-keeping periods (decisions 3 and 10).
- **ConnectID:** sign the relying party agreement and complete onboarding. Get the client ID,
  signing key, transport certificate and CA. Run the sandbox conformance tests. See
  `docs/integrations/buyer-verification.md`.
- **Document check provider:** choose one (GBG greenID, IDVerse or another DVS-connected service).
  Then map its fields in `HostedDocumentCheck` and ask it not to keep images.
- **Bedrock in Sydney:** needed for reading finance letters, as for the assistant. Until then,
  letters show "We could not read this document".
- **AUSTRAC:** agencies decide whether Soldly's ID result can support their own AML/CTF program;
  Soldly doesn't claim to do their customer due diligence.

