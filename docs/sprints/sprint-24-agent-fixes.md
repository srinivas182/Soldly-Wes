# Sprint 24: fixes from the agent manual

The agent user manual (v1.0, December 2026) walked every agent screen as Sam Reid, sales agent at
Northbank Property. It covered the whole Get Help job flow, with a private seller and the principal
playing their parts. It found 21 observations (G-01 to G-22; G-18 turned out to be a test-script
issue and was dropped). This sprint fixes the ones in the product. Each sub-sprint is one PR.

| Sub-sprint | Observations fixed |
|---|---|
| 24.1 My day and the Inbox | G-01, G-02, G-03, G-04, G-05, G-07, G-15 (demo), G-21 |
| 24.2 Listings, inspections, proposals and campaigns | G-06, G-08, G-09, G-10, G-22 |
| 24.3 Get Help jobs | G-11, G-12, G-13, G-14, G-16, G-17, G-19, G-20, G-23 |

## 24.1 My day and the Inbox

**Problems.**
- G-01: the pipeline's Source filter listed buyer-conversation sources added in 23.2 (Offer,
  Inspection booking, ...), which seller prospects never have.
- G-02: a buyer's booking (or an offer taken by phone) opened a conversation in "Needs a reply",
  although there was nothing to answer. My day said "3 buyers waiting" while the Inbox said 7. The
  lead also moved to the next agent after 15 minutes because nobody "replied".
- G-03: My day showed inspection times in the device's time zone, while the inspection pages and the
  texts buyers get use the property's. From Sydney in summer, a Queensland open home showed as
  "5:30 pm" next to "4:30–5:00pm" on the same screen.
- G-04: "1 enquiries this week", "1 minutes" and similar.
- G-05: "Upcoming inspections" on My day listed every inspection in the agency, including other
  agents' and private sellers'.
- G-07 (demo data): a prospect said "Added by the team" and "Website appraisal request" at once.
- G-15 (demo): Get Help could not save a card in the demo, so no job ever reached an agency.
- G-21: Campaigns showed dates as "2026-12-12".

**Market leaders.** Rex, VaultRE and AgentBox show appointments in the office's time zone and only
the agent's own diary by default. realestate.com.au and Domain enquiry inboxes only count messages
that need an answer; booking confirmations are activity, not enquiries. Mantis puts open-home
registrations in the same inbox as enquiries, which is the confusion we had.

**What we build.**
- Seller-prospect sources only on the pipeline filter (and validation).
- A new conversation starts as "Waiting on the buyer" and only moves to "Needs a reply" when the
  buyer writes. Leads don't move while nothing needs an answer, and when the buyer does write, the
  agent gets the full reply time from then.
- My day sends each time with its property's time zone (appraisals: the agency's state) and shows
  it in that zone.
- Upcoming inspections on My day: the agent's own listings and the inspections they host.
- Plurals on My day, the price coach and the Get Help answer time.
- Demo: the stand-in for Stripe returns a checkout session's metadata when it is read back; the demo
  prospect's source matches what it says.
- Campaign dates read "12 Dec 2026".

**Tests.** `AgentDayFixesTest` (pipeline sources; a booking needs no reply and keeps its lead, a
later question restarts the clock; My day scope and time zones; demo metadata), updated
`OneEmailPerLeadTest`, `price-coach.test.tsx`.

## 24.2 Listings, inspections, proposals and campaigns

**Problems.**
- G-06: agents could not open or edit their own listings. The Studio was only in the agency area,
  which needs a principal or admin. My day's listing links went to a page that didn't exist.
- G-08: a listing authority prepared before the proposal was sent ignored the draft proposal (price,
  comparable sales and marketing plan), and could not pick it up later.
- G-09: the vendor report's "This week so far" stopped at midnight, so today's enquiries were
  missing (the listing said 1 enquiry this week, the report said 0).
- G-10: marking a booked buyer "Came" didn't add them to "Who came", so attendee numbers, feedback
  requests and the vendor report missed them.
- G-22: an open-home campaign whose only channels were Facebook and Instagram was created, and the
  agent emailed, even with no social account connected. The campaign page was empty, and approving
  it sent nothing.

