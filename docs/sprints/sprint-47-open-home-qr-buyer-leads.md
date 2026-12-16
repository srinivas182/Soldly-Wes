# Sprint 47: Open homes, private inspections and buyer leads

Status: complete (16 Dec 2026). Approved by the owner (16 Dec 2026) with the recommended answers: sellers can manage inspection times by
default (agency can change the default); score weights as below; private sellers see their own buyers' details.
Owner also asked (16 Dec) that the website's features, modules and packages update automatically from what is built:
added as 47.0.
47.0 built and merged. 47.1 built: seller-managed times (agency default and per listing, from the vendor's private
page, agent emailed every change); private windows cut into bookable one-buyer slots with gaps, clashes skipped, locked
on booking (row lock), freed on cancel, free ones withdrawable; open homes unchanged (unlimited unless capped). 47.2 built: bookings and private requests are inspection enquiries
too (one per buyer per listing, stage requested → booked → attended, a request is "New" until a time is given), the
hosting or signing-in agent kept; Agent activity page for principals and admins (linked from Inspections). 47.3 built:
score on every listing enquiry with its reasons (rescored on each booking, visit, note, feedback and offer, and daily),
shown on attendees and as each agent's average. 47.4 built: Buyer leads page for agencies, agents and private sellers
(search incl. mobile, filters, sort, one row per buyer and home, next step), vendor PDF (no contact details; names only
with the switch, off by default; also on the vendor's page), team CSV (agent/agency only, audited, formula-safe),
names switch per agency listing; every listing enquiry scored as it arrives. 47.5: linked from each listing's buyer
interest page, verification below.

Sub-sprints: 47.0 packages show what is built · 47.1 inspection times (who manages them, private and group slots) · 47.2 every attendee is a lead,
credited to an agent · 47.3 likelihood score · 47.4 buyer leads dashboard and per-listing report · 47.5 checks and the
website.

Timing: Real Estate Geelong goes live on 18–19 Dec. Nothing is merged on those two days. Work merged before then must
leave today's open homes and check-in exactly as they are (new choices start unused); anything that changes them
waits until 20 Dec.

## What already exists (code check, 16 Dec)

- Open homes and private inspections per listing (`InspectionType::OpenHome` / `Private`), with an optional capacity,
  "places left", registration before the day, reminders, running-late messages and follow-up.
- Buyers can ask for a private inspection; the agent or seller accepts it with a time.
- QR and kiosk check-in, one QR per listing matched to the open home by time (Sprint 45 renamed the appraisal QR so
  the two are not confused).
- Since Sprint 45: several agents can help at one open; each check-in records the agent who registered it
  (`registered_by`) and creates an enquiry marked "Open inspection" or "Private inspection"; voice notes and tags on
  attendees.
- Vendor report: weekly enquiries, inspections, attendees, feedback and offers, with no buyer names or contact details.
  Private sellers choose whether attendees share their name with them.

Gaps: the seller of an agency listing cannot manage times; private times cannot be offered as bookable slots; buyers
who book or request (but have not attended yet) are not enquiries; there is no likelihood score, no buyer leads list
across listings, no per-listing report to download, and no view of what each agent brings in.

## What the leaders do

| Who | Strength | Weakness |
| --- | --- | --- |
| Mantis | QR and kiosk check-in for open homes and private inspections; registrations with reminders and follow-up of no-shows; vendor reports compiled automatically; contacts marked hot or warm with the reasons shown | Agent-run: the seller can't offer their own times; the score is hot/warm only, with no number to sort a list by |
| Rex, VaultRE, AgentBox | QR and kiosk check-in in their apps; open homes added from the phone | Agent only; reports are standard CRM exports; no buyer-facing booking of private slots |
| Openn (OFI) | Several ways to register (SMS link, QR, self-registration on a tablet) through to offers | A separate product; separate login from the CRM and the portal listing |
| Snug (rentals) | Buyers book open homes or request private appointments online; told about changes automatically | Rentals focus; no agent credit or buyer score |
| realestate.com.au, Domain | Buyers save inspection times to a plan; huge reach | The registration goes to the agent's CRM; no score, nothing for private sellers |
| Buymyplace, SaleByHomeOwner | Private sellers show their open times | Little beyond showing times: no check-in, no lead list, no report |

## 47.0 Packages and the website show what is built

Code check: the home page, /features, /agencies, /agents and the agency plan comparison already read from the feature
catalogue, so they update with each sprint (CLAUDE.md step 5, enforced by `FeatureCatalogueTest`). Private-seller
package cards do not: their lines are typed by hand in Admin → Pricing, so capabilities set on a package (AI photo
enhancements per listing, the enquiry phone number) and tools every seller gets (videos, social posts, previews,
open-home QR) never show unless someone types them.

- Each package card adds lines **generated from the package's own settings** (e.g. "20 AI photo enhancements,
  honestly labelled", "Your own enquiry phone number"), above the typed lines, with duplicates removed. Portals and SRE
  are already generated. This applies wherever packages show: Soldly's pages, agency storefronts, checkout.
- A test lists every package setting and fails if a new one is added without a line, so packages can't fall behind.
- **"Every package includes"** on the sell-it-yourself and buy pages, read from catalogue items marked for every
  package (only tools every private seller really has).
- The private-seller part of the catalogue is brought up to date with what sprints 44–46 built for sellers.

## 47.1 Inspection times: who manages them, private and group slots

- **Who manages the times (agency listings).** A switch per listing, "The seller can manage inspection times",
  **on by default** (agency can change the default in Settings). On: the seller adds, moves and cancels times in their
  seller view, and the agent is told of every change. Off: only the agency changes times, and the seller sees them
  (Wes: the agent coordinates with the seller). Private sellers always manage their own.
- **Group times (open homes).** Any number of people can book the same time; **unlimited unless a cap is set**. The cap
  shows "places left" and stops bookings when full (already built; now also offered to sellers).
- **Private times as bookable slots.** The seller or agent sets a window (e.g. Sat 9:00–12:00) and a slot length
  (15, 20, 30 or 45 minutes). Buyers pick a slot online. **A private slot locks as soon as one buyer books it**; the
  others stay open. Cancelling frees the slot. Buyers can still ask for another time (existing request flow).
- **Gap between slots** (0, 5 or 10 minutes) so private buyers don't meet at the door.
- Calendar file (.ics) and reminders for each booking, as today; the person managing times gets a short summary.
- Both the seller and the agency see the same calendar; nobody's change is silent.

## 47.2 Every attendee is a lead, credited to an agent

- Booking an open home, booking a private slot, asking for a private inspection and checking in all create or update
  one **enquiry per buyer per listing**, marked "Open inspection attendee" or "Private inspection attendee" (or
  "Booked" before the day), visible in the property's admin and back office (Wes).
- **Which agent, always kept** (Srini): every attendee and enquiry records the agent who registered or hosted it; this
  is never removed, so the agency can see who is active and what they bring in.
- **Agent activity** (agency view): per agent and date range: opens run, attendees registered, private inspections
  held, enquiries, average likelihood score of their buyers, follow-ups done, offers from their buyers.
- Duplicates are merged by email or mobile so one buyer is one lead.

## 47.3 Likelihood score

- Each buyer gets a **score from 0 to 100 for each listing**, with a band: **Hot** (70+), **Warm** (40–69),
  **Cold** (below 40). Always shown with **the reasons** (like Mantis), never as a black box.
- Built from signals we already hold, with plain weights the agency can see:
  - enquired (+10), asked for a private inspection (+5) or booked (+10), until they come;
  - attended (+15), came back a second time (+20), had a private inspection (+15), "Wants a second look" tag (+10);
  - their feedback: "Loved it" (+15), "Liked it" (+8), "Not for me" (−15); price "About right" or "Good value" (+10),
    "Seems too high" (−5); asked for the contract (+15);
  - the agent's hot / warm / cold mark (+15 / +5 / −10), not counted again when it is only what their feedback set;
  - new **buying position** tags (added in this sprint, also suggested from voice notes): pre-approved finance (+15),
    cash buyer (+10), needs to sell first (−10), just looking (−15);
  - made an offer on the listing (score 100);
  - after 21 quiet days, one point off a day, at most 20.
- The score is a guide for the agent. AI only suggests tags from voice notes (Sprint 45); it does not set the score.
- Buyers never see their score. The seller never sees scores tied to names.

## 47.4 Buyer leads dashboard and per-listing report

- **Buyer leads** page for agencies and agents (linked from Leads and from each listing), and for private sellers
  (their own buyers):
  - **search** by name, email or mobile;
  - **filters**: listing, agent, source (open inspection, private inspection, enquiry, booking), band, score range,
    date, followed up or not, tags;
  - sort by score or most recent; each row shows the reasons for the score and the next step (call, send contract,
    follow up).
- **Report per listing**, from the dashboard or the listing: **PDF** (for the vendor) and **CSV** (for the agency).
  - The PDF has counts, weekly trend, feedback, bands and comments. **No email or phone, ever.**
  - Names only when the **seller privacy switch** is on.
  - The CSV includes contact details and is for agency staff only. Every download is written to the audit log.
- **Seller privacy switch** (agency listings): "Show buyers' names to the seller", **off by default**. Off: the seller
  sees counts, bands and feedback with no names. On: names too. **The seller never sees email or phone** either way.
  Private sellers see their own buyers in full (they are the ones following them up), except buyers who chose to keep
  their details private at check-in.

## 47.5 Checks and the website

- Tests: slots lock on booking and free on cancel; caps; seller-managed times on and off; attendee and booking
  enquiries with the agent kept; score signals and reasons; filters and search; PDF without contact details; CSV
  staff-only and audited; privacy switch.
- FeatureCatalogue: seller-managed times and private slots; likelihood score with reasons; buyer leads dashboard and
  reports.

## Decisions (owner, 16 Dec 2026)

1. Sellers manage inspection times on agency listings by default; the agency can change its default and each listing.
2. Score weights as above; agencies see them with every reason, and can't edit them in this sprint.
3. Private sellers see their own buyers' contact details, except buyers who kept them private at check-in.

## Verification (47.5)

| Item | Code | Tests |
| --- | --- | --- |
| Package lines from settings; every-package list; seller catalogue | `PackageIncludes`, `SellerPackage::toPublicArray`, `FeatureCatalogue::everyPackage`, `price-cards.tsx` | `PackageIncludesTest`, `SellPagesTest`, `package-lines.test.tsx` |
| Seller-managed times: agency default, per listing, vendor page, agent emailed | `InspectionSlots::sellerManages`, `InspectionsController::sellerTimes*`, `VendorPageController::addTimes/cancelTime` | `InspectionSlotsTest`, `inspections.test.tsx` |
| Private slots: window, lengths, gaps, clashes, lock on booking, free on cancel, withdraw | `InspectionSlots::offer/withdraw`, `Inspections::book` (row lock), `Inspection::placesLeft` | `InspectionSlotsTest` |
| Open homes unlimited unless capped | `Inspection::placesLeft` | `InspectionSlotsTest` |
| Bookings, requests and visits as one lead, agent kept | `Inspections::inspectionEnquiry` | `BuyerLeadsFromInspectionsTest`, `AttendeeEnquiriesTest` |
| Agent activity | `AgentActivity`, `AgentActivityController` | `BuyerLeadsFromInspectionsTest`, `agent-activity.test.tsx` |
| Likelihood score with reasons, buying-position tags, daily rescore | `BuyerScores`, `AttendeeNotes::TAGS`, `soldly:leads:score` | `BuyerScoresTest`, `inspections.test.tsx` |
| Buyer leads: search, filters, sort, next step | `BuyerLeads::search`, `BuyerLeadsController`, `buyer-leads.tsx` | `BuyerLeadsDashboardTest`, `buyer-leads.test.tsx` |
| Vendor PDF without contact details; names switch; team CSV audited | `BuyerLeads::pdf/csv`, `sellerNames`, `VendorPageController::report` | `BuyerLeadsDashboardTest` |
| Linked from Inspections and each listing's report | `inspections/index.tsx`, `inspections/report.tsx` | `inspections.test.tsx` |
| Website | `FeatureCatalogue` (sprint 47 items) | `FeatureCatalogueTest` |

Privacy: bookings are now enquiries, so the privacy search, export and delete include them (`RetentionAndPrivacyTest`).
