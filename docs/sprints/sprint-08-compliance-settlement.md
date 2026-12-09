# Sprint 8: Compliance and settlement

Status: **approved by the owner, 9 December 2026, with all eleven recommendations.**
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 8 (state compliance wizard, document vault
with tracked sharing, conveyancer hand-off, e-sign, sale journey tracker, net proceeds calculator).

Builds on:
- Sprint 2: packages and plans. "State compliance wizard" is already sold on the Plus seller
  package (and so on Assisted).
- Sprint 3 and 4: the listing studio, listing pages and the go-live flow.
- Sprint 5: portal syndication (under offer, sold).
- Sprint 6: contacts, verified mobiles, the inbox, notifications and the action dashboards.
- Sprint 7: offers, the accepted offer's terms, buyer ID and the offers register.

## Goal

A seller who has never sold a house knows, from the day they start a listing, exactly which legal
documents their state needs, who prepares each one and when it is due. Soldly will not let them
make the mistakes that let a buyer walk away later (for example, marketing in NSW with no contract,
or a Queensland buyer signing before receiving the Form 2). Documents are shared with buyers
through tracked links, so the seller can prove what each buyer received and when. The accepted
offer goes to the seller's conveyancer in one tap. The contract is signed on a phone. Seller,
buyer, agent and both conveyancers then follow one shared timeline to settlement, with every
deadline worked out and reminded. The seller always knows what they will walk away with.

## What the requirement needs

From the scope (sections 5 Sellers, 8 Compliance and legal, 9 Settlement, 16 Security and privacy)
and the backlog:

1. **State compliance wizard**: per state and territory, what must exist before marketing, before
   a buyer signs and before settlement, who prepares it, and what happens if it is missing.
2. **Document vault**: one secure place for the contract, disclosure statement, certificates and
   reports, with versions, and sharing with buyers that is tracked (sent, opened, downloaded,
   acknowledged).
3. **Conveyancer hand-off**: the seller's (and buyer's) conveyancer or solicitor receives the sale
   details and documents without retyping, and can post updates back.
4. **E-sign**: contracts, disclosure statements and the WA Offer and Acceptance signed
   electronically, with an audit trail that would stand up if challenged.
5. **Sale journey tracker**: from accepted offer to keys, a shared timeline with dates worked out
   from the contract (cooling-off, finance, building and pest, deposit, settlement).
6. **Net proceeds calculator**: what the seller will actually receive.

## The rules this follows, by state

Summarised for design. A property lawyer must review the wording before launch (decision 11).

| State | What must exist | When | If it is missing |
| --- | --- | --- | --- |
| **NSW** | Contract for sale with the prescribed documents attached: title search, plan and dealings, drainage diagram, planning (s10.7) certificate, smoke alarm and loose-fill asbestos notice where needed. | Before the property is marketed. | The buyer may rescind within 14 days of exchange. Agents face penalties for marketing without a contract. |
| **VIC** | Section 32 vendor statement, signed by the seller, and the contract of sale. | Before the buyer signs. Agents must make it available within 14 days of advertising a private sale. | The contract is not binding on the buyer. |
| **QLD** | Form 2 Seller Disclosure Statement (since 1 August 2025, Property Law Act 2023) and every prescribed certificate (title, plan, pool safety, body corporate). Signed by the seller; e-signing allowed. | Before the buyer signs the contract. | The buyer may be able to terminate up to settlement. |
| **SA** | Form 1 vendor's statement. | At least 10 clear days before settlement (best before signing). Cooling-off starts when both the contract is signed and the Form 1 is served. | Cooling-off doesn't start; the buyer can rescind. |
| **ACT** | Required documents: draft contract, building conveyancing enquiry documents, building and compliance inspection report (no older than 3 months before first advertised), pest report if lived in, energy efficiency rating statement. The EER must also appear in the advertising. | Before the property is marketed. | Offences for the seller and agent. The buyer repays the report costs at settlement. |
| **WA** | No general disclosure statement. Offers are made on the Offer and Acceptance form with the Joint Form of General Conditions (REIWA and the Law Society own the wording). | Signed by the buyer as the offer; binding when the seller signs and acceptance is communicated. | No cooling-off unless agreed. |
| **TAS** | No general vendor statement (the 2005 statement was repealed). Material facts still must not be hidden. A Tasmanian legal representative is needed. | Before the buyer signs. | General law and consumer law. |
| **NT** | Limited: a building report or certificate is common practice; the contract records contamination or drug premises orders. | Before the buyer signs. | General law and consumer law. |

