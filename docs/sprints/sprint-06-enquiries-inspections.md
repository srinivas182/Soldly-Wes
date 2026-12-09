# Sprint 6: Enquiries, inspections and action dashboards

Status: **approved by the owner, 9 December 2026, with all nine recommendations.**
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 6 (unified inbox, AI buyer assistant v1,
inspection booking and QR check-in, seller dashboard v1, agency action dashboard v1). Also takes the
items handed over by earlier sprints: contacts import (Sprint 5, decision 7), inspection times on
listing pages and the portals (Sprint 4 and 5), and the agency enquiries inbox (Sprint 4). Builds
on Sprint 3 (listing facts for the AI), Sprint 4 (listing pages, enquiry form, QR encoder,
brochures) and Sprint 5 (portal enquiries in, REAXML, the outbox and webhooks).

## Goal

No buyer is missed. Every enquiry from every place (listing pages, the portals, email, SMS,
WhatsApp, socialrealestate.ai) lands in one inbox, gets a useful answer within a minute (from the
seller, the agent or the AI buyer assistant), and turns into an inspection booking. Inspections are
booked online, sent to the portals, checked in with a QR code at the door and followed up the same
day. Sellers and agencies open Soldly to a short list of things to do today, not a wall of charts.

## What the requirement needs

From the scope (sections 5 Sellers, 6 Buyers, 8 Enquiries and inspections, 11 AI, 13 Dashboards,
16 Security and privacy) and earlier hand-overs:

1. **Contacts:** one record per buyer, seller and vendor, with consent kept for marketing and
   attendance and enquiry history. Agencies import their contacts from their old CRM (CSV, with
   consent flags).
2. **Unified inbox:** enquiries and conversations by email, SMS and WhatsApp, for agencies (with
   assignment) and private sellers. Replies go from Soldly, and private sellers' own email
   address and phone number stay private unless they choose otherwise.
3. **Portal enquiries by email:** enquiries from any portal that only sends emails, read from the
   listing's relay address (already in Soldly's REAXML since Sprint 5).
4. **AI buyer assistant v1:** answers buyers' questions about a listing at any hour, from the
   listing's facts only, offers inspection times and passes anything else to a person.
5. **Inspections:** open homes and private inspections, online booking, reminders and calendar
   files, times on the listing page and sent to the portals, QR self check-in, attendee register,
   follow-up and feedback for the vendor.
6. **Seller dashboard v1 (mockup 06)** and **agency action dashboard v1 (mockup 03)**.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Imports enquiries from its website, realestate.com.au and Domain automatically, and from other portals by reading enquiry emails. Inspection check-in app with a QR code visitors scan, private inspections, and attendance on vendor reports. | The enquiry list is a CRM screen, not a conversation: no SMS or WhatsApp thread in one place, no instant answer after hours, and private sellers on a Mantis-run portal get enquiries by email only. |
| **Rex** | QR self check-in (one QR per listing, matched to the open home by time), a kiosk mode on a device, attendance history per buyer, bulk follow-up by email or SMS, vendor feedback reports. | Check-in creates contacts only if the agent has the right permission; follow-up is a manual mail merge. No online booking of its own (it relies on Inspect Real Estate or similar). |
| **VaultRE (MRI Vault)** | App check-in with kiosk mode and QR, an automatic SMS or email on check-in, and an enquiry holding area to process or ignore enquiries. | Enquiries wait in a holding area until someone processes them; duplicates are checked by hand. |
| **AgentBox (Reapit)** | Auto-responders for every enquiry, including after hours; open-home attendance in the app linked to enquiries. | Auto-replies are templates, not answers to the buyer's question. Booking needs Inspect Real Estate. |
| **Inspect Real Estate / Snug** | Online inspection booking on realestate.com.au and Domain listings, confirmations and reminders, availability calendars. | A separate product and subscription; mostly used for rentals; nothing for private sellers. |
| **realestate.com.au (Ignite)** | Inspections in Ignite: registrations, check-in and reporting, free with the subscription. | Only for listings on realestate.com.au, only for agents, and the data stays in REA. |
| **Domain** | "Request a private inspection" and appointment booking (through Homepass) on listings. | Booking needs a third-party tool; requests arrive as enquiry emails. |
| **Buymyplace** | Private sellers get portal enquiries in real time through forwarded emails and a phone-ID relay, so their own details are not shown. | Sellers run their own inspections with paper or their phone; no booking, no check-in, no follow-up help. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 6.1 Contacts and the unified inbox (email)

