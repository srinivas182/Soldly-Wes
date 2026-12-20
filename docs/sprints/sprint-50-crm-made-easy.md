# Sprint 50: The CRM made easy (owner approved 20 Dec 2026)

**Goal.** Take Soldly's built-in CRM from "does a lot" (about 6.5/10 for ease) to effortless (9+/10): one place for
every new lead, a clean full-width board for sellers and buyers, a side panel instead of a long page, the next step
suggested for you, quick add and voice anywhere, phone-first use, saved views, and Ask Soldly able to make prospects
and move cards by text or voice. Approved by Srini on 20 Dec 2026: all eight redesign items plus the two quick fixes.

## Where we are (20 Dec 2026)

| Lead | Today | Gap |
|---|---|---|
| Buyer enquiry on a listing (agency or agent site) | Contact, scored Buyer leads row, Inbox conversation with reply clock, email, CRM sync | Buyers have a table only; no board |
| Appraisal request on the agency site | Prospect in New lead, routed to an agent | none |
| Appraisal booked online | Prospect in Appraisal booked, appraisal in the calendar | none |
| **Appraisal request on an agent's own site** | Inbox message and contact only | **No prospect: the agent adds it by hand** |
| General message from either site | Inbox message and contact | One click from the conversation to a prospect is missing |

Leads live in five places (Pipeline, Buyer leads, Contacts, Inbox, Who to call). The board hides columns past the
fifth with no hint, cards carry six lines and a dropdown, and opening a prospect leaves the board for a long form.

