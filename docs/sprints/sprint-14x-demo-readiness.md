# Sprint 14.6 and 14.7: demo readiness

Status: **complete.** Approved by the owner on 10 December 2026 ("add all above 8 items, and complete it"); built in PRs #95 and #96.

Before Soldly goes on a test URL for prospects, the platform needs to show well, be safe to click,
and be easy to find your way around. This covers the eight items agreed on 10 December 2026.

## What the requirement needs

1. Realistic demo data for every role, covering Sprints 1 to 14, with photos and dates set relative
   to today so "My day" is always full.
2. One-click demo sign-in for seller, buyer, agent and agency principal, a banner saying it's a
   demo, and a nightly reset.
3. Safe demo mode: no email, text, WhatsApp, portal send, CRM sync, calendar write or payment
   reaches a real person or service. A "Messages sent" page shows what would have gone out.
4. AI working in the demo. Real Claude on Amazon Bedrock in Sydney when keys are set; otherwise
   sample answers written from the demo data and labelled as samples.
5. A short guided tour for each role that can be skipped and replayed.
6. Search from anywhere (a search box and Ctrl+K or ⌘K).
7. A notification bell with in-app notifications and unread counts.
8. A tidy-up pass over every main page with demo data loaded, including phone layout, with
   screenshots sent to the owner.

Also needed but not in the list:

- Demo mode must never be switched on in production by accident: it refuses to start when
  `APP_ENV=production` unless `SOLDLY_DEMO_ALLOWED_IN_PRODUCTION=true`, and the reset command
  refuses to run outside demo mode.
- Search engines must not index the demo site (`noindex` header and robots.txt).
- Deployment notes for the DigitalOcean test server.

## What the market leaders do and where they fall short

| Item | Mantis | Rex, VaultRE, AgentBox | Buymyplace, realestate.com.au, Domain | Where they fall short |
| --- | --- | --- | --- | --- |
| Demo | Sales demo booked with a person; no self-serve sandbox | Demo calls; sandbox accounts for paying integrators | Public sites only | A prospect can't try the product alone, as each role, safely |
| Safe sends | Not applicable | Sandboxes still send real email if set up wrongly | Not applicable | No view of what a buyer or vendor would actually receive |
| AI in a demo | Not offered | Rex and VaultRE show AI features in recorded demos | Not applicable | Can't be tried hands-on |
| Guided tour | Help centre articles | Help centres and videos; little in-product guidance | Short onboarding prompts for buyers | New users learn from long help articles |
| Global search | Search within listings and contacts | Rex and VaultRE have a global search bar | Property search only | Usually exact text only; no phone search with or without spaces |
| Notifications | Emails | In-app notifications in Rex and VaultRE; many emails | App push notifications | Everything arrives as email; hard to see what's new at a glance |

## What Soldly builds: parity plus additions

- **Demo data:** one demo agency (Northbank Property) with a principal, three agents and an
  assistant; about 12 listings at every stage, each with photos; buyers; inspections with
  attendees, interest and feedback; competing offers with a best-and-final round; a sale moving
  through its steps; prospects across the pipeline; tasks; inbox conversations by email, SMS and
  WhatsApp; a connected sandbox CRM with a sync log and a conflict; past copilot use; and private
  sellers. Dates move with today. The seed is idempotent: running it twice doesn't duplicate.
- **Demo sign-in:** buttons on the sign-in page for each role. A banner on every page says it's a
  demo, links to "Messages sent", and says when the data next resets. `soldly:demo:reset` runs at
  3am Sydney and rebuilds the demo data from scratch.
- **Safe mode (addition):**
  - outgoing email is captured, not sent;
  - every outgoing web request is checked against a short allow list (Bedrock in Sydney, and
    Stripe only with test keys). Everything else, including Twilio, WhatsApp, the portals, CRMs,
    calendars and SES, is recorded and answered with a harmless success;
  - FTP and SFTP feed uploads are recorded, not sent.

  "Messages sent" shows each captured email, text and WhatsApp as the person would see it, and
  each portal, CRM or payment call in plain words.
- **AI:** a demo AI that writes answers from the facts in each request, for every AI feature: the
  listing writer, photo features and coaching, the buyer assistant, search from words, finance
  letters, document dates, vendor notes, social posts, translation and the copilot. The demo banner
  on every page says AI answers are samples, and they are recorded with the model name
  `demo-sample`. Labelling each answer inline was rejected because it would end up in the drafts
  agents copy. With Bedrock keys set, the real AI is used instead and the banner says nothing about samples.
- **Guided tours:** four or five steps per role, pointing at real elements on the page. They start
  once on first visit, can be skipped, and can be replayed from the user menu. They are keyboard
  accessible: focus moves into each step and Escape closes it.