Everywhere:
- **Foreign resident capital gains withholding (ATO):** every Australian-resident seller needs a
  clearance certificate at or before settlement, or the buyer must withhold 15% of the price. Each
  owner applies separately; processing can take up to 28 days; a certificate lasts 12 months.
  This is the most common avoidable settlement problem, so Soldly prompts it at listing time.
- **Electronic signing:** every state's Electronic Transactions Act lets a land contract and the
  pre-contract statements be signed electronically when the method identifies the signer, shows
  their intention to be bound, and the parties consent. Deeds, transfers and witnessed documents
  are different; conveyancers handle those through PEXA.
- **Never handle money or bank details:** deposits go to the agent's or conveyancer's trust
  account. Bank details for settlement go through the conveyancer (PEXA Key). Soldly never asks
  for them, because payment redirection fraud targets exactly this step.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | A contracts tab on each listing once it goes under contract; key dates (finance, settlement) tracked; "one click settlement" for commission and trust accounting; digital signatures on offers and leases. | Agent-only, an internal record. No state disclosure checks, no tracked sharing with buyers, no view for the seller, buyer or conveyancers. Private sellers get nothing. |
| **Rex, VaultRE, AgentBox** | Contract and settlement dates on the listing; forms through REI Forms Live or Realworks with DocuSign or Livesign. | Agent-only. Forms need a per-state REI licence. Nothing checks that disclosure happened before signing; the vendor sees nothing. |
| **REI Forms Live, Realworks** | The state institute forms (contracts, Form 2 in Queensland) filled in online and e-signed; REI FastTrack asks the vendor's conveyancer to prepare a NSW contract. | Agents and members only. One form at a time, no shared timeline. FastTrack is NSW and Forms Live users only. |
| **Buymyplace** | State-by-state guidance pages; a partnership with Lawlab (national conveyancing firm) selling a contract package up front and a conveyancing package after an offer. | Guidance is text; nothing tracks whether documents exist or were given. Hand-off is a purchase, not a shared workspace. No e-sign or timeline. |
| **PEXA Key** | Free app for buyers and sellers: settlement checklist and countdown, tasks from the conveyancer, a protected way to send bank details. | Only from settlement, only if the conveyancer invites you. Reviewers say it shows little of what the conveyancer is actually doing. Agents can't see it. |
| **realestate.com.au, Domain** | Listings, and content on selling. | No compliance, documents, signing or settlement tools. |
| **OpenAgent, LocalAgentFinder** | Selling cost calculators with average commission, conveyancing and discharge fees. | Averages only, not tied to real offers, no mortgage payout or withholding. |
| **DocuSign, Adobe Sign** | General e-signing; DocuSign is built into REI Forms Live. | Per-envelope cost; no idea of state rules (for example, Form 2 before the contract); separate from the sale record. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 8.1 State compliance wizard

- **A** A checklist made for the listing's state, property type (house, unit or strata, land) and
  sale method, shown from the first day of the listing studio. Each item says in plain words:
  - what it is and why it matters;
  - who usually prepares it (seller, conveyancer, council, inspector);
  - when it is due (before marketing, before a buyer signs, before settlement);
  - what happens if it is missing;
  - its status: to do, ordered, done (with the document), or not applicable (with a reason).
- **A** Rules are data (`config/compliance.php`), one entry per state and item, so a law change
  is a config change and a test, not new code. Each rule carries its source and the date it was
  last checked.