**Market leaders.** In Rex, VaultRE, AgentBox and Mantis, the listing agent edits their own
listings; principals can restrict publishing. Rex and VaultRE carry the appraisal and proposal into
the agency agreement. Vendor reports in Rex and Mantis are live to the minute. Open-home attendance in
Rex and Inspect Real Estate counts both registrations and "attended" marks.

**What we build.**
- Listing Studio for agents, for listings they lead: the same editor, photos, AI help, marketing and
  status changes as the agency area, under `/agent/listings/{id}/edit`. My listings links to it.
- The authority starts from the latest proposal (sent, accepted or draft), and has "Copy from the
  proposal" until it is sent.
- The vendor report preview covers the last seven days up to now.
- "Came" records an attendance (method "marked"); changing it back removes that attendance.
- A campaign is only created when it has somewhere to go. When the channels need a social account
  that isn't connected, nothing is created, and the campaign settings say which accounts to connect.

## 24.3 Get Help jobs

**Problems.**
- G-11 (high): agents' licence numbers couldn't be entered anywhere, so no agent could be switched
  on for Get Help jobs. Ticking "Does jobs" failed with no message on the page.
- G-12: on the principal's Get Help settings, both suburb pickers were labelled "Suburbs you want to
  buy in". A radius saved "Saved." without an office suburb, while the area still showed "not done
  yet".
- G-13: a seller on an agency's storefront was told to "start a listing" on Get Help, although they
  had one.
- G-14 (high): job times were entered in the property's time zone but shown in Sydney time: a
  Queensland seller booked 10am and saw "11:00am".
- G-16: agent and agency job pages used the seller's wording, such as "Waiting for you to sign the
  task agreement" (it is the seller who signs).
- G-17: with one signer, the signing page said both "We will send the signed copy once everyone has
  signed" and "Everyone has signed".
- G-19: an accepted "Host an open home" job didn't put the open home on the listing, so buyers
  couldn't book it and check-ins weren't linked.
- G-20 (high): "Mark done" was accepted a week before the job, and the seller was told it would
  confirm by itself after 48 hours, so she could be charged for an open home that hadn't happened.

**Market leaders.** Airtasker and hipages only let a job be marked complete after its date, and auto
release funds only after that. Rex and VaultRE keep each agent's licence on their profile, shown on
documents. Hosted-open-home services (Inspect Real Estate, Openn) put the open home on the listing
and the portals when it is booked.

**What we build.**
- Licence number, state and expiry on My brand (agent) and on the Team page (principal). The licence
  shows in the signature, and the Get Help error now appears on the page.
- Get Help settings: plain labels ("Suburbs you work in", "Your office suburb"); a radius needs an
  office suburb, with a clear message.
- Storefront sellers: Get Help explains that their agency looks after their sale, with a link to
  contact it.
- Every job time shows in the property's time zone (seller, agent and agency pages, emails).
- Status wording for each side: the agency sees "Waiting for the seller to sign the task
  agreement", "Done: waiting for the seller to confirm", and so on.
- Signing page: one line when everyone has signed.
- A booked "Host an open home" job puts the open home on the listing at the job's time, hosted by
  the agent; it moves or is cancelled with the job.
- "Mark done" is refused before the job's start time, and the 48-hour auto-confirm runs from the
  later of "marked done" and the job time.
- G-23 (found while capturing the manual): an urgent job's "answer by" time could fall after the job
  started (a 2:45pm job said "answer by 3:00pm"). It is now at most 15 minutes before the start.

## 24.4 Saving a proposal or authority

**Problem.** G-24 (found while capturing the manual): after **Save** on a proposal or a listing
authority, **Send** stayed greyed out with "Save your changes first" until the page was reloaded,
because the form still compared itself with the values it was opened with. The Get Help job page also
showed the "mark it done once the job has happened" message twice.

**Market leaders.** Rex, VaultRE and Mantis enable sending as soon as a document is saved.

**What we build.** After a successful save, the saved values become the form's starting point, so
Send is ready at once. One error line on the job page.

**Tests.** `proposal.test.tsx`.
