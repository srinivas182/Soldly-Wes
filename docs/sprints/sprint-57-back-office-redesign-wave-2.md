# Sprint 57: back-office redesign, wave 2

Owner, 23 Dec 2026: same shared building blocks as wave 1 (docs/sprints/sprint-55-back-office-redesign.md)
for the rest of the daily work. Market check as in sprint 55: Rex and VaultRE dashboards are tiles plus long
lists; Mantis has no dashboard to speak of. We lead with the numbers that need action, then today's work.

## 57.1 Dashboard and My day

Agency dashboard: date, New leads and Open the inbox in the header; four numbers (needs a reply first); today's
actions and waiting buyers beside today's inspections; the week's numbers; portal status below.
Agent My day: a greeting with the date, Who to call and Open the inbox in the header; four numbers (buyers
waiting, people to call, tasks due, inspections); the work in one column (next inspection, actions, waiting
buyers, who to call, tasks, timeline) with the helpers beside it (morning brief, notes, today's inspections,
availability); pipeline, earnings and calendars below.

## 57.2 Listings and Offers

Listings: numbers (listings, enquiries this week, with an inspection booked, need attention from the coach),
status tabs built from the listings themselves plus Rentals, search by address or agent, one table with a
status pill and small row buttons (Vendor report, Phone line or Applications, Promote).
Offers: "Record an offer" in the header, numbers (listings with offers open, offers so far, to answer or
waiting, sealed), each listing shows whether it takes online offers and its closing date beside "Open the
offers room"; the offer settings fold away under "How this listing takes offers".

## 57.3 Who to call, Bookings, Approvals, Appraisal requests, Lead routing

- Who to call: numbers (to call today, planned this week, with a mobile, email only); the list beside
  "Coming up this week"; each person with initials and the main reason first.
- Bookings: numbers (coming up, appraisals, need marking, booking link live); bookings first, "Your booking
  times" opens on demand.
- Approvals and Appraisal requests: numbers at the top.
- Lead routing: numbers (agents taking leads, rules, leads in 30 days, time to reply) and one part at a time
  (Agents, Rules, Test the rules, Recent leads, Last 30 days, Appraisal requests) instead of one long page.

Tests: bookings.test.tsx, routing.test.tsx.
