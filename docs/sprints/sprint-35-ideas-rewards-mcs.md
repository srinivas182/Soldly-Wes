# Sprint 35: ideas, rewards, the MCS partner card, and the vision gaps

Status: approved by the owner on 14 December 2026, with the additions marked "(added)". Build in order. Owner direction (14 December 2026):
no upsell layer: every agency and agent gets the website, CRM, marketing suite and workflows,
and what anyone needs is built once and shipped to everyone. Agencies and agents share ideas
and report problems; HQ rewards the ones that ship (AI credits and, with consent, a social media
shout-out). Every back office carries a tailored, background-researched invitation to Mayura
Consultancy Services (MCS) for ideas and technology outside real estate, never anything that
competes with Soldly; HQ sees how each invitation performs. Wes has agreed to MCS promotion
inside Soldly, limited to help outside real estate (owner, 14 December 2026).

Source: "Soldly Vision" (Wes, 13 December 2026), sections 1 to 8.

## Market leaders

- **Rex:** feature requests on a separate UserVoice forum, where users vote and get their votes
  back when an idea ships. Separate site and login; no rewards; product updates are a public
  page, not told to the people who asked.
- **Canny, Upvoty (feedback tools):** voting boards, a public changelog, and an email to every
  voter when a request ships. Not built for a two-sided platform: no rewards, no credits, no
  link between an agency's ideas and its own account.
- **Appcues, Chameleon (in-app messaging):** slide-outs over blocking modals unless it's urgent,
  frequency caps, segment targeting, A/B testing. Generic: no AI research into each account,
  no guardrail against promoting a competitor to the platform itself.
- **Mantis, MRI, Agentbox:** no in-app ideas board we could find; requests go through support.

**Where they fall short:** ideas live outside the product, contributors aren't rewarded, the
loop back to the person who asked is optional, and in-app promotion is generic, not tailored.

## 35.1 Ideas and problems, and What's new

- **"Share an idea or report a problem"** in every back office (agency, agent, seller; pinned
  below the menu, since the agency and agent menus are full). Idea or problem; title, details,
  optional screenshot; problems record the page they came from.
- **Ideas board:** everyone in Soldly sees ideas (never who sent them unless they agree), votes
  once each, and follows. Similar ideas are suggested while typing, so people vote instead of
  duplicating.
- **HQ (Admin → Ideas):** one list with filters (new, most votes, problems), merge duplicates
  (votes and followers move across), and move each through New → Planned → Building → Shipped,
  or Declined with a reason everyone sees. Problems: Confirmed → Fixed, or Can't reproduce.
- **What's new:** HQ publishes release notes (title, what changed, who it's for, linked ideas).
  A "What's new" dot in the back office until read. Everyone who sent, voted for or followed a
  linked idea is told in-app and by email: "Something you asked for is live".
- **Security problems** are private to HQ from the start, never shown on the board, and thanked
  privately until fixed.
- (added) **"Report a problem" captures the page, browser and the last error** on the page
  automatically, never personal data.
- (added) **Similar ideas while typing,** and one-click merge suggestions for HQ.
- (added) **"What we're building":** Planned and Building ideas, in the back office.

## 35.2 Rewards: AI credits and shout-outs

- **AI-credit balance** for each person (agency staff, agents, sellers): a ledger (earned,
  given, spent, expired), shown on the ideas page. One credit pays for one AI use beyond the
  monthly allowance. **Built (35.2):** website-page AI (draft, rewrite, review) is the AI with a
  monthly allowance today, so credits pay for website AI beyond it; other AI features join as
  HQ gives them allowances.
- **Reward rules (Admin → Rewards):** HQ sets credits for an idea that ships (50 to start), a
  confirmed problem (10), a confirmed security problem (100), a monthly cap per person (300), how
  long credits last (12 months) and the founding badge date (31 December 2027). Paid once, only
  when the outcome happens, so it can't be gamed. **Referrals:** Soldly doesn't track one agency
  referring another yet, so HQ gives referral credits by hand ("Give credits", with a reason the
  person sees) until it does.
- **Shout-out:** when an idea ships, the contributor is asked "Can we thank you publicly?" with
  the exact post shown. Only with a yes does HQ get the ready-made post in Admin → Rewards, to
  copy to Soldly's social accounts and mark as posted.
- **Contributors wall:** top contributors this quarter (with consent), in What's new.
- (added) Credits expire 12 months after they are given; the history shows each one earned and
  spent.
- (added) **Founding contributor** badge for anyone whose idea ships or problem is confirmed
  before the founding date, shown with their credits.

## 35.3 The MCS partner card

- **HQ settings (Admin → MCS partner):** logo (light and dark), website, booking link (Calendly,
  GoHighLevel or any https link), headline promise, how often (default every 21 days, between
  14 and 60), quiet period after sign-up (default 7 days), pages it never shows on (go live,
  billing, checkout, imports in progress), on or off.
- **The card:** a slide-in (not a blocking pop-up), keyboard and screen-reader friendly, at most
  once per period per person, with "Book a free call", "Not now" (shows again next period) and
  "Don't show me MCS again" (never again, until they open the pinned link themselves).