**Ask Soldly today (back office).** Answers questions about the screen, runs searches ("buyers who came to 12 Wren
St"), writes the morning brief, drafts replies, follow-ups and offer summaries. On a prospect's page, "Notes after a
call" turns typed or spoken notes into a note, tasks, a stage and a next step that the agent ticks to save. It cannot
make a prospect from a contact, or move a card, from a chat message. Voice uses Amazon Transcribe (Sydney), which is
off unless its keys are set (`TRANSCRIBE_DRIVER=aws`).

## Market check

| Product | What it does well | Where it falls short |
|---|---|---|
| Mantis | Simple private-seller dashboard and enquiries | No agency pipeline, no buyer board, no assistant that acts |
| Rex | Appraisals Pipeline as a board by stage or close date, commission forecast per stage, leads processed from the inbox, strong mobile app | Pipeline is for appraisals only; buyers stay in lists; many screens to learn |
| MRI Vault (VaultRE) | Pipeline board by temperature (cold, warm, hot) or timeline; tile opens details with the last five notes | Pipeline details are added to a property record by hand; no single new-leads queue |
| Reapit Sales (AgentBox) | Lead scoring, visual pipeline, automated follow-ups, mobile app | Pipeline and leads are separate modules; set-up heavy |
| realestate.com.au / Domain (agent tools) | Lead alerts and enquiry inboxes | No pipeline; leads must be copied into a CRM |

Soldly's additions that fix those gaps: every lead (buyer and seller) in one queue with a reply countdown; a buyer
board that moves itself from real events (inspection, offer, contract); a side panel so the board never disappears;
next steps suggested from the stage; quick add by voice; and an assistant that makes prospects and moves cards, always
after a confirm card.

## Sub-sprints

Each is one branch and one PR, green in CI and merged before the next. Every change keeps existing behaviour, has
tests, is WCAG 2.2 AA (every drag has a keyboard and button equivalent), and is listed on the website (Sprint 36.2).

### 50.1 Quick fixes (before the Wes walkthrough)
- **Full-width board.** The board uses the whole content width (no 1,200px cap). When columns run past the edge, an
  edge shadow and a round "More columns" arrow appear on that side; pressing it scrolls one column. Arrow keys scroll
  when the board has focus. Every open stage is on the board; Settled and Lost stay under "Show closed prospects".
- **Agent-site appraisal request becomes a prospect.** "Request an appraisal" on an agent's own site creates a
  pipeline prospect for that agent in New lead (the same `SellerLeads` path as the agency site), keeps the Inbox
  conversation and email, and starts the reply clock.
- **Make a prospect from a conversation or contact.** "Make a seller prospect" on an Inbox conversation and a contact,
  prefilled from the message, so no lead needs retyping.

### 50.2 A cleaner board
- Compact cards: name, address, value, agent initials, and a next-step chip ("Call · Mon") that turns red when
  overdue. No dropdown on the card.
- Move by dragging, or with the card's "Move" button (menu of stages) for keyboard and screen-reader users.
- Each column has "+ Add" for a one-line prospect in that stage. Column headers show count and total value.
- Lost asks for a reason in a small dialog; Settled is in the Move menu (settled prospects stay under "Show closed prospects").

### 50.3 Side panel instead of a long page
- Clicking a card opens a panel over the board (URL `?deal=<id>` so it can be shared and Back closes it).
- Top: name, stage, value, next step, one-tap Call, SMS, Email, Book appraisal, Create proposal.
- One timeline: enquiry, calls, emails, SMS, appraisal, proposal, authority, notes and stage changes, newest first.
- Details are edited in place; the full page remains for printing and deep work.

### 50.4 New leads: one queue for every lead
- First item in the agent's and agency's menu. Every new buyer enquiry, seller prospect and website message, newest
  first, with a reply countdown (from the routing rules) and source.
- One-tap Call, SMS, Email, Book, "Make a prospect", "Add to a listing's buyers", and "Not a lead" (spam or done).
- Contacting someone stops the clock and clears the item; unanswered items go to the next agent as routing says.
- Principals see the whole agency, filter by agent, and see each agent's average reply time.

### 50.5 Buyer board
- Buyer stages on each buyer lead: New, Contacted, Inspected, Offer made, Bought, Lost.
- Moves itself from events: a reply moves New to Contacted; inspection check-in to Inspected; an offer to Offer made;
  an accepted offer or exchanged contract to Bought. Agents can move cards too.
- Same board, cards and side panel as sellers; filter by listing. The list view stays.

### 50.6 The next step, done for you
- Each stage has a default next step with a due date (New lead: call within the reply window; Appraisal booked:
  prepare comparable sales the day before; Appraised: send the proposal within 2 days; Proposal sent: follow up in
  3 days; Authority signed: book photos; Listed: weekly vendor report).
- After any action the panel offers the next step to accept, change or skip. Agencies can edit the defaults.
- Overdue next steps appear in Who to call and on the card in red. Rule-based (no AI needed); AI wording optional.

### 50.7 Quick add anywhere, including voice
- A "+" in the top bar on every back-office page: one line (name, phone, address) and buyer or seller; duplicates are
  matched to existing contacts before saving.
- Voice: hold to speak ("Met Kim and Lee at 12 Wren Street, want to sell in March, call back Friday"); Soldly makes
  the prospect, a note and a task, shown on a confirm card before saving.
- Voice uses Amazon Transcribe in Sydney when its keys are set; otherwise the browser's own dictation is offered with
  a plain note on where the audio goes (owner decision below).

### 50.8 Built for phones
- Board as one column per screen with stage tabs; swipe a card left or right to change stage (with undo).
- Tap to call or SMS; after a call, a one-tap outcome sheet (Spoke, No answer, Left message, Booked appraisal) logs
  it and sets the next step.
- Side panel opens full screen; quick add sits at the bottom within thumb reach.

### 50.9 Saved views
- Built in: My hot sellers, Overdue, This week's appraisals, New this week, Proposals waiting.
- Save any filter set as a view, for yourself or (principals) for the whole agency; views show as tabs above the board.

### 50.10 Ask Soldly acts on the CRM, by text or voice
- Understands requests like "make Alex Buyer a seller prospect for 12 Smith Street", "move Kim and Lee to appraised",
  "mark Daniel Ross lost, went with another agent", "add a task to call Sophie on Friday", "who's overdue today?".
- Always shows a confirm card (what will change, with a link) before saving; nothing changes without a press.
- Role-scoped: agents act on their own prospects, principals on the agency's; assistants can add notes and tasks only.
- Every action is audit-logged as "via Ask Soldly" and appears on the timeline. Voice input as in 50.7.
- Same actions in the mobile app's assistant.

### 50.11 Website, guide and demo
- Feature catalogue lines for each item (home, /features, /agencies, /agents).
- End-to-end guide: Journey 7 shows New leads and the side panel; a new short journey for the buyer board and Ask
  Soldly actions. Demo data includes buyers at every buyer stage and saved views.

## Owner decision needed (50.7 and 50.10)

Voice transcription: (a) Amazon Transcribe in Sydney (Australian residency, needs AWS keys on the server), or
(b) the browser's own dictation (free, no set-up, but the audio is handled by the browser maker, often overseas).
Recommendation: (a) as the default, with (b) offered only if the agency switches it on.
Update 20 Dec 2026: the owner chose OpenAI first, then Amazon Transcribe (see 50.12).

## Done means
Every item above built, tested and verified in code and in the browser; CI green and merged per sub-sprint; website
and guide updated; Parul's tracker extended with the new tests.

## Status (20 Dec 2026)

All eleven sub-sprints built, tested and verified in the browser on the demo data (PRs #308 to #313 and the
ones after them, each green in CI before merging).

**Voice decision.** Built with option (a), the recommendation: speaking uses Amazon Transcribe in Sydney through
the existing copilot transcription, and the mic appears only where `TRANSCRIBE_DRIVER=aws` is set. Typing a few
words works everywhere, including the demo. Browser dictation (b) was not built; it can be added as an agency
switch if the owner wants it.

**Notes from building it.**
- The Quick add window is placed on the page body: the top bar's blur effect would otherwise clip a full-screen
  window to the bar (found in the browser check).
- Menus: agents get New leads as a 17th item and agencies a 19th; the menu-size test says so.
- Next steps already moved with the stage since Sprint 25.1; 50.6 made them the agency's own and added timing.

## 50.12 Voice: OpenAI first, Amazon Transcribe as the fallback (owner decision, 20 Dec 2026)

Srini chose OpenAI as the default speech-to-text, with Amazon Transcribe (Sydney) behind it.

**Market check.** Mantis has no voice entry. Rex and MRI Vault offer dictation only through the phone's keyboard.
Reapit's apps use the device's dictation. None turn a spoken sentence into a CRM change; Soldly does (50.7, 50.10).

**Why OpenAI first.** `gpt-4o-mini-transcribe` costs about 0.3 US cents a minute (Amazon about 0.6-1 cent), answers in
about a second (no storage bucket, no job to wait for) and is more accurate with names and street addresses. The
trade-off: OpenAI processes transcription in the US or EU, not Australia (its Australian endpoint stores only), so
this is a documented exception to Australian residency for short voice clips, approved by the owner. Audio is sent
once, not stored by Soldly, and OpenAI does not train on API data.

**What changes.**
- New `OpenAiTranscribe` driver: sends the clip to `/v1/audio/transcriptions` (model `gpt-4o-mini-transcribe`,
  English, a real-estate prompt for names, streets and suburbs); the text is kept for 10 minutes in the cache, then
  read once and removed.
- New fallback chain: `TRANSCRIBE_DRIVER=auto` (the new default) tries OpenAI, then Amazon Transcribe if OpenAI is
  not set up or refuses the clip. `openai`, `aws` and `none` still pick one.
- Voice that is ready at once is checked straight away instead of after 5 seconds.
- Settings: `OPENAI_API_KEY` (server .env only), optional `OPENAI_BASE_URL` (for example an EU or AU project
  endpoint) and `TRANSCRIBE_OPENAI_MODEL`.
- The mic shows wherever either service is set up.

## 50.13 The privacy policy says where AI and voice run (20-21 Dec 2026)

Asked by Srini after 50.12. The privacy policy still said "The AI runs on Amazon Bedrock in Australia", which stopped
being true when the owner chose the Claude API directly (13 Dec 2026), and voice now goes to OpenAI first.

- `WhereProcessed` works out, from the services actually set up (Admin › Integrations and the server settings),
  which AI and voice providers are used and where they run. The privacy policy and the collection notice show it, so
  they stay true if the provider changes (APP 1.4(g) and APP 8: the countries overseas recipients are likely to be in).
- Privacy policy: AI and voice providers named with where they run; "stored in Australia" kept for databases, files
  and backups; overseas providers' likely country; no training on personal information; the date updated.
- Wording that was no longer true changed: "Your data stays in Australia" now reads "Your data is stored in
  Australia"; voice and translation copy no longer says the work is done in Australia.
- The legal pages still show the draft notice until a lawyer reviews them (`SOLDLY_LEGAL_REVIEWED`).