- **P** Contacts: one record per person per agency (or per private seller's sale), matched by
  email or mobile so the same buyer is never three records. Enquiries, messages, inspections and
  notes on one timeline.
- **P** CSV contact import from the old CRM (Mantis, Rex, VaultRE, AgentBox exports), with a dry
  run, column matching, duplicate merging and undo, like the listing import.
- **A** Consent kept with each contact (marketing yes or no, where and when it was given, the
  collection notice shown). Imported contacts without recorded consent get service messages only,
  never marketing.
- **P** Inbox: every enquiry becomes a conversation (listing page, portals, socialrealestate.ai,
  email, later SMS and WhatsApp), newest first, with filters (new, waiting on us, waiting on the
  buyer, done), search and assignment to an agent.
- **A** Reply from Soldly by email: the buyer sees the agency's or seller's name; replies come back
  into the same conversation through a per-conversation reply address. Private sellers never
  expose their own email.
- **A** Portal enquiries by email: anything sent to the listing's relay address (the address in
  Soldly's REAXML) is read, matched to the listing and the buyer, and threaded; recognised portal
  formats (realestate.com.au, Domain, Homely, view.com.au, REIWA) are parsed into name, phone and
  message; unknown ones are kept as plain messages. This is how Mantis brings in "all other
  portals", with the result shown as a conversation, not a holding area.
- **A** Speed to answer: each conversation shows how long the buyer has waited; agencies set a
  target (default 15 minutes in business hours) and get a nudge when it is missed.
- **P** Saved replies (templates) with listing details filled in.

### 6.2 SMS and WhatsApp

- **P** Two-way SMS from a Soldly number in the conversation thread; replies come back to the
  same thread.
- **A** WhatsApp in the same thread (WhatsApp Business through the SMS provider), with Meta's
  approved templates for messages sent more than 24 hours after the buyer's last message.
- **A** Australian rules built in: opt-out ("STOP") honoured at once on every channel, sender
  identification and an unsubscribe in every marketing message (Spam Act 2003), and quiet hours
  for anything that is not a reply.
- **P** Alphanumeric sender ID ("Soldly" and, later, agency names) registered with the ACMA SMS
  Sender ID Register, which applies from 1 July 2026; until a name is registered, messages go
  from the Soldly number so they are not marked "Unverified".
- **A** Private sellers can text buyers without giving out their mobile; buyers reply to the
  Soldly number.

### 6.3 Inspections

- **P** Open homes (set times) and private inspections (the buyer asks; the seller or agent
  offers times or accepts), with optional capacity and registration.
- **P** Online booking from the listing page, the inbox and the AI assistant; confirmation,
  reminder the day before and two hours before, calendar file (.ics), "running late" and
  cancellation messages to everyone booked.
- **P** Inspection times on the listing page and sent to the portals (REAXML `inspectionTimes`;
  Domain's inspection details), updated when times change or are cancelled.
- **P** QR self check-in: one QR per listing on the brochure and a door sign (Sprint 4 templates),
  matched to the open home by time (an hour either side), plus a kiosk mode on the host's phone or
  tablet locked with a PIN. Name and email or mobile required; the collection notice shown.
- **A** Check-in works for private sellers too, and the buyer can choose to share their details
  with the seller or keep them with Soldly (the seller still sees "Buyer 3 attended twice").
- **P** Attendee register per open home and per listing, repeat visits highlighted, notes and
  interest level (hot, warm, cold) recorded on the spot.
- **A** Same-day follow-up: a thank-you with the brochure and documents link goes to every
  attendee automatically (service message), and the host gets a short list of hot buyers to
  call. Feedback questions ("What did you think of the price?") collected by link.
- **P** Vendor report of inspections: attendance, feedback and enquiries per week, shared with the
  seller (agency listings) or shown on the seller dashboard (private sales).
- **A** Safety for private sellers hosting strangers: verified mobile for private-inspection
  requests, the seller sees who is coming before the day, and a "share my inspection" link to a
  friend with the time and address.

### 6.4 AI buyer assistant v1

- **A** On every listing page (chat) and as the first reply in the inbox, at any hour: answers
  from the listing's facts (Sprint 3 `ListingFacts`), the documents marked public, the inspection
  times and the suburb data Soldly already holds. Every answer cites where it came from.
- **A** Books inspections and private-inspection requests in the conversation, and collects the
  buyer's name and contact for the seller or agent.
- **A** Hands over to a person for anything it does not know, anything about price negotiation,
  offers, legal or finance advice, or when the buyer asks. The seller or agent sees the whole
  conversation and can take over at any point.
- **A** Says it is an AI assistant, in plain words, at the start. Runs on Amazon Bedrock with
  Australian routing; wording checks (Sprint 3 `WordingChecks`) stop misleading claims; never
  invents features, prices, sale history or school zones.
- **P** On by default for private sellers; agencies turn it on per listing or for all listings.

### 6.5 Action dashboards

- **A** Seller dashboard v1 (mockup 06): today's actions first (reply to 2 buyers, confirm Saturday's
  open home, 1 private inspection request), then the listing's week (views, enquiries, inspections,
  saves on Soldly and the portals), the next inspection with who is coming, buyer feedback, and the
  portal status panel from Sprint 5.