- **A** Gates where the law is clear (decision 2):
  - **NSW and ACT:** the listing can't go live until the contract (NSW) or required documents
    (ACT) are in the vault. The seller sees exactly what is missing.
  - **QLD, VIC, SA:** the contract can't be sent for signing until the Form 2 and certificates
    (QLD) or the Section 32 (VIC) have been given to that buyer. Soldly checks the share record.
    SA warns that the Form 1 must be served, and the tracker starts cooling-off from the later
    of signing and service.
  - **ACT:** the listing can't go live without an energy efficiency rating, which then shows on
    the listing and portal feeds.
  - **VIC agencies:** a reminder to make the Section 32 available within 14 days of the first
    advert, then a dashboard action when it is overdue.
- **A** Clearance certificate: a task for every owner as soon as the listing starts, with a
  direct link to the ATO form and why to apply now. The tracker asks for it again before
  settlement.
- **P** Agencies see the same checklist on every listing, and a compliance column on the listings
  table (like Mantis key dates, but before the contract, not only after).
- **A** Overrides by agency principals only, with a written reason, recorded in the audit log.
  Private sellers can't override a gate; they can ask Soldly support.
- **A** Everything in plain words, reviewed by a lawyer, and never advice: each item ends with
  "Your conveyancer or solicitor can prepare or check this."

### 8.2 Document vault and tracked sharing

- **P** A vault per listing: upload, version and label documents (contract, Form 2, Section 32,
  Form 1, certificates, building and pest reports, strata reports, plans, EER). Files are stored in
  Sydney, encrypted, scanned for malware, and checked for type and size. Each version keeps its
  SHA-256 hash.
- **A** Documents link to checklist items: uploading a planning certificate ticks it off, and its
  issue date drives "expires soon" warnings where a document goes stale (for example, an ACT
  building report older than 3 months before first advertising).
- **A** Tracked sharing with buyers. The seller chooses per document:
  - private (seller, agent, conveyancer only);
  - on request (a buyer asks from the listing page, and the seller approves or sets auto-approve);
  - shared with every buyer who has a verified mobile.

  Each buyer gets their own link. Soldly records sent, first opened, downloaded and acknowledged
  ("I have received the Form 2 and these certificates", with the time). Each copy is stamped with
  the buyer's name and the date.
- **A** Proof of disclosure: a "disclosure record" PDF per buyer lists every document they
  received, its version and hash, and when they opened and acknowledged it. This answers
  "Did the buyer get the Form 2 before signing?" with evidence. No leader offers this to private
  sellers.
- **A** A new version (for example, a corrected Form 2) is flagged to every buyer who had the old
  one, and they acknowledge it again. The checklist shows who has the latest version.
- **P** The buyer's documents sit on their offer status page (Sprint 7), so a buyer has the
  contract and disclosure in the same place as their offer.
- **P** Links expire at settlement plus 30 days, can be revoked at any time, and every view is in
  the audit log.

### 8.3 Conveyancer hand-off

- **A** The seller adds their conveyancer or solicitor once (name, firm, email, mobile, licence or
  practising certificate number). The buyer's conveyancer comes from their offer (Sprint 7) or
  can be added later.
- **A** A conveyancer workspace by secure link, with no account and nothing to install:
  - the sale details (parties, property, price, deposit, conditions, settlement period, inclusions
    and exclusions) from the accepted offer version, ready to copy into their contract software,
    and as a PDF "sale advice";
  - the vault documents they are allowed to see;
  - uploading the contract, disclosure statement or other documents straight into the vault;
  - updating milestones (contract signed, deposit received, finance approved, unconditional,
    settlement booked, settled);
  - messages with the seller or agent, kept with the sale.
- **A** Pre-listing hand-off too: the seller can ask their conveyancer to prepare the contract
  and disclosure before marketing (like REI FastTrack, but for every state and for private
  sellers). The request lists what the checklist still needs.