- **The pinned menu link:** "Build your idea with MCS", always there, opening an MCS page in the
  back office: who MCS is, what it builds outside real estate, case studies HQ adds, and the
  booking button.
- **Booking:** opens the booking link with the person's name and email filled in only if they
  tick "Share my name and email with MCS"; otherwise blank. Calendly and GoHighLevel booking
  webhooks (optional) mark the card as booked.
- **Recommend MCS:** a personal referral link. A referred business that books is counted to the
  person who referred it; a signed MCS project earns the reward HQ sets.
- (added) **Idea check:** the person describes a business idea in a few lines; Claude writes a
  one-page snapshot (what it would take, stages, a time and cost range from rates HQ sets,
  marked as a guide), ending with "Book a free call with MCS". Real-estate technology is blocked
  here too.
- **Built (35.3):** Admin → MCS partner (settings, logos, cards, last 30 days' counts; changes by
  super admins). The card is a slide-in six seconds after the page settles, Esc is "Not now";
  never on the move, setup, billing or checkout pages, never for staff or during a support
  session, never in the quiet days, at most once per cadence, rotating to the card the person
  has seen least. Card wording, the promise and the about text are checked against the banned
  list (plus HQ's extra words) and refused if they offer what SoldSolo sells. Booking opens the
  link with utm tags, adding name and email only with the tick. Recommend MCS gives each person
  a link (/mcs/r/code); the booking webhook (a secret URL, for Calendly or GoHighLevel) marks
  bookings and credits the referrer. Idea check: Claude sizes the stages in weeks; the cost
  range comes from HQ's weekly rates, never from the AI; 5 checks a day per person.
- **Wording rules:** no "0% risk" or other claims MCS can't prove (consumer law). Default promise:
  "Free first call. Fixed quote before you commit. Pay only for stages you approve."

## 35.4 Tailored cards from background research

- **Monthly research, per agency and per agent** (a background job): Claude reads business facts
  Soldly already holds for the last week and month: suburbs and property types worked, listing
  and sales activity, growth (new agents, new offices), features used, ideas and problems they
  sent, and the agency's public website. It writes a short interest profile (for example
  "growing fast in two regions; asked twice about automating vendor reports").
- **Each card is written for that account** from an approved **angle** (for example apps and
  SaaS, AI and automation, a side business, a community or training platform), using the
  profile: "Growing across two regions? Many businesses your size automate their back office.
  MCS builds that for any industry."
- **Guardrails, checked automatically before any card is shown:**
  - Never real-estate technology: websites, CRMs, portals, listings, property data, property
    marketing or real-estate lead generation (a banned-topic list HQ can extend). A card that
    mentions one is blocked and logged.
  - Never personal details: no names of contacts or sellers, no figures that identify a deal.
  - Claude sees business facts only, never contacts' details.
- (added) **Timing from behaviour:** shown when the person is idle on their dashboard, never
  mid-task, never in their first minute, never at weekends (auctions and open homes).
- (added) **Milestone moments** choose the card: first sale through Soldly, 100th contact, a new
  office.
- **HQ approves the angles and the wording style;** each card is generated within them. HQ can
  read any card shown, pause an angle, and block a card; new angles start in "review every card"
  mode until HQ switches them to automatic.
- **Privacy:** the research uses only business information about the account and its public
  website; the privacy policy says so; "Don't show me MCS again" stops research for that person
  too. Nothing is shared with MCS unless the person ticks to share it or books. (A lawyer reviews
  the privacy-policy wording, as with Sprint 32.)

- **Built (35.4):** `McsResearch` (monthly on the 1st at 03:20, milestones weekly Monday 03:40 via
  `soldly:mcs:research`) sends Claude counts, places and features used only (no contacts, names or
  amounts) and stores one profile and card per person. Every card is checked: an approved theme,
  nothing SoldSolo sells, no amounts or 3+ digit numbers, length limits; failures are blocked and
  logged. Themes start in "HQ reviews every card"; HQ can switch a theme to automatic or pause it,
  add themes (checked against the banned list), and approve, edit or block each card. Tailored
  cards last 45 days, then the general rotating cards return. Cards show only on the agency and
  agent dashboards, never at weekends (Sydney time), never in the first minute of a visit, and only
  after 15 seconds idle. Events record the theme and tailored card for 35.5's results.

## 35.5 Results for HQ (Admin → MCS partner → Results)

- For each angle, card and kind of account (agency or agent, size, region): **shown, opened,
  clicked "Book", booked, "Not now", "Don't show again"**, and the rates of each; referrals
  sent and booked.
- **Reach over time:** share of all agencies and agents who have seen MCS at least once, and who
  have booked or referred, by month: the goal is that every account knows MCS within a year.
- (added) **Revenue per angle:** HQ records projects MCS wins (value, date) against the card or
  referral that led to them.
- (added) A weekly summary email to HQ, and CSV export.
- **A/B:** two versions of a card in the same angle split evenly; the better one wins after a
  minimum number shown.

