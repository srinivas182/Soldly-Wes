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
