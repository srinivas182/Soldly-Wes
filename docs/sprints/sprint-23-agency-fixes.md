# Sprint 23: fixes from the agency principal manual

The agency principal user manual (v1.0, 12 December 2026) tested every agency screen as Jess
Morgan, principal of Northbank Property. It found eight observations (AO-01 to AO-08); none was a
failure. This sprint fixes all eight before the agent manual. Each sub-sprint is one PR.

| Sub-sprint | Observations fixed |
|---|---|
| 23.1 Storefront sellers on Listings, dashboard counts, plurals | AO-01, AO-02, AO-05 |
| 23.2 One email per lead, offers labelled correctly | AO-03, AO-04 |
| 23.3 ABN, demo payments redirect, demo data | AO-06, AO-07, AO-08 |

## 23.1 Storefront sellers on Listings, dashboard counts, plurals

**Problems.**
- AO-01: private sellers' listings on the agency's storefront are left off Listings on purpose
  (sellers manage them), but nothing replaced them. Once approved, the only place a principal sees
  them is the dashboard's syndication table (six rows at most).
- AO-02: the dashboard's "New enquiries 3 · Waiting for a reply" counted every enquiry in the agency
  with status "new", including enquiries on those sellers' listings, which the sellers answer
  themselves. The Inbox and "Waiting longest" showed nobody waiting.
- AO-05: Contacts said "1 people".

**Market leaders.**
- Mantis lists every listing on the agency's private-sale site in the agent's admin, but does not
  separate seller-managed listings from the agency's own, so agents end up answering buyers for
  sellers by mistake.
- Rex, VaultRE and AgentBox only know agency listings; a seller-managed listing has no home.
- Buymyplace shows its own listings to its staff only; partner agents see nothing.
- realestate.com.au and Domain agent dashboards show "new enquiries" as unread leads in the agent's
  own enquiry inbox, so the number always matches the inbox.

**What we build (parity plus fixes).**
- Listings gets a second section, **Private sellers on your storefront**: address, seller, package,
  status, days on market, enquiries this week, and a link to the live page, or to Approvals when it
  is waiting. A line says sellers answer their own buyers and the agency approves and syndicates.
- The dashboard tile becomes **Needs a reply**: the number of Inbox conversations marked "Needs a
  reply", the same number the Inbox shows, and it links to the Inbox. Sellers' enquiries are counted
  in the new Listings section instead.
- Contacts uses the plural helper ("1 person", "4 people").
- Also fixed while there: SoldSolo's own Listings page (admin) called storefront sellers' listings
  "agency" listings; the owner column and the "Private sellers" filter now include them.

**Tests.** `AgencyStorefrontSellersTest` (section lists only the agency's sellers, not other
agencies', links), dashboard count matches the inbox, admin owner filter; `contacts.test.tsx`.

## 23.2 One email per lead, offers labelled correctly

**Problems.**
- AO-03: one buyer enquiry sent the listing agent two emails: "New enquiry about …" and "New lead:
  Website enquiry". Every new conversation also sent the lead email, so a private inspection request
  or feedback also arrived twice.
- AO-04: recording a phone offer emailed the agent who had just recorded it "New lead: Website
  enquiry" (wrong source), and the Inbox showed the new conversation as an empty "You:" message
  because its only entry was a team note.

**Market leaders.** realestate.com.au and Domain send one lead email per enquiry. Rex and VaultRE
send one notification per lead and do not notify the person who entered it. Mantis sends the enquiry
email and a separate CRM alert when lead routing is on (the same duplicate).

**What we build.**
- A new buyer conversation is assigned as before, but the "New lead" email is only sent when nothing
  else tells the agent: enquiries, private inspection requests, inspection feedback and web offers
  already send their own email, which now says why the agent got it and when to reply by. Leads
  that move to the next agent still send "New lead".
- Lead sources are named for what happened: Offer, Inspection booking, Private inspection request,
  Inspection feedback, Phone call, Chat on the website.
- An offer recorded by the team sends no lead email to the team.
- The Inbox shows a team note as "Note: …" when it is the only thing in a conversation.

**Tests.** `OneEmailPerLeadTest` (enquiry: one email to the agent with the reply-by line; phone offer:
no lead email, source "Offer"; a lead that moves still emails); inbox snippet test.

## 23.3 ABN, demo payments redirect, demo data

**Problems.**
- AO-06: principals could not add or change their ABN or legal name, although sellers' tax invoices
  come from the agency.
- AO-07: on the demo site, Connect Stripe logged a 409 in the browser on its way to the message log.
- AO-08: the demo agency built by the standard demo seed had no subscription, yet the setup
  checklist ticked "Add a card"; and the syndication table showed portals "Live" while Portals said
  they were not connected.

**Market leaders.** Rex, VaultRE and Mantis let the principal edit business details including ABN;
Rex checks it against ABN Lookup. Stripe-hosted onboarding is used by all of them.

**What we build.**
- Set up your agency gets **Legal name, ABN and GST**: the ABN is checked with the check-digit test and
  ABN Lookup (when configured), which fills the legal name and GST. Without ABN Lookup the details
  are saved and marked for SoldSolo to check, as at sign-up. Changes are audited; invoices already
  issued keep the old details.
- Payment steps that go to SoldSolo's own demo pages use a normal redirect, so no 409 is logged.
  Real Stripe pages still use Inertia's external redirect.
- The standard demo seed gives Northbank a Pro free trial and connects the three portals it shows as
  live. The setup checklist leaves out "Add a card" for agencies set up by the SoldSolo team, rather
  than ticking it.

**Tests.** `AgencyAbnTest`, `DemoRedirectTest`, checklist and demo-seed tests.