- **P** "Find a conveyancer" for sellers who have none: a short directory or partner panel
  (decision 3). Any referral fee is disclosed on the screen.
- **A** The workspace link is tied to the email it was sent to, confirmed with a code, and
  expires 60 days after settlement.

### 8.4 E-sign

- **A** Built into Soldly (decision 4): any vault PDF can be sent for signing. The sender places
  signature, initial and date fields, and sets the signers and their order (buyer first, then
  seller, as in most states).
- **P** Signing on a phone: the signer opens their link, confirms their mobile with a code,
  consents to sign electronically, reviews every page, and signs (typed or drawn). Optional
  ConnectID adds "ID verified" to the signer (Sprint 7).
- **A** Evidence a court would look for, built into every signed document:
  - the signer's name, verified mobile, email, IP address and device, and every action with its
    time;
  - their consent to electronic signing and their intention to be bound (the words they agreed
    to are saved);
  - the hash of the document they saw, and proof it didn't change;
  - an audit certificate page appended to the final PDF, and the PDF sealed with Soldly's
    signing certificate (PAdES), so any later change shows.
- **A** State rules on signing: Soldly won't send a Queensland contract for the buyer's signature
  until that buyer has the Form 2 and certificates (8.1), or a Victorian contract before the
  Section 32. Every signer gets the fully signed copy at once, which Victoria requires.
- **P** Counter-signing, declining with a reason, reminders, voiding and correcting (a new
  version restarts signing).
- **A** WA Offer and Acceptance: when a WA offer is accepted in the offers room, Soldly prepares
  the O&A for e-signing, buyer first, then the seller. Acceptance is communicated to the buyer
  automatically, which is when it binds. How the form wording is supplied is decision 6.
- **P** Signed documents go into the vault and the sale record. The outbox announces
  `envelope.completed`.
- **A** What is not e-signed: deeds, transfer forms, mortgage discharges and anything needing a
  witness. Soldly says so, and the conveyancer handles them (usually through PEXA).

### 8.5 Sale journey tracker and net proceeds

- **A** One timeline per sale, shared by seller, agent, vendor, buyer and both conveyancers. Each
  sees only their parts. It starts when an offer is accepted (Sprint 7) and runs to keys:
  - contract signed (and exchanged in NSW and the ACT);
  - cooling-off ends, worked out per state in business days, with public holidays;
  - deposit due and received;
  - finance approval due, building and pest due, other conditions;
  - unconditional;
  - clearance certificate given;
  - settlement booked, settlement day, keys.
- **A** Dates are worked out from the contract date and the accepted offer's conditions, then
  confirmed or corrected by the conveyancer or agent. Every change is kept.
- **P** Reminders before each deadline to whoever acts, on the action dashboards (Sprint 6) and by
  email or SMS outside quiet hours.
