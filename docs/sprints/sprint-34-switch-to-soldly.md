# Sprint 34: Switch to Soldly

Status: 34.1 approved by the owner on 13 December 2026 (to be built before Sprint 33, so Real
Estate Geelong can leave MRI by 19 December). The rest of Sprint 34 is specified after Sprint 33.

## What we have today

- **Listing import (Sprint 5).** Upload or fetch a REAXML file. A dry run comes first, agents are
  matched by email, photos and floor plans are copied, portal unique IDs are kept (so the portals
  update the same ad), and the import can be undone for 7 days. Gaps: sold and leased listings are
  skipped, agents not yet on the team can't be invited from the import, and imported listings
  stay drafts with no way to go live except buying a package, which is the private-seller path.
- **Contact import (CSV).** Columns are guessed and can be changed, a dry run shows new and
  merged contacts, consent is respected, and the import can be undone for 7 days. Gaps: no other
  phone, address, tags, agent or "first contact" date, so a CRM's export loses detail.
- **CRM sync (Sprint 14).** Two-way sync with MRI Vault (VaultRE), MRI Eagle, Rex and AgentBox.
  This needs each vendor's API approval and keeps the old CRM in step. During a move it must be
  switched to "Soldly only", or every imported record is written back to the old system.
- No single place that shows an agency, or Soldly's team, how far a move has got.

## Market leaders

| | Mantis | Rex | MRI Vault | Reapit Sales (Agentbox) |
|---|---|---|---|---|
| Moving in | Through their onboarding team | Through their onboarding team | Through their onboarding team | Five migration options, including from Rex, Vault and Box+Dice |
| What the agency sees | Emails with the support team | Same | Same | Same |

**Where they fall short** (as far as their public pages show): a move is a service ticket. The agency waits, can't see progress,
can't check a sample first or undo, and often loses sold history (the proof agents use to win
listings) or consent records.

## 34.1 Move from MRI (and any CRM), self-service with Soldly's team watching

**For the agency: one page, "Move to Soldly" (`/agency/move`)**

1. **Where from.** MRI Vault, MRI Eagle, Mantis, Rex, Agentbox or another system, and the date
   the old system ends. Soldly shows what to ask the old provider for, plus a ready-made email:
   a REAXML file of all listings including sold and leased, with photos; a CSV of all contacts
   with their marketing consent; and a staff list.
2. **Team.** Agents found in the files who aren't on the team yet can be invited in one step.
   When they accept, the listings and contacts that were theirs are assigned to them.
3. **Listings.** The existing REAXML import, now also bringing **sold and leased listings as
   history**: shown on agent and agency pages as results, never sent to the portals, and with no
   emails or alerts. Sold price and date come from the file; the price stays hidden unless the
   file says to show it.
4. **Contacts.** The existing CSV import, now also with other phone, address, tags (the old
   CRM's categories), the agent who looks after the person, and the date they were first added.
5. **Go live.** Listings that were current in the old system go live together on the move date
   once the principal confirms, after the same checks as any listing (wording, details, photos,
   NSW and ACT documents). They don't need a new package: they were already signed with the old
   system. Portal unique IDs are kept, so realestate.com.au and Domain update the existing ads
   rather than create duplicates. Any listing that fails a check is listed with the reason.
6. **Switch-over checklist.** Portals now fed by Soldly (link to Portals), website links and
   domain, email and phone forwarding, team trained, final export from the old system kept,
   old system cancelled. Each item is ticked, with a date.
7. **Old CRM sync.** If the old CRM is connected through the API, "Stop sending to MRI" sets the
   connection to take nothing back to MRI while the move runs, and "Disconnect" ends it.

**For Soldly's team: `/admin/moves`.** Every agency that is moving: source, days until the old
system ends, which steps are done, counts (agents, listings, sold history, contacts, live),
anything that failed, and a reminder when the end date is close and steps are open.

**Rules**
- Nothing goes to the portals until the principal presses "Go live".
- Every step can be repeated: re-running a file updates rather than duplicates.
- Imports keep their 7-day undo, now including sold history.
- Sold history never triggers alerts, campaigns or emails, and is never sent back to an old CRM.
- Everything is audited.

**Tests:** sold history imported and silent, agents invited and given their listings on joining,
contact extra fields, go live with checks and kept unique IDs, checklist and dates, admin list,
stopping the CRM sync.

## Later in Sprint 34 (to be specified after Sprint 33)

Direct imports through the vendors' APIs (contacts, notes, tasks, appraisals and history without
files), importing open-home and enquiry history, a free trial that starts with the move, and
assisted moves where Soldly's team runs the steps for the agency.
