# Sprint 53: sign-up and back office, from the owner's fresh test (22 Dec 2026)

Owner's test observations 1a–1g, 22 Dec 2026, after the agencies-only fresh start (Sprint 52). Status: **approved
22 Dec 2026** (the owner's own list; built as asked).

## Market check

General practice from the vendors' public sites, not verified against each current release:

- **Sign-up.** Mantis, Rex and VaultRE start with "book a demo" and a sales call; there is no self sign-up to compare.
  The SaaS leaders agencies also use (HubSpot, Xero, Canva) mark required fields with an asterisk, show an error only
  after a field is left or the form is sent, and confirm the email with a 6-digit code before the account exists.
  Xero and HubSpot show the price per seat and the total before the card step.
- **Back-office menu.** Rex and VaultRE group the menu (Listings, Contacts, Marketing, Reports, Settings); long flat
  menus that scroll are the common complaint in reviews of older CRMs.
- **Lead alerts.** Rex and AgentBox put a count on the menu item that holds new leads and enquiries; most website
  chat tools notify by email only.

Where Soldly goes further: the price breakdown stays beside every step of the sign-up; the email code works without
leaving the page; counts sit on the exact menu item that opens the lead, booking or call.

## 53.1 Real emails while testing (1g)

Brevo was connected, but demo mode (`SOLDLY_DEMO=true`) captures every email for "Messages sent" (`/demo/messages`),
so nothing reached Brevo. New setting `SOLDLY_DEMO_REAL_EMAIL=true`: emails go out through the site's mailer (Brevo)
while demo mode keeps capturing texts, calls, payments and portals. Emails to made-up `.test` and `.example` addresses
are still only captured. Every email is still listed in "Messages sent", marked "Sent for real" when it went out.

## 53.2 Sign-up (1a–1d)

- **1a** Required fields carry a `*` (with "required" for screen readers) and a line "Fields marked * are required".
  An error shows only after the form is sent or the field is left, and clears as soon as the field is changed. The
  "Start free trial" button checks every required field first and opens the first one that's missing, so the server
  is not asked with empty fields. (The red "required" lines on filled fields in the test were left from an earlier
  send and never cleared.)
- **1b** The summary beside every step shows the price in full: the agency fee, the price per agent × the number of
  agents with the subtotal, GST, and the total, per month or year, with the trial end date.
- **1c** Before the account is created, a 6-digit code is emailed to the work email and must be entered on the same
  page ("Resend code", "Change email"). Codes last 15 minutes, five tries, hashed, rate limited. In test mode (demo
  mode) `123456` is also accepted. The account starts with the email confirmed, so there is no second "confirm your
  email" step.
- **1d** After sign-up, a full-page thank-you: "Welcome to Soldly, {agency}", the website address with a link, the
  trial end date, what happens next, and "Go to my dashboard" (they are already signed in, so the button opens the
  dashboard directly).
- **1g (follow-up)** Existing accounts that still need to confirm their email can do it with a code on the "Confirm
  your email" page (and `123456` on the test site), not only by the link.
- **Email settings (owner, 22 Dec 2026)** On the test site, Admin → Integrations → Email showed the capture mailer, so
  choosing Brevo failed with "The selected mailer is invalid" and the API key box stayed hidden. The page now shows and
  saves the real choice (Brevo, SMTP, off) while the test site keeps capturing. A new setting there, "On the test
  site", turns real emails on without touching the server (replaces `SOLDLY_DEMO_REAL_EMAIL`, which still works as the
  default). The note under each field says plainly that a value saved on the page takes over from the server.

### Built (53.2)

- `app/Domain/Identity/EmailCodes/EmailCode.php` (codes: 6 digits, hashed, 15 minutes, 5 tries, used once; `123456`
  on the test site or with `SOLDLY_TEST_EMAIL_CODE`), `EmailCodeNotification`.
- `JoinController`: `sendCode` (POST `/agencies/join/email-code`, unique email, throttled), `store` checks the code
  and creates the user confirmed, `thanks` (GET `/agencies/join/thank-you`).