- **A** A condition that lapses or a deadline that passes raises an action for the seller or
  agent ("Finance date passed without approval. Ask the buyer's conveyancer, or end the
  contract with advice."). Soldly never ends a contract; it records what the parties do.
- **P** Listing status follows the sale (decision 8): under offer from acceptance, sold once
  unconditional (portals update; the seller chooses whether the price shows), and the sale
  closes at settlement. Fallen through (Sprint 7) works from any stage.
- **A** Bank-detail fraud warning at every stage: "Soldly will never ask for your bank details.
  Confirm any payment instructions by phone with your conveyancer." The tracker points to PEXA
  Key.
- **A** Net proceeds calculator, from listing day to settlement:
  - price (from an estimate, the asking price, or each real offer in the offers room, so a
    seller can compare offers by what they would actually receive);
  - minus agent commission and marketing (for agency listings, from the agency agreement
    figures) or the Soldly package paid;
  - minus conveyancing, the mortgage payout (seller enters it) and the state's discharge
    registration fee, plus the lender's own fee;
  - adjustments for rates and water to settlement (estimated, then from the conveyancer);
  - a warning if no clearance certificate is recorded: 15% withheld until the tax return.

  An estimate, not tax or legal advice; capital gains tax is mentioned, not calculated. Fees are
  in config and editable by the admin.
- **P** The sale record joins the offers register: one downloadable file of the whole sale (offers,
  disclosure record, signed documents, timeline), kept 7 years.

## Data and design

- `compliance_items`: listing_id, rule key, status (todo, ordered, done, not_applicable),
  document_id, reason, due_at, done_at, done_by, override (by, reason, at).
- `documents` and `document_versions`: listing_id, agency_id, sale_id, kind, title; each version
  has path (DigitalOcean Spaces, Sydney), sha256, size, mime, issued_on, uploaded_by and role
  (seller, agent, vendor, conveyancer), scanned_at, and visibility.
- `document_shares`: document_version_id, contact_id or offer_id, token (hashed), sent_at,
  first_opened_at, downloaded_at, acknowledged_at, superseded_at, revoked_at, expires_at.
- `conveyancers` and `sale_parties`: name, firm, email, mobile, licence, side (seller or buyer),
  link token (hashed), email confirmed, expires_at.
- `sales`: listing_id, offer_id, offer_version_id, agency_id, state, price_cents, contract_signed_at,
  exchanged_at, cooling_off_ends_at, unconditional_at, settlement_due_on, settled_at,
  fell_through_at, show_price.
- `sale_milestones`: sale_id, key, due_at, done_at, done_by and role, source (worked out, set by
  conveyancer, set by agent), note. Every change kept.
- `envelopes`, `envelope_signers` and `envelope_events`: document version, fields, signer order,
  each signer's verified mobile, consent text, signed_at, IP and device, and the final sealed PDF
  with its hash.
- `proceeds_estimates`: listing_id, inputs (JSON), updated_at. Results are always recalculated.
- Config: `config/compliance.php` (state rules), business days and holidays per state, discharge
  registration fees per state, conveyancing estimates, and the clearance certificate rate.
- Outbox events: `compliance.item_done`, `document.shared`, `document.acknowledged`,
  `envelope.sent`, `envelope.completed`, `sale.created`, `sale.milestone`, `sale.unconditional`,
  `sale.settled`, `sale.fell_through`.
- Security:
  - every link is signed and expires, and conveyancer links need the emailed code;
  - documents are visible only to the people the seller chose;
  - copies shared with buyers are stamped;
  - every open, download and signature is in the audit log.
- Soldly never collects bank account details and never holds money.
- AI (Amazon Bedrock, Sydney): reads uploaded certificates to fill the issue date and type (the
  seller confirms them). Nothing legal is written by AI.

## Decisions needed from the owner

1. **Soldly doesn't prepare legal documents.** The contract and the disclosure statements are
   prepared by the seller's conveyancer or solicitor (or by the seller themselves where the
   state allows). Soldly tells them what is needed, collects, shares, tracks and signs. Contract
   forms belong to the law societies and REIs and need licences; drafting them would also be
   legal work. **Recommendation:** yes.
2. **Hard gates:**
   - NSW contract and ACT required documents before going live;
   - Form 2 and certificates (QLD) or Section 32 (VIC) before a contract goes to a buyer for
     signing;
   - warnings everywhere else.

   Agency principals can override with a reason; private sellers can't.
   **Recommendation:** yes.
3. **Conveyancer panel:** sellers use their own conveyancer, or pick from a partner panel (like
   Buymyplace and Lawlab). **Recommendation:** launch with "your own conveyancer" and a short
   directory. Add one national partner (with Tasmania-based cover) once Wes agrees commercial
   terms. Show any referral fee on screen.
4. **E-sign: build or buy.**
   - **Build in Soldly:** no cost per document, data stays in Sydney, and the state rules sit in
     the signing flow. It needs a document-signing certificate from a CA on the Adobe trust list
     (an annual fee, to be priced) so Adobe shows the signature as valid.
   - **DocuSign:** well known and has an Australian data centre, but costs per envelope and keeps
     the flow outside Soldly.

   **Recommendation:** build, with the trusted certificate. DocuSign can be added later for
   agencies that insist.
