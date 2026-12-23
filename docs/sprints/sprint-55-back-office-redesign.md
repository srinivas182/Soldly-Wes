# Sprint 55: back-office redesign, wave 1 (daily work)

Owner, 23 Dec 2026: make every agency and agent page easy and professional, aiming for 10/10. Previews
approved for New leads, Inbox, Pipeline, Contacts, Inspections and Team. Agency and agent pages share one
design and, where the data is the same, one page; agents see only their own work.

## Market check

- Mantis: long single-column lists, settings mixed into work pages, no detail panel.
- Rex: dense tables with a side panel; powerful but crowded, many clicks to act.
- VaultRE and AgentBox: tables with filters; actions hidden in menus.
- realestate.com.au Ignite and Domain Agent Admin: lead lists with a detail view, no reply timer.

What we take: Rex's list-plus-detail panel and summary numbers. What we add: the reply timer, a suggested
next step, one-tap actions in the panel, and the same layout on every page.

## Shared building blocks (55.1)

`resources/js/components/soldly/workspace.tsx`: StatStrip (summary numbers), FilterTabs (one tab style),
Toolbar, MasterDetail (list and detail panel), Pill, Fact, Initials, DetailCard, PageNote (settings at the
foot of a page), and the button styles.

## Sub-sprints

- 55.1 Building blocks and New leads: numbers at the top, Sellers/Buyers/Messages/Overdue tabs, sort,
  short list, the chosen lead in full with where it came from, what they said, a suggested next step,
  actions and its history.
- 55.2 Inbox. 55.3 Pipeline. 55.4 Contacts. 55.5 Inspections. 55.6 Team and lead routing.

Tests: new-leads.test.tsx, NewLeadsTest (stats and history).

## 55.2 Inbox

Numbers at the top (needs a reply, waiting on the buyer, longest wait, reply target); the response target
and AI buyer assistant settings moved to the foot of the page; conversations as cards with initials and the
wait; the open conversation has a clear header (type, what it's about, status, assignee, Mark done); an
"About" panel beside it with email, mobile, marketing consent and actions (Call, Make a seller prospect,
Record an offer, Open contact). Seller inbox unchanged apart from the shared styles.

## 55.3 Pipeline

Board and List as one switch in the header; the forecast box replaced by four numbers (open prospects,
weighted commission, appraisals booked, next step overdue); filters on one line; Sold folded away on the
board ("Show Sold"); cards show the expected price, a "Next:" step and a red edge when overdue; columns on a
quiet grey; Proposal template and Authority register moved to the foot of the page.

## 55.4 Contacts

Agency: Import and Export in the header (import opens on demand), Sellers/Buyers/Others tabs with counts,
search and agent on one line, a table with who looks after each person, when they were last in touch and
marketing consent, a side panel with Call, Email, Open full page and Make a seller prospect, and the "who
sees which contacts" setting at the foot of the page. Agent: the same tabs (Mine, Whole team), inline
search and the same rows with initials and type.

## 55.5 Inspections

Numbers at the top (coming up, buyers booked, came in the last two weeks, private requests waiting); Coming
up and Last two weeks tabs; inspections grouped by day as rows with the time, home, kind, booked bar and a
Run sheet (or Follow up) button; requests and "helping at today's opens" beside them; the add form opens
from "+ Add inspection times" (open by default when there are none); "who manages the times" at the foot of
the page. Used by agency, agent and seller.

## 55.6 Team and lead routing

The Team pages as one row of tabs (People, Lead routing, Earnings and splits, Text numbers, Network agents,
AI credits) instead of loose buttons and a link; numbers at the top (people, agents, waiting to accept,
places left); one table of people with role, plan and who pays, with pending invitations in the same table;
"+ Invite people" opens the form; agents' plans below; "agents who join from now on" at the foot of the
page. Lead routing: the same tabs, and each agent's row shows whether they take leads, their suburbs and
their limit at a glance, with Edit to open it.