- **A** Agency action dashboard v1 (mockup 03): conversations waiting longest, today's inspections
  by agent, follow-ups due after yesterday's open homes, listings needing a fix (portal checks,
  approvals), sellers' private-inspection requests, then the week's numbers. Each item opens the
  thing to do.
- **P** Agent view of the same, limited to their own listings and conversations.

## Data and design

- `contacts` (agency_id or seller owner, name, email, mobile, kind buyer/vendor/other, source,
  merged_into), `contact_consents` (channel, purpose, given_at, source, notice version, withdrawn_at).
- `conversations` (agency_id, listing_id, contact_id, assigned_to, status, channel last used,
  waiting_since, reply_token) and `messages` (direction, channel, body, sender user or AI,
  provider ids, delivery status, attachments). Existing `enquiries` become the first message of a
  conversation; the enquiries table stays for portal de-duplication and reporting.
- `inspections` (exists) gains kind, booking settings, status and portal sync; new
  `inspection_bookings` (contact, status booked/attended/no-show/cancelled, reminders sent) and
  `inspection_attendances` (check-in time, how, interest, notes, share-with-seller flag).
- Channels behind one interface: `EmailChannel` (sending through the existing mailer; receiving
  through Amazon SES email receiving in Sydney, stored in S3 Sydney, delivered by a signed SNS
  notification), `SmsChannel` and `WhatsAppChannel` (Twilio, AU1 region, Sydney edge). Signatures
  are checked on every inbound webhook (SNS and Twilio), written in-house like the rest.
- Outbox events: `conversation.message_received`, `inspection.booked`, `inspection.changed`,
  `inspection.checked_in`. The syndication consumer re-sends listings when inspection times change;
  webhooks (Sprint 5.4) gain the inspection events in Listings API v2 (Sprint 13), not now.
- AI: `BuyerAssistant` uses Bedrock (ap-southeast-2), a retrieval step over the listing's facts and
  public documents only, a hand-over classifier, and a per-listing daily cap. Conversations are kept
  with the listing for the seller and agent; buyers can ask for their chat to be deleted.
- Privacy: new collection notices for check-in, booking and the assistant; contact exports and
  deletion requests from the admin area; retention of message bodies set to 2 years after the
  listing is sold or withdrawn (owner to confirm).

## Decisions needed from the owner

1. **Messaging provider:** Twilio for SMS and WhatsApp, using its Australian region (AU1, processing
   and storage in Australia) so one provider covers both channels and two-way numbers.
   **Alternative:** MessageMedia (Sinch, Australian-owned) for SMS plus Meta's WhatsApp Cloud API
   directly, which is two providers. **Recommendation:** Twilio AU1.
2. **Sender ID:** register "Soldly" with the ACMA SMS Sender ID Register now (needs Soldly's ABN
   details and an authorised person). Agencies' own sender names come in Sprint 12 with brand kits.
   **Recommendation:** yes; until it is registered, texts go from a Soldly mobile number.
3. **Who pays for messages:** email is free. SMS and WhatsApp: each agency plan includes a monthly
   allowance (suggested 500 on Starter, 2,000 on Pro, 5,000 on Network), then charged per message on
   the monthly bill; private sellers' packages include the messages for their sale (inspection
   reminders and replies), with a fair-use cap. **Recommendation:** yes; the Soldly team can change
   allowances and prices in the admin area.
4. **Private sellers' details:** buyers reach private sellers through Soldly (masked email and the
   Soldly number) unless the seller chooses to show their phone (the Sprint 4 setting).
   Attendees choose whether to share their details with the seller. **Recommendation:** yes.