5. **Who gets what:**
   - the state checklist, gates, vault and clearance certificate prompt: everyone (legal safety);
   - the full wizard (conveyancer hand-off, tracked sharing with disclosure records, e-sign,
     tracker): Plus and Assisted sellers (already advertised) and Pro and Network agencies;
   - Essentials sellers and Starter agencies: e-sign per document at an admin-set price.

   E-sign documents count against a plan allowance with overage, like ID checks (Sprint 7).
   **Recommendation:** yes.
6. **WA Offer and Acceptance wording.** The O&A and the Joint Form of General Conditions are
   owned by REIWA and the Law Society of WA, and blank forms may not be loaded onto unauthorised
   websites. Options:
   - **(a)** apply to REIWA for a licence to use them in Soldly;
   - **(b)** the seller's settlement agent supplies the O&A, which Soldly pre-fills from the
     accepted offer as a cover sheet and e-signs;
   - **(c)** Soldly writes its own offer and acceptance contract, which needs a WA lawyer and
     loses the familiar form.

   **Recommendation:** (b) now and (a) in parallel. Note that "produce the WA O&A" in the backlog
   becomes "pre-fill and e-sign" until the licence arrives.
7. **Tracked sharing:** buyers need a verified mobile to open shared documents. Copies are
   stamped with their name. Downloading is allowed, because the law requires the buyer to have
   the documents. **Recommendation:** yes.
8. **When the listing shows as sold:** sold once the contract is unconditional, on Soldly and the
   portals, with the seller choosing whether the price shows. **Alternative:** sold at
   settlement. **Recommendation:** unconditional, as the portals and agents do.
9. **Who sees the tracker:** the seller, the agency and vendor, the buyer and both conveyancers,
   each seeing only their own parts. The buyer sees dates and their own tasks, not the seller's
   proceeds or documents not shared with them. **Recommendation:** yes.
10. **Keeping records:** the sale record (offers, disclosure record, signed documents, timeline)
    is kept 7 years after settlement. Unused vault documents on a listing that never sold are
    deleted 2 years after it closes. **Recommendation:** yes; confirm with the lawyer.
11. **Lawyer review:** the wizard's rules and wording, the e-sign consent words, and the WA flow
    are reviewed by a property lawyer before launch, state by state. Tasmania needs a
    Tasmanian practitioner. **Recommendation:** yes. Wes to engage the lawyer (or reuse the
    Sprint 7 review).

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 8.1 | `sprint-8.1-compliance-wizard` | State rules config, checklist in the listing studio and agency listings, go-live gates (NSW, ACT), ACT EER on listings and feeds, clearance certificate task, overrides and audit, plan check; this spec |
| 8.2 | `sprint-8.2-document-vault` | Vault with versions, hashes, scanning and Sydney storage; tracked sharing, stamping, acknowledgements, superseded versions; disclosure record PDF; documents on the buyer's offer page; signing gates (QLD, VIC) ready for 8.4 |
| 8.3 | `sprint-8.3-conveyancer-handoff` | Conveyancers on the sale, workspace by link with code, sale advice PDF, uploads to the vault, milestone updates and messages, pre-listing request, directory |
| 8.4 | `sprint-8.4-esign` | Envelopes, fields, signer order, phone signing with code and consent, audit certificate, PAdES seal, reminders, decline, void; state signing gates; WA O&A pre-fill and signing; allowances and billing |
| 8.5 | `sprint-8.5-sale-tracker` | Sales and milestones, business-day rules per state, reminders and dashboard actions, listing status to sold, fraud warning, net proceeds calculator in the studio and offers room, sale record download; verification against this spec and the completion record |

## Out of scope (later sprints)

- Generating state standard contracts (NSW, VIC, QLD, SA) inside Soldly: only with an REI or law
  society licence, if Wes wants it later.