- **Built (35.5):** Admin → MCS partner → Results (`McsResults`): shown, opened, clicked Book,
  booked, Not now and Don't show again with rates, plus referrals, grouped by theme, card, agency
  or agent, team size (1, 2–5, 6–20, 21+) or state, for any dates, with CSV export (formula-safe).
  Bookings are credited to the card clicked in the 30 days before. Reach by month for the last 12
  months: accounts, seen MCS, booked or recommended. Super admins record projects MCS won (value,
  date, from a card, a tailored card, a recommendation or other); revenue shows by theme. A/B: a new
  card can be tested against an existing one; each person always sees one version, split evenly;
  once every version is shown `ab_min_shown` times (HQ setting, default 200) the best Book rate
  stays on and the others turn off (daily, `soldly:mcs:results`). Monday 07:52 Sydney summary email
  to super admins.

## 35.6 to 35.8 The vision gaps

Shipped as three small sub-sprints: 35.6 the services page behind a verified mobile, 35.7 agent
plans and the savings calculator, 35.8 the partner revenue statement.

Market leaders on agent fees: realestate.com.au, Domain, Mantis, Rex, VaultRE and AgentBox agent
profiles never show fees, so sellers ring around. OpenAgent and Local Agent Finder collect a
verified mobile but pass the seller to several agents who pay per lead. SoldSolo: the seller picks
one agent, confirms their mobile, sees that agent's fees at once, and only that agent gets them.

- **The agent's services and pricing page behind a verified mobile** (vision §3): a seller gives
  name, email, mobile and suburb or postcode, confirms a code sent by text, then sees the agent's
  packages; the agent gets a verified seller lead in their CRM. (added) Falls back to a code by
  email while the Twilio Australian registration is pending.
- **Agent plans** Essentials ($275 a month), Growth ($495) and Bespoke (price on application) set
  up in Admin → Plans and pricing (settings, no code); Bespoke shows "Book a call", which uses the
  MCS booking link.
- **Savings calculator** on the main site for agents thinking of going independent: their costs
  today against Soldly's plans, labelled indicative, with the source of each figure. (added) A
  share link.
- **Partner revenue statement** (vision §5.4): a monthly HQ report from Stripe of subscription
  and service revenue, refunds and fees, and the 50/50 split, downloadable for both partners.
  (added) Emailed to both partners monthly and reconciled with Stripe payouts.
- **Built (35.6):** Agent → Services and fees: up to 6 services (name, price or fee, what's
  included) and a note. On the agent's main-site profile, sellers give name, email, mobile and
  suburb or postcode, tick consent (recorded), and confirm a 6-digit code (text, or email while
  Twilio is pending; 10 minutes, 5 tries); the services then show for 30 days in that browser. The
  agent gets a lead "Viewed your services and fees" marked as a verified mobile, routed to them; a
  repeat from the same mobile within 30 days updates the same lead. Codes sent are limited per
  visitor, and a code for one agent does not unlock another.
- **Built (35.7):** Plans can be marked "price on application" in Admin → Pricing: they show
  "Price on application" and "Book a call" (the MCS booking link, tagged), and can't be picked at
  sign-up, in Billing or in website plan sections, or sent as a priced offer to search engines.
  Essentials ($275), Growth ($495) and Bespoke (on application) are added switched off on the live
  platform for HQ to check and turn on; the existing Starter, Pro and Network plans are unchanged.
  `/go-independent`: an agent's figures (sales, average price, commission, their share, fees today,
  own costs) against a SoldSolo plan: commission, kept today, kept on their own, difference. It
  starts from an example the agent changes, says where each figure comes from, is labelled
  indicative and not financial advice, notes the licence needed, and has a "Copy a link" share
  address. Linked from Pricing.
- **Built (35.8):** Admin → Pricing → Partner revenue statement (super admins). For a month
  (Sydney time): SoldSolo's own revenue by kind (agency plans, private-seller packages, website
  work; agency storefront sales excluded), platform fees from agency sales and Stripe's fees (from
  Stripe), refunds, GST (less GST in refunds) and the amount to share, split by HQ's percentage
  (50/50 to start) between the two named partners. Checked against Stripe: charges in Stripe
  against orders in SoldSolo (a difference is flagged) and payouts that reached the bank. Kept per
  month, downloadable as CSV, and worked out and emailed (CSV attached) to both partners on the
  2nd at 06:37. If Stripe can't be reached, the statement says so rather than guessing.
- Hosting is already in Sydney (DigitalOcean SYD1); nothing to change.

## Rules this follows

- Consumer law: no claims that can't be proved; savings shown as indicative with sources.
- Privacy Act: research limited to business information; opt-out stops it; nothing passed to
  MCS without the person's tick or booking; privacy policy updated.
- Spam Act: emails about shipped ideas go only to people who sent, voted or followed; MCS is
  never emailed to anyone from Soldly.
- Accessibility (WCAG 2.2 AA): the card is non-blocking, reachable by keyboard, closes with Esc.
- The JV: MCS content never offers what Soldly sells.

## Order

35.1, 35.2, 35.3, 35.4, 35.5, 35.6: one branch and PR each.
