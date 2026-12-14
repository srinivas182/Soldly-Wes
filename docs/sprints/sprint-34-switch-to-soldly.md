# Sprint 34: Switch to Soldly

Status: 34.1 approved by the owner on 13 December 2026 and built (PR #184). 34.2 to 34.5
specified and approved on 14 December 2026, to be built in that order.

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

## The rest of Sprint 34

What the market leaders do today (their public pages, December 2026):

| | Mantis | Rex | Reapit Sales (Agentbox) | Soldly after 34.1 |
|---|---|---|---|---|
| Who moves the data | Do-it-yourself import of contacts, notes and listings for free, or their paid onboarding service (advertised as a $1,100 saving when it was free) | Their team runs it: discovery, demo, proposal, migration, onboarding, go-live | Their data team extracts, transforms and loads it; records added to the old CRM after the extract date are left out | The agency does it from files, with Soldly's team watching |
| Trial | Free trial | No free trial listed (Capterra) | Demo, then onboarding | Set by HQ per package, from sign-up; the data has to be moved by hand first |
| What the agency sees during the move | Emails with the onboarding team | A migration plan from their team | Weekly project calls (Reapit) | A live progress page |

**Where they fall short:** the agency can't move itself without losing detail (notes, tasks,
history) unless it pays for a service. A migration is a snapshot: anything entered in the old
system after the extract is lost, or re-keyed by hand. Trials start before the data is in, so
the agency judges an empty system. When the vendor's team does the work, the agency can't see
what was done in its account.

**What we propose:** the agency drops in whatever its old system exports, and Soldly recognises,
cleans, maps and previews it, in three screens and for free, without needing the old vendor's
approval; the trial is then spent with the agency's own data. Bring in
open-home and enquiry history. When the agency wants help, Soldly's team works inside its account only with the principal's
permission, for a set time, with every action shown to the agency.

### 34.2 Bring your data: any system, any export, three screens, free

Owner decision (14 December 2026): agencies must find moving to Soldly remarkably easy, and it is
free. It must not depend on the old vendor approving an API connection: they compete with us and
may refuse. So the agency brings its own export, in whatever format it has, and Soldly does the
rest. (An API connection, where an agency already has one, stays an optional extra for later.)
We do not log in to the old system with the agency's password: that would mean holding a
competitor's credentials and reading its screens, which is insecure, likely against its terms,
and breaks when its screens change.

**Three screens** (`/agency/move/import`, linked from the move page and from agency setup):

1. **Where are you coming from?** One tap: MRI Eagle, MRI Vault, Rex, Agentbox, Mantis or
   something else. Soldly then shows what to export (contacts with marketing consent,
   listings including sold, notes), and the ready email asking the old provider for it.
2. **Drop your files here.** One box takes everything at once: CSV, Excel (.xlsx), a ZIP of
   several files, REAXML (.xml) and contact cards (.vcf). Optional blocks show what's still
   missing ("Got notes too? Add them"). Soldly, on its own:
   - **recognises** each file (contacts, listings, notes, or "not sure": one tap to say which),
     and the system it came from;
   - **maps the columns** from a template for that system, learned from every agency that moved
     from it before (column names only, never anyone's data), and checks each match against the
     values. Only when a column is still unclear does Claude suggest a match, from the column
     names alone, and the agency confirms it (see "Accuracy is the promise");
   - **cleans** the data: one format for phone numbers, emails checked, names joined, duplicates
     inside the files and against existing contacts merged, agents matched to the team, consent
     kept;
   - **previews** it with real names and addresses: "2,140 contacts (312 merged with ones you
     have), 46 listings for sale, 380 past sales, 1,920 notes". A short "Check these" list
     appears only when something needs a decision (an agent not on the team: invite them or give
     their listings to someone; a column we couldn't match; a file we couldn't read).
3. **Bring it all in.** One button. It runs in the background with a progress bar; the agency can
   leave the page. A summary follows, with **Undo** for 7 days (everything, in one press).

Spreadsheets of listings become REAXML inside Soldly, so they follow the 34.1 rules exactly:
current listings wait as drafts for "Go live together", sold and leased ones arrive as silent
history. Notes are added to the contact's timeline. Correcting a column match teaches the
template, so the next agency from the same system needs fewer clicks.