- PEXA integration (workspace status straight from PEXA): later, through a conveyancer partner.
- Holding deposits, trust accounting or any money: not planned.
- Buyer-side conveyancing referrals and buyer accounts: Sprint 9.
- A local agent running the paperwork for Assisted sellers: Sprint 10 marketplace.
- Commission invoicing and agency trust accounting: Sprint 14 (CRM sync) or never; agencies keep
  their trust software.
- Capital gains tax calculation: not planned (the calculator only mentions it).

## Acceptance checklist

- [x] Every listing shows the checklist for its state, property type and sale method, with plain
      words, who prepares each item, when it is due and its status
- [x] NSW and ACT listings can't go live without the required documents; ACT listings show the EER;
      overrides are principal-only, with a reason, and audited
- [x] Each owner is prompted for a clearance certificate at listing time and again before settlement
- [x] The vault stores versioned, scanned, hashed documents in Sydney; sharing with buyers is
      tracked to the open and acknowledgement; copies are stamped; new versions are re-acknowledged
- [x] A disclosure record PDF per buyer proves what they received and when
- [x] QLD contracts can't be sent for the buyer's signature before the Form 2 and certificates are
      given, nor VIC contracts before the Section 32
- [x] Conveyancers for both sides get a workspace by link, see the sale advice, upload documents and
      update milestones; sellers can request a contract before listing
- [x] Documents are e-signed on a phone with a verified mobile, consent, an audit certificate and a
      sealed PDF; every signer gets the signed copy at once
- [x] An accepted WA offer produces a pre-filled O&A for e-signing, and acceptance is communicated
- [x] The tracker works out cooling-off and condition dates per state, reminds the right party,
      raises actions when dates pass, and moves the listing to sold when unconditional
- [x] The net proceeds calculator works from an estimate, the asking price or each real offer, with
      the state's discharge fee and the withholding warning
- [x] Soldly never asks for bank details; the fraud warning shows at every stage
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item; CI green; each sub-sprint
      merged before the next starts

## Completion record

Delivered in PRs #60 (8.1 compliance wizard and vault storage, with this spec), #61 (8.2 tracked
sharing), #62 (8.3 conveyancer hand-off and the sale record), #63 (8.4 e-sign) and #64 (8.5 sale
tracker, net proceeds and this record). Each was merged after a green full CI run.

How each checklist item was verified:

| Item | Where it is built | Tests |
| --- | --- | --- |
| Checklist per state, property type and sale method | `config/compliance.php` (20 rules with sources and dates checked), `ComplianceChecklist`; sale method changes the VIC Section 32 deadline (14 days before an auction) | `ComplianceChecklistTest` (rules, config completeness, VIC auction) |
| NSW and ACT gates, ACT energy rating, principal-only overrides | `ComplianceChecklist::blocking`, `ListingApprovals::approve`, `LegalController::override` | `ComplianceChecklistTest` (approval gate, principal vs agent, ACT report age and EER) |
| Clearance certificate at listing and before settlement | common rule with the ATO link; `SaleReminders` flags it 14 days before settlement; net proceeds warns of the 15% | `ComplianceChecklistTest`, `SaleTrackerTest` |
| Vault: versions, scanning, hashes, encryption, Sydney storage | `Vault`, `ClamdScanner` (`CLAMD_SOCKET`), `DOCUMENTS_DISK` | `ComplianceChecklistTest`, `ClamdScannerTest` |
| Tracked sharing, stamping, acknowledgements, re-acknowledging new versions | `Disclosure`, `PdfStamper` (incremental update keeps the original bytes) | `DisclosureTest`, `PdfToolkitTest` |
| Disclosure record PDF per buyer | `DisclosureRecord` | `DisclosureTest` |
| QLD and VIC signing gates | `Disclosure::missingFor`, `Envelopes::send` | `DisclosureTest`, `EsignTest` |
| Conveyancer workspace, sale advice, uploads, steps, messages; pre-listing request | `ConveyancerWorkspaceController`, `Conveyancers`, `SaleAdvice` | `ConveyancerTest` |
| E-sign on a phone with mobile code, consent, certificate and seal; copies to everyone | `Envelopes`, `SignedDocument`, `PdfSealer`, `SigningController` | `EsignTest` (the seal verifies, and changing one byte breaks it) |
| WA Offer and Acceptance pre-filled and signed, acceptance communicated | `SignedDocument` (agreed terms on the signature page), `Envelopes::complete` | `EsignTest` |
| Tracker dates per state, reminders, actions, sold when unconditional | `SaleDates` (business days, holidays, 5pm local; SA from Form 1 service), `SaleReminders`, `Sales::unconditional` | `SaleTrackerTest` |
| Net proceeds from an estimate, the asking price or each offer | `NetProceeds`, legal page, offers room, admin selling costs | `SaleTrackerTest` |
| Never asks for bank details; fraud warning at every stage | `FraudWarning` on the legal page, buyer and vendor offer pages; workspace, sign and email copy | `legal.test.tsx` |
| Accessible and mobile-first; tests; CI green | Labelled controls, `sr-only` names, status roles | 534 PHP tests and 136 frontend tests pass on PostgreSQL |