- `EmailCodeVerificationController` (POST `/verify-email/code/send`, `/verify-email/code`); `verify-email.tsx`.
- `join.tsx` (required marks, client check, code panel, full price breakdown, keyed step buttons), `join-thanks.tsx`.
- `IntegrationSettings` / `IntegrationCatalog` / `DemoServiceProvider`: real mailer kept in `soldly.demo.mailer`
  while the test site captures; `demo_real_email` field (yes/no cast).
- Tests: `SignUpEmailCodeTest` (5), `IntegrationsTest::test_on_the_test_site_brevo_and_real_emails_are_set_on_the_page`,
  sign-up tests updated for the code and the thank-you page, `join.test.tsx` (required fields, breakdown, code flow).

## 53.3 Back-office menu, grouped (1e)

The agency menu is grouped under clear headings that open and close (Work, Listings and buyers, Marketing, Website,
Team and reports, Help and learning, Settings), the group holding the current page opens by itself, and the choice is
remembered. Academy, Refer and earn, Share an idea and What's new move into "Help and learning" instead of a separate
list under the menu. Nothing is removed and every link keeps its address.

### Built (53.3)

- `resources/js/lib/navigation.ts`: agency menu in Work, Listings and buyers, Marketing, Website, Team and reports,
  Help and learning, Settings; the agent menu the same way (Work, Listings and buyers, Marketing, Me, Help and
  learning). Items carry a `count` key for 53.4. `collapsibleAreas` = agency, agent; head office keeps its headings.
- `back-office-shell.tsx`: group headings are buttons (`aria-expanded`, `aria-controls`); the group with the current
  page is always open; Work opens the first time; choices kept per area in the browser (`soldly:menu:{area}`,
  ignored when storage is off). Closed groups show the sum waiting. Sellers keep their links under the menu.
- Tests: `back-office-shell.test.tsx` (grouping, remembered choice, Help and learning links, counts on items and
  closed groups), `navigation.test.ts` limits.

## 53.4 Counts on the menu (1f)

