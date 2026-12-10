# My day, tasks, calendars and earnings (Sprint 14.4)

"My day" is the agent's home page at `/agent` (mockup 04). It shows, in order:
- the next inspection, with "Running late?" (10, 15 or 20 minutes). The agent sees the exact text
  booked buyers will get before it's sent, and it goes out through the existing inspection
  messages (email and SMS);
- what to do now (the Sprint 6 and Sprint 11 actions);
- today's timeline: open homes, private inspections, appraisals, auctions, settlements and the
  agent's own calendar, with call, text and directions buttons;
- tasks (overdue, today and coming up), with add, tick-off and repeat;
- pipeline and listings;
- earnings at the agent's split;
- calendar connections.

## Tasks

- `tasks` belong to an agency and a person. They can be about a contact, listing or prospect, and
  can repeat daily, weekly, fortnightly or monthly. Ticking off a repeating task makes the next
  one.
- They're added from "My day" (typed, or spoken where the browser supports it), and from contact
  and prospect pages.
- Routes: `/agent/tasks` (an agent's own tasks) and `/agency/tasks` (principals and admins).
- They sync with the agency's CRM where it has tasks: Rex reminders and VaultRE tasks. Eagle's
  partner API has no tasks.

## Calendars (decision 5)

- Google Calendar (the `calendar.events` scope) and Microsoft 365 (`Calendars.ReadWrite`), both
  ways, every 5 minutes (`soldly:calendar:sync`).
- Agents connect at `/calendar/{google|microsoft}/connect`. Tokens are kept encrypted.
- Their own events come in as busy times. Titles of private events are never stored.
- Soldly's appointments for the next 60 days go into the calendar: open homes, private inspections
  and appraisals. They're updated when they change and removed when cancelled. An event the agent
  deleted in the calendar isn't put back.
- An appraisal moved in the calendar moves in Soldly. An inspection moved there becomes a task,
  because booked buyers are told only when it's moved in Soldly.
- Busy times stop clashing bookings: appraisals, open homes, moves and accepted private inspection
  requests (`CalendarSync::ensureFree`).
- When access is withdrawn, the connection shows "Connect again".
- Before launch: Google's app verification for calendar access, and Microsoft's publisher
  verification. Until the client IDs are set, both show as "available soon".

## Earnings (decision 6)

The figures come from the pipeline:
- weighted forecast;
- under contract (under offer);
- unconditional (sold);
- settled this financial year, from 1 July.

The agent's take-home uses the split the principal sets on `/agency/earnings` (linked from Team),
with history kept in `commission_splits`. There's a CSV export. Tracking only: no invoices or trust
accounting.

## Offline

`public/sw.js` keeps the last copy of `/agent` (page and Inertia response), always fetching fresh
first, so "My day" can be read without a signal. Nothing else is cached, and the copy is deleted
when the agent signs out.