Also delivered from the spec's data and design: AI reads issue dates of uploaded certificates and
reports for the seller to check or correct (`ReadDocumentDate`); the whole sale record downloads as
one zip (summary, offers register, disclosure records, signed documents); retention deletes vault
files two years after a listing that never sold closes, and seven years after settlement
(`soldly:vault:retention`), keeping the fingerprints and sharing log.

### Differences from the spec, on purpose

- **Build order:** the vault's storage was built in 8.1, because the checklist needs documents to
  tick items off. The sale record (sales and steps) was built in 8.3, because conveyancers update
  it.
- **Signature placement:** signers sign on an added signature page, with optional initials along
  every page, rather than in boxes dragged onto the document. This needs no PDF renderer in the
  browser.
- **Seal format:** the seal is the ISO 32000 `adbe.pkcs7.detached` signature, which Adobe Reader
  validates, rather than full PAdES-B (which needs CAdES attributes OpenSSL's PHP binding doesn't
  provide).
- **Agency listings table:** it doesn't exist yet (the menu item says "soon"). Agencies see each
  listing's checklist on the offers page, the action dashboards and the studio instead.
- **E-signing for Essentials sellers:** they buy a one-off "Electronic signing" add-on ($49,
  editable) through the existing add-on checkout, rather than paying per document. Agencies on
  Starter pay per document beyond their allowance (none).

### Before launch (needs Wes or an outside account)

- **Property lawyer:** review the wording of every state rule, the e-sign consent words, the WA
  Offer and Acceptance flow, cooling-off rules and the holidays in `config/sale.php`. Tasmania
  needs a Tasmanian practitioner (decision 11).
- **Signing certificate:** buy a document-signing certificate from a CA on the Adobe Approved Trust
  List, and set `ESIGN_CERTIFICATE`, `ESIGN_PRIVATE_KEY` and `ESIGN_CHAIN`. Until then the seal
  uses a self-signed certificate: it still shows any change, but Adobe marks the signer as unknown.
- **REIWA:** apply for a licence to use the Offer and Acceptance and Joint Form wording (decision
  6). Until then the settlement agent supplies the form.
- **Production settings:**
  - run ClamAV beside the app and set `CLAMD_SOCKET`;
  - set `DOCUMENTS_DISK` to the DigitalOcean Spaces disk (SYD1);
  - run `php artisan db:seed --class=SellerPackageSeeder` to add the e-signing add-on.
- **Admin data:**
  - add the conveyancer directory once partner terms are agreed (decision 3);
  - enter discharge registration fees for QLD, SA, TAS, ACT and NT in Plans and pricing;
  - check the holidays in `config/sale.php` each year.
- **Amazon Bedrock access** (as in Sprint 7) is needed for AI issue-date reading.