New things that need someone show as a number on the menu item that opens them: new leads (website bot, enquiries,
forms), appraisal requests and bookings, calls and voicemails waiting, and the inbox. The group heading shows the sum
while it is closed. Counts are for the agency (or the agent's own, for agents), refresh with each page and every
minute, and clear when the item is opened or handled.

### Built (53.4)

- `app/Domain/Dashboard/MenuCounts.php`, shared as `menuCounts` for the agency and agent areas:
  - **New leads**: the same queue as the New leads page (seller prospects not yet contacted, messages waiting for a
    reply, including website bot hand-overs and the enquiry each booking makes). Clears when handled.
  - **Inbox**: conversations waiting for a reply. Clears on reply or "not a lead".
  - **Listings and pipeline / My pipeline**: appraisals booked (website bot or booking page) since the pipeline was
    last opened. Clears when it is opened.
  - **Bookings** (agents): new calls, video calls and appraisals booked, still to come, since Bookings was last opened.
  - **Appraisal requests** (agents): open requests to accept or decline. **Offers**: offers waiting for the seller's
    side. **Approvals** (principals and admins): listings waiting for review.
  - Principals and admins see the agency's; agents and assistants their own.
- `menu_seen` table (when each person last opened Bookings or the Pipeline, per agency). Someone who has never
  opened the page sees the last 7 days.
- The menu refreshes the counts every minute while the page is on screen (a partial reload of `menuCounts` only,
  which does not count as opening a page). Closed groups show the sum (53.3).
- Tests: `tests/Feature/Dashboard/MenuCountsTest.php` (agency, agent, clearing on open, only in the back office).

## Out of scope

SMS codes at sign-up; changing who receives notifications.

## 53.5 The live site keeps the deployed version; agency fee $100 (owner, 22 Dec 2026)

Found while testing: after the fresh start, the live site showed the old sign-up page and flat prices.

- **Cause.** `demo-fresh-start.sh` restarted the containers without a version, so Docker Compose used the
  server's old `latest` image (pulled long ago). That old image also rebuilt the database, and its plans came
  back flat ($149 / $229 / $399 for the agency, nothing per agent).
- **Fix, no manual steps.** `deploy.sh` now writes `IMAGE_TAG=<version>` into `.env` (Compose reads it) and tags
  the new image as `latest`; a rollback writes the previous version. `demo-fresh-start.sh`, `restore.sh`,
  `backup.sh`, `go-live-reset.sh` and `create-app-db-user.sh` restart on the version in `.deployed`. The next
  deploy switches the live site to the new version and runs the waiting migrations by itself.
- **Pricing.** Agency fee $100 a month (AUD, before GST) plus Starter $99, Pro $149, Network $249 per agent; the
  agency chooses per agent whether the agency or the agent pays (Sprint 51.5). A fresh install or fresh start
  applies this after the plans are seeded. Migration `2027_06_01_000100` moves plans still on flat prices to
  it and raises an agency fee still at the old $50 default to $100; HQ's own prices are kept.
- **Uptime check.** Checks the home and sign-up pages; homes.soldsolo.com.au may redirect to /sell (52.1).
- **Thank-you page.** Card text wraps between words ("needed" no longer splits).
- Tests: `AgentPricingTest` (flat plans move over, HQ prices kept, fresh install), `AgentPlansWhoPaysTest` ($100).

## 53.6 Who pays for the agents, chosen at sign-up (owner, 22 Dec 2026)

**Market check.** Rex, VaultRE and AgentBox bill the office per user; agencies whose agents pay their own desk or
tech fees settle it outside the CRM. HubSpot and Xero let a business add seats but never bill a seat to the person
using it. Soldly lets the agency decide, up front and per agent.

- **Sign-up, step 1.** "Who pays for your agents?": *Our agency pays* (default: plan, number of agents, the full
  breakdown) or *Each agent pays their own* (no agent count; the total is the agency fee alone; a note says each
  agent pays the plan's per-agent price with their own card, after the same free trial). The summary shows the
  same. Stored as `agencies.agents_pay`.
- **Joining.** An agent who accepts an invitation to an agency where agents pay is set to pay their own plan
  (Sprint 51.5 seat: free during the agency's trial, then their My plan page asks for a card; tools pause if
  unpaid). Assistants and admins stay free. The principal can switch any agent on the Team page.
- **Invite email.** Tells an agent what they get, and either that the agency pays or their plan, the free-until date
  and the monthly price they pay with their own card. "as an agent" instead of "as Agent".
- **Team page.** "Agents who join from now on": Our agency pays / Each agent pays their own. Agents already on
  the team keep their setting.
- Tests: `AgentPlansWhoPaysTest` (joining sets the agent to pay, assistants free, trial free, the switch, access),
  `AgencySignUpStepsTest` (choice saved, bad value refused), `join.test.tsx` (count hidden, fee-only total).

## 53.7 Every email professional, modern and personal; agency emails in the agency's name (owner, 22 Dec 2026)

**Market check.** HubSpot, Xero and Canva send short branded emails with the person's first name, one clear
button and a quiet footer. Rex and VaultRE send buyer and vendor emails with the agency's logo and colours, but
their own system emails are plain. Soldly does both from one design.

- **One design for every email** (Laravel mail theme `soldly`, `resources/views/vendor/mail`): logo and name at the
  top, cream background, white card with an accent line, rounded brand-colour button, "The … team" sign-off and a
  footer with who sent it and where to get help. Works on phones (full-width button).
- **Personal.** `PersonalMailChannel` greets people by first name ("Hi Sam,") whenever the email has no greeting of
  its own or only "Hello", including addresses sent with a name. The sign-up code email uses the name typed on the
  form and shows the code large in its own box. Lead alerts say "in your territory".
- **In the agency's name.** Emails about an agency's records (a listing, booking, enquiry, offer and so on) to
  people outside the agency (buyers, owners, visitors) carry the agency's name, logo and website colour, "The
  Harbour & Co Realty team", the licence number and "Sent with Soldly", come from "Harbour & Co Realty via Soldly"
  and replies go to the agency's email. The agency's own team and head office get the platform look. Head office's
  own storefront keeps the platform look; a missing logo falls back to the agency's initial.
- **Invite email.** "your personal AI assistant" instead of "app" (owner).
- Tests: `tests/Feature/Mail/EmailLookTest.php` (greeting by name, code box, agency look, from and reply-to, team
  gets the platform look).