**Accuracy is the promise (owner, 14 December 2026).** One wrong mapping would cost the agency's
trust, so the import never guesses silently. The rules:

1. **Every column is either certain or confirmed.** A column counts as certain only when its name
   is a known one *and* its values prove it (a column called "Mobile" must hold Australian mobile
   numbers; "Email" must hold emails; dates must read as dates). Anything else, including every
   suggestion from Claude and every learned template the values don't back up, is shown as
   "Please confirm" and nothing is brought in until the agency taps confirm.
2. **Nothing is dropped.** A column with data that isn't matched is kept on each record ("From
   Rex: Buyer budget: $650k") unless the agency chooses to leave it out. A value that can't be
   cleaned (a phone number that isn't one) is kept as written and listed, never thrown away.
3. **Every row is accounted for.** The preview adds up exactly: rows in = brought in + merged +
   left out, with the reason for each one left out, and a download of those rows.
4. **Ambiguous values are asked, not assumed.** If a file's dates could be 3 February or
   2 March, Soldly checks the whole column; if it still can't tell, it asks once.
5. **Merging is exact.** Two records join only on the same email or the same mobile. A note
   finds its contact only by email, mobile, or a name that matches one person exactly;
   otherwise it is listed, not attached to the wrong person.
6. **Checked after, too.** When the import ends, Soldly reads every record back and compares it
   with the file, field by field, and shows the result: "2,140 of 2,140 contacts match the file
   exactly". Any difference is listed and the whole import can be undone for 7 days.
7. **Proven on real exports.** We test with real (anonymised) exports from each system named on
   screen one. Until a system's sample passes every check (it is then added to
   `IMPORT_VERIFIED_VENDORS`), every column matched from its files is shown for the agency to
   confirm, even ones whose names and values agree.
8. **Rows that don't line up are never read shifted.** A row with more or fewer values than the
   file has columns (usually a stray comma) is named, and is only left out once the agency agrees.
9. **All or nothing.** If an import stops part-way, what it had brought in is taken back out.
10. **Consent is never inferred.** Only a clear "yes" in a marketing column records consent; any
    other answer is kept on the record as written, with no consent.

**Limits and safety:** files up to 50 MB each and 100 MB together; a ZIP is opened in memory
(no file paths used from it, at most 50 files inside); up to 20,000 contacts per file; spreadsheet
formulas are never run. Nothing is sent to anyone, and nothing goes to the portals, until "Go
live".

**Where the market leaders fall short here:** Mantis lets agencies import contacts, notes and
listings themselves, otherwise it sells an onboarding service (it once advertised waiving it as a
$1,100 saving); Rex and Reapit run the migration for the agency through their own teams, over weeks,
from a one-off extract. None let the agency drop its own export of any shape and see it clean,
matched and previewed in minutes.

### 34.3 Open-home and enquiry history

- **Two more optional blocks** in the 34.2 import (and the API where an agency has one): open-home attendees (person, home,
  date, interest) and past enquiries (person, home, date, message).
- They appear on the contact's timeline and the listing's history, and count in "who to call" and
  the AI lead brief ("came to two open homes at 12 Bay St in March"). They do not count as new
  enquiries in reports, plans or alerts, and never send anything.
- Each person is matched to an existing contact by email or mobile, or created, following the
  same consent rules as the contact import (no marketing consent from history).
- **Built (34.3):** history is kept as contact activities ("Came to an open home (from your old
  system)", "Enquired (from your old system)"), never as conversations, so it can't count as an
  enquiry, start a plan or send anything. It links to a listing only when the address, written
  either way, is exactly one listing's; otherwise it stays on the timeline with the address as
  written. A row without a home or a readable date is left out with the reason. The listing's
  history shows on the agent and agency "Buyer interest" page, never in the vendor report. It
  comes in once the import's listings are in, and the read-back check counts it.

### 34.4 Move in one click from sign-up, within the trial

Owner decision (14 December 2026): the trial length is set by HQ on each package (Admin → Plans
and pricing, already there, up to 90 days) and counts from sign-up. The move must be one click
from the existing system, so the agency can try Soldly with its own data.

