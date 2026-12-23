# Sprint 59: HQ back office redesign

Owner approval: 23 Dec 2026 ("go ahead and finish"), after the preview images
(command centre, work queue, agencies, revenue and billing, new menu).

## Why

HQ had 25 pages in one flat menu that scrolled. What was waiting for someone was spread over nine
pages (agency licences, enquiries, trust reports, reported reviews, Get Help problems, failed
payments, website requests, apps and templates). The overview showed four numbers and a short list,
and there was no single place to see everything about one agency.

## Market check

- **Mantis** (HQ is an agency-facing CRM; its own admin is not shown to customers): support works
  from email and a shared inbox, not one queue with due dates.
- **Rex, VaultRE, AgentBox**: tenant admin consoles are lists per object (offices, users, billing)
  with no "what's waiting for me" view across them.
- **Stripe dashboard / Intercom / Linear** (best practice for operator back offices): one inbox
  with filters and counts, a detail pane with the next action, a search that finds any customer or
  invoice, and a home page of trends plus what needs a person.

Soldly takes the operator pattern: one work queue with due dates and owners, an agency panel, Ctrl K
search, and a command centre.

## Sub-sprints

### 59.1 Menu and "Find anything"
- Seven groups that open and close (Today, Customers, Money, Trust, Product, Website and growth,
  Platform), each showing the number waiting inside it. The badge reads HQ.
- Counts on Agencies (licences to check), Enquiries and demos, Website requests, Billing and
  payments (failed or paused), Trust and safety, Apps and developers, Design and templates.
- "Find anything" (Ctrl K): agencies by name, legal name, licence, ABN or email; people by name or
  email; invoices by number or buyer email. Staff only; the words searched are never logged.

### 59.2 Work queue
- One list of everything waiting, most urgent first: licences (agency and buyer's agent), new
  enquiries, demos in the next 7 days, trust reports, reported reviews, Get Help problems, failed
  or paused payments, website requests to quote or start, apps and templates to review.
- Each item: what it is, when it is due (overdue, today, soon, later), what to do, the facts, a link
  to the page where it is done, and a one-click action where one is safe (verify a licence).
- Assign an item to someone at HQ, or "Assigned to me".

### 59.3 Command centre
- Greeting with how many things are waiting and overdue; four trend cards (monthly recurring
  revenue, paying agencies, trials ending in 7 days and how many have no card, churn).
- Top of the work queue with actions; trials ending soon; platform health (email, AI, backups,
  portal feeds); this month's funnel.

### 59.4 Agencies and the agency panel
- Filter tabs with counts (All, Paying, On trial, Needs attention, Licence to check, Left), search,
  and a health score per agency (sign-ins, listings live, replies on time, payment; under 50 means
  call them).
- Selecting an agency opens a panel: plan and next invoice, team, listings, reply time, AI credits,
  principal, recent activity, and actions (message, change plan, extend trial, licence). Opening
  the agency's own back office stays with the existing support access the agency grants
  (Sprint 34.5), so HQ never sees agency data without the agency's say-so.

### 59.5 Money
- Revenue and growth gets the 12-month chart, where the money comes from this month, and money owed.

### 59.6 The rest
- Trust, Product, Website and Platform pages get the stats strip, filter tabs and one main action,
  like the agency back office.

## Tests
`tests/Feature/Hq/*`, `navigation.test.ts`, page tests for each new page.