- **Search (addition: phone and address forgiving):** one box in the back office and Ctrl+K or ⌘K.
  It finds listings by address, contacts by name, email or phone (with or without spaces),
  prospects, conversations and offers, within what the person's role may see. Results are grouped,
  can be picked with the arrow keys, and searches are logged without the search text.
- **Notifications (addition: one place for everything):** the existing email notifications also
  write to the in-app list (Laravel's database channel). A bell shows the unread count and the
  latest items, and there's a full page with "mark all as read". Each notification links to the
  thing it's about. People choose in settings which ones also come by email; this sprint keeps the
  current emails as they are.
- **Polish:** each main page checked with demo data at desktop and phone widths. Fixes cover long
  text wrapping, empty states, missing labels and contrast. Screenshots go to the owner.

## Data and design

- `demo_messages`: kind (email, sms, whatsapp, portal, crm, payment, calendar, feed, other), to,
  subject, body, host, path, payload (JSON, secrets removed), created_at.
- `notifications` (Laravel standard table).
- `users.tour_seen` (JSON of the tours finished).
- Config `soldly.demo.enabled` (`SOLDLY_DEMO=true`), `soldly.demo.allow_hosts`.
- Search uses PostgreSQL `ILIKE` with a normalised phone column, capped at 8 results per group.
  Meilisearch stays for public property search.

## Sub-sprints and branches

| Sub-sprint | Branch | Scope |
| --- | --- | --- |
| 14.6 | `sprint-14.6-demo-mode` | Items 1 to 4: demo mode and guard, safe sends and "Messages sent", demo sign-in and banner, demo AI, full demo data and nightly reset, noindex |
| 14.7 | `sprint-14.7-tours-search-notifications` | Items 5 to 8: guided tours, search, notification bell and page, polish pass, screenshots, demo script and deployment notes |

## Acceptance checklist

- [x] Every role signs in with one click and lands on a full, realistic home page
- [x] No message or call leaves the demo except to the allowed hosts; everything else appears in
      "Messages sent"
- [x] Every AI feature works in the demo, and the banner says the answers are samples
- [x] Demo data resets nightly and on demand, and the reset refuses to run outside demo mode
- [x] Each role has a skippable, replayable, keyboard-accessible tour
- [x] Search finds listings, contacts (including by phone), prospects, conversations and offers
      within the person's permissions
- [x] The bell shows unread notifications; the notifications page marks them read
- [x] Main pages checked at desktop and phone widths; screenshots sent
- [x] Tests for every item; CI green; each sub-sprint merged before the next starts

## Completion record

| Item | Where | Tests |
| --- | --- | --- |
| 1. Demo data | `DemoWorldSeeder`: 11 listings with photos, inspections and feedback, competing offers and a best-and-final round, sales open, unconditional and settled, pipeline, tasks, inbox, sandbox CRM, copilot use, saved homes, portals live, views, a fully set-up agency with seller packages | `Demo/DemoModeTest` |
| 2. Demo sign-in, banner, reset | `DemoController`, `demo-banner.tsx`, `soldly:demo:reset` (3am Sydney) | `DemoModeTest`, `DemoDisabledTest`, `demo-banner.test.tsx` |
| 3. Safe mode | `DemoServiceProvider`, `DemoHttpGuard`, `DemoMailTransport`, `DemoFeedTransport`, `DemoCrmConnector`, Messages sent, demo payment page | `DemoModeTest` |
| 4. AI | `DemoAiClient` for all 12 AI call sites | `DemoModeTest` |
| 5. Tours | `guided-tour.tsx`, `ToursController`, `users.tours_seen` | `SearchNotificationsToursTest`, `search-bell-tour.test.tsx` |
| 6. Search | `GlobalSearch`, `SearchController`, `global-search.tsx` | same |
| 7. Notifications | `InAppNotifications` (every email to a user is also kept in the bell, apart from sign-in emails), `NotificationsController`, `notification-bell.tsx`, `notifications.tsx` | same |
| 8. Polish | Checked 23 pages at 1366px and 390px with demo data: no errors and no sideways scrolling | Screenshots sent to the owner |

Polish fixes from the screenshot pass:

- The inbox and Listing Studio no longer scroll sideways on phones.
- Search and the bell sit in the phone header, and the demo banner is one line on phones.
- The sign-in pages show Soldly's mark instead of the starter kit's logo.
- The offers room says "The vendor would receive about…" to agents. The Victorian rule is described as Victorian only.
- There is space between the leads card and "Next up" on My day.
- Links that agents can't open (contacts and listing edit pages) are no longer shown to them in the copilot and search.
- `Sales::open` returns the sale with its defaults. A settled offer never opens a second sale.

Deployment and demo: `docs/demo/deploy-digitalocean.md` and `docs/demo/demo-script.md`.

## Out of scope

- Push notifications to phones (Sprint 15 apps).
- Per-notification email preferences beyond the current emails (later).