5. **AI buyer assistant defaults:** on for private sellers (they can switch it off), off for
   agencies until they switch it on; it always says it is an AI and never discusses price
   negotiation, offers, legal or finance matters. **Recommendation:** yes.
6. **Inspection booking:** set open-home times plus private-inspection requests, with optional
   registration and capacity. An availability calendar (buyers pick any free slot) waits for a
   later sprint. **Recommendation:** yes; it covers sales, which is Soldly's focus.
7. **Contacts import:** CSV from any CRM with a dry run, merging and undo; consent is imported only
   where the file records it, otherwise the contact gets service messages only.
   **Recommendation:** yes.
8. **Inbound email:** Amazon SES email receiving in the Sydney region for the relay and reply
   addresses, on a Soldly subdomain (for example `in.soldly.com.au`). **Recommendation:** yes; it
   keeps the data in Australia and fits the existing AWS set-up.
9. **Message retention:** keep conversations for 2 years after the listing is sold or withdrawn,
   then delete the message bodies and keep counts for reports. **Recommendation:** yes.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 6.1 | `sprint-6.1-contacts-inbox` | Contacts with consent, CSV contact import, conversations and messages, the inbox for agencies and sellers, email replies with reply addresses, inbound email (SES Sydney) including portal enquiry emails, response-time targets, saved replies |
| 6.2 | `sprint-6.2-sms-whatsapp` | SMS and WhatsApp channels (Twilio AU1), opt-outs and quiet hours, message allowances and usage on the bill, sender ID set-up |
| 6.3 | `sprint-6.3-inspections` | Open homes and private inspections, booking and reminders, times on listing pages and portals, QR and kiosk check-in, attendee register, follow-up and feedback, vendor inspection report |
| 6.4 | `sprint-6.4-buyer-assistant` | AI buyer assistant on listing pages and in the inbox, inspection booking in chat, hand-over, guardrails and limits |
| 6.5 | `sprint-6.5-dashboards` | Seller dashboard v1 (mockup 06), agency and agent action dashboards v1 (mockup 03); verification against this spec |

## Out of scope (later sprints)

Offers from the inbox (Sprint 7); buyer accounts, saved searches and matching alerts by SMS
(Sprint 9); bulk campaigns and agency sender names (Sprint 12); inspection events in the Listings
API and webhooks (Sprint 13); two-way CRM sync of contacts (Sprint 14); availability-calendar
booking, voice calls and call recording (not planned yet).

## Acceptance checklist

- [x] Contacts are de-duplicated by email or mobile, keep consent with source and time, and import
      from a CRM CSV with a dry run, merging and undo
- [x] Every enquiry source (listing page, realestate.com.au, Domain, socialrealestate.ai, portal
      emails, email, SMS, WhatsApp) arrives as a conversation in one inbox within a minute
- [x] Agencies and private sellers reply by email, SMS and WhatsApp from Soldly; replies thread back;
      private sellers' own details stay private unless they choose otherwise
- [x] Opt-outs, quiet hours, sender identification and the WhatsApp 24-hour rule are enforced;
      message usage is counted against allowances
- [x] Inspections are booked online with confirmations and reminders, appear on the listing page and
      on the portals, and changes and cancellations reach everyone booked
- [x] QR and kiosk check-in record attendees with the collection notice; follow-up and feedback go
      out the same day; the vendor sees an inspection report
- [x] The AI buyer assistant answers only from listing facts, says it is an AI, books inspections and
      hands over price, offer, legal and finance questions to a person
- [x] Seller and agency dashboards show today's actions first, each opening the thing to do
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item; CI green; each sub-sprint
      merged before the next starts

## Completion record

Delivered in PRs #51 (6.1 contacts and inbox), #52 (6.2 SMS and WhatsApp), #53 (6.3 inspections),
#54 (6.4 AI buyer assistant) and the 6.5 PR (dashboards, plus the spec items found missing when
checking the sprint against this document). Each was merged only after its full CI run was green.
The suite has 460 PHP tests and 107 frontend tests, all passing on SQLite and PostgreSQL.

How each checklist item was verified:

- **Contacts**: `ContactsTest` covers:
  - matching by email or mobile, so the same buyer is one record;
  - consent with its source, time and notice version, and service-only contacts from imports
    without recorded consent;
  - the CRM CSV import: dry run, column matching, merging and undo.
- **Every source into one inbox**: `InboxTest`, `InboundEmailTest`, `MessagingTest` and
  `SocialRealEstateTest` cover the listing page, portal leads (realestate.com.au and Domain),
  socialrealestate.ai, portal enquiry emails (parsed formats and unknown ones), email replies to
  the reply address, SMS and WhatsApp. Each arrives as a conversation straight away; nothing
  waits in a holding area.