- **At sign-up**, agency setup gains a step: "Coming from another system?" Pick MRI Vault, MRI
  Eagle, Rex, Agentbox, Mantis or another, then either connect it (the CRM's API key, with a
  link to how to get one) only if it already has one, or go straight to **"Bring your data"**
  (34.2) and drop in its export. Skip is always there. The move page then shows progress as usual.
- **The trial and the move together:** the move page and billing page show "Your trial runs to
  <date>". The existing reminders (7 days and 1 day before) now also say how far the move has
  got.
- **HQ can extend one agency's trial** with a reason (Admin → Agencies), for a move that is
  waiting on the old provider. It is audited and shown to the agency.
- **Built (34.4):** the setup page asks "Coming from another system?" once (answer or skip).
  Choosing a system records the move and goes straight to "Bring your data" with that system
  chosen, or to the CRM connection page if the agency says it has an API key (Rex, MRI Vault,
  MRI Eagle, Agentbox). The move page shows the trial end date. Trial reminders add "Your move
  from Rex: 3 of 6 steps done, with 2,140 contacts brought in". HQ extends a trial by 1 to 60
  days with a reason: the reason shows on the agency's billing page, reminders count down again
  from the new date, and if a card is already on file Stripe's first charge moves too.

### 34.5 Assisted moves: Soldly's team does it with the agency watching

- On the move page the principal can press **"Ask Soldly to do it"**, name what they want done,
  and give Soldly's team access to their account **for 7 days** (renewable, and ended at any time
  with one button).
- **Support access** (owner decision: move steps only): a Soldly team member with the support role opens the agency's back office
  as a named "Soldly support" user, never as one of the agency's people. A banner shows on every
  page for them. They can do the move steps (imports, team invites, matching agents, go-live
  checks) but **not** go live, change billing, approve ads, send newsletters or texts, or export
  contacts. Those stay with the principal.
- **The agency sees everything:** each action appears on the move page as "Soldly support (Jade)
  imported 2,140 contacts", and in the audit log. When access ends, a summary is emailed to the
  principal.
- **For Soldly's team** (`/admin/moves`): the assisted moves queue, who is working on each, the
  agency's notes, days left on access, and a "Request more time" button.
- **Price:** free while we launch (owner decision, 14 December 2026). HQ can set a price later
  (one-off, added to the first invoice).
- **Built (34.5):** "Ask Soldly to do it" on the move page (what to do, notes, a tick to give 7
  days' access); "Give 7 more days" and "End access now". Staff (support or super admin) see the
  queue on Admin → Agency moves, take a move, ask for more time, and "Open their back office",
  which acts as an admin of that agency with an orange banner on every page and "Leave". A
  support session only reaches the move steps (an allowlist of pages and actions: move, Bring
  your data, contact and listing imports, team invites, setup); everything else, including go
  live, billing, ads, newsletters, texts and contact exports, answers 403. The move page lists
  what the team did, from the audit log ("Soldly support (Jade) brought your data in"), and the
  principal is emailed the list when access ends or runs out (checked hourly). The price is
  the setting `moves.assisted_price_cents` (0 now) and is recorded on each request; charging it
  is added when HQ sets one.

**Rules (all of 34.2 to 34.5):** nothing reaches the portals or anyone's inbox until the principal
presses "Go live". Every import can be undone for 7 days. Imported history never sends anything.
Support access is opt-in, time-limited, can't take the principal's decisions, and is fully
audited.

**Tests:** each format recognised (CSV, Excel, ZIP, REAXML, vCard); columns mapped from synonyms,
learned templates and Claude (column names only); cleaning and merging; preview counts and
samples; one-press import in the background, re-run without duplicates, undo of everything;
unsafe ZIPs and oversized files refused; open-home and enquiry history silent and
on timelines, call list and briefs; the sign-up step connecting a CRM and starting the import, the
trial date on the move and billing pages, HQ extension and reminders with move progress; support access granted, bannered, limited (blocked actions refused), shown to the
agency, ended by the principal and by expiry.

**Build order:** 34.2, 34.3, 34.4, 34.5, one branch and PR each.