- **Replies from Soldly**: tests cover email, SMS and WhatsApp replies threading back, and
  private sellers replying from a masked address and the Soldly number.
- **Australian messaging rules**: `MessagingTest` covers:
  - STOP and START on every channel;
  - quiet hours for anything that is not a reply;
  - sender identification and the unsubscribe in marketing messages;
  - the WhatsApp 24-hour rule (approved templates, held messages);
  - usage counted against the plan allowance and billed monthly.
- **Inspections**: `InspectionsTest` covers:
  - open homes in the property's own time zone, booking, capacity, confirmations and reminders,
    and the calendar file;
  - times on the listing page, in REAXML and in Domain's inspection details;
  - running late, moves and cancellations reaching everyone booked;
  - private requests with a verified mobile;
  - QR check-in (matched by time) and kiosk check-in with the collection notice;
  - the register, same-day follow-up and feedback;
  - the vendor report.

  `RetentionAndPrivacyTest` checks the `inspection.booked`, `inspection.changed` and
  `inspection.checked_in` outbox events.
- **AI buyer assistant**: `BuyerAssistantTest` covers:
  - answers from listing facts and suburb data only, with sources, and saying it is an AI;
  - price, offer, legal, finance and "a person please" handed over without calling the AI;
  - unsourced answers or answers that fail the wording checks handed over, never sent;
  - booking an open home, and pointing to the verified private-request form;
  - stopping when a person replies or takes over;
  - daily limits;
  - defaults (on for private sellers, off for agencies) and the settings;
  - the listing chat and deleting it;
  - the auto-reply to an emailed enquiry through the outbox.
- **Dashboards**: `ActionDashboardTest` covers:
  - the seller sees today's actions first (buyers waiting, private requests, open homes in the
    next two days, interested buyers to follow up), each linking to the page where it gets done;
  - then the week against the week before (Soldly views counted once per visitor, never bots
    or the seller; portal views and saves; enquiries; attendees), the next inspection and buyer
    feedback;
  - the agency sees who has waited longest, today's inspections by agent, portal fixes and
    approvals;
  - the agent sees the same, limited to their own listings and conversations.
- **Privacy and retention**: `RetentionAndPrivacyTest` covers:
  - message bodies deleted 2 years after the sale ended, with counts kept;
  - the admin privacy request page: find by email or mobile, download everything as JSON,
    delete (typing DELETE to confirm), with only the fact of the deletion in the audit log.
- **Accessibility and mobile**: frontend tests for the inbox, chat, dashboards and privacy page;
  labelled controls, live regions for chat messages, keyboard-reachable actions. The pages were
  checked by hand at phone width; an automated WCAG audit (axe) is still to be added to CI.

Found missing when checking against this spec, and built in 6.5:

- message retention (`soldly:inbox:retention`, daily);
- contact export and deletion requests in the admin area;
- the inspection outbox events;
- suburb data in the assistant's answers;
- private-inspection requests from the chat.

### Before launch (needs Wes or an outside account)

- **Twilio AU1**: account, Soldly number, WhatsApp Business sender and approved templates; set the
  `TWILIO_*` values (see `docs/integrations/messaging.md`).
- **ACMA Sender ID**: register "Soldly" (needs Soldly's ABN details and an authorised person).
  Until then texts go from the Soldly number.
- **Amazon SES email receiving (Sydney)**: MX record for the inbound subdomain, receipt rule to S3
  and SNS, and `SOLDLY_INBOUND_*` values (see `docs/integrations/inbox-email.md`).
- **Portal enquiry email formats**: written from samples and published descriptions. Confirm with
  real emails from each portal once listings are live; unknown formats are still kept as plain
  messages.
- **Kiosk mode**: the PIN guards leaving the kiosk inside Soldly only. Hosts should also turn on
  the device's own lock (Guided Access on iPhone and iPad, screen pinning on Android), as Rex
  recommends for its kiosk.
- **AI assistant**: runs on Amazon Bedrock (Sydney) once AI access is switched on; until then
  buyers' messages go straight to the seller or agent.

### Known limits

- Agents cannot open the listing editor (agency principals and admins fix listings), so portal
  fixes and approvals appear on the agency dashboard, not the agent's.
- Saves on Soldly itself wait for buyer accounts (Sprint 9); the dashboard shows the portals'
  saves where the portals report them.

