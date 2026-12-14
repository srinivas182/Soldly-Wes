# Sprint 39: Ask Soldly and AI credits

Owner request (14 Dec 2026): an AI bot on soldsolo.com.au that answers every question and books a
demo; on every agency and agent website a bot that books calls and connects people with the agent
or agency ("very crucial"). Default name **Ask Soldly**; tenants can rename it. Every agency and
agent package includes **Soldly AI credits**; the back office shows credits included, used and left,
with top-ups.

Owner decisions (14 Dec 2026, 23:37):

1. 1 credit = 1 bot conversation (one visitor's chat, however many messages).
2. Included credits a month: Starter 300, Pro 1,000, Network 3,000. HQ changes them in settings.
3. Top-up pack: 500 credits for $49 + GST. HQ changes it.
4. Demo bookings on soldsolo.com.au go into Soldly's own calendar. The MCS calendar stays only in
   the agency and agent back-office pop-up.

| Sub-sprint | Branch | What |
| --- | --- | --- |
| 39.1 | `sprint-39.1-ai-credits` | One AI credits balance per agency: plan credits, top-ups, usage page; the copilot moves onto it |
| 39.2 | `sprint-39.2-ask-soldly-main-site` | Ask Soldly on soldsolo.com.au: answers from the real feature list, prices and help; books a demo in Soldly's calendar; leads to HQ |
| 39.3 | `sprint-39.3-tenant-bot` | Ask Soldly on agency and agent sites: own name and greeting, answers from the agency's data, books calls and appraisals, hands over to a person, never goes dark |
| 39.4 | `sprint-39.4-credits-on-site` | Credits on plan cards, pricing table and feature list; HQ usage report |

## Market check

| Who | Website chat | Where they fall short |
| --- | --- | --- |
| Mantis | Enquiry forms on the private-sale site | No AI; nothing answers out of hours or books a time |
| Rex, VaultRE, AgentBox | CRM with web forms and lead capture | Chat is a third-party add-on, billed separately, not trained on the agency's own listings |
| realestate.com.au, Domain | Enquiry forms to the agent | The portal owns the buyer; no booking with the agent's own calendar |
| Generic chat widgets (for example Intercom- or Tidio-style tools) | AI chat | Not about property: no listings, appraisals or inspections, and per-seat pricing |

**Parity:** answer questions at any hour and capture the enquiry.
**Additions:** the bot answers only from the agency's own listings, results and services, books into
the agent's own calendar (appraisal, call, inspection), hands over live to a person, and is paid
for with credits already in the plan. When credits run out it never goes dark: it takes details
for a call back and tells the principal.

## Rules for every bot

- Says it is an AI in its first message. Never negotiates price, never gives legal, tax or finance
  advice, never promises a sale price.
- Answers only from what the platform knows to be true (feature list, prices from Admin → Pricing,
  help articles; for tenants, their own listings, sold results, services, fees and FAQ). If it
  doesn't know, it says so and offers a person.
- Asks consent before keeping contact details (Privacy Act and Spam Act), with a link to the
  privacy policy.
- Bot protection (Turnstile) on first message; rate limits per visitor and per site.
- Conversations stay in Australia; AI is the Claude API (owner decision, 13 Dec 2026).

## 39.1 AI credits

- `ai_credit_entries` ledger per agency: top-ups (+) and uses (−), each use marked as from the
  month's included credits or from top-ups, with the source (copilot, website bot, phone line),
  the person and a reference.
- Included credits reset each month (Sydney time); bought credits never expire and are used after
  the included ones.
- HQ settings (Admin → Pricing → AI credits): included credits per plan, pack size and price
  (before GST; GST added at HQ's rate).
- The copilot spends from the same balance (one request = one credit; the morning brief and
  searches stay free). This replaces its per-agent allowance and its own top-ups; any copilot
  top-ups left this month move across as credits.
- Back office: **AI credits** page for the principal (included, used by source and by person, top-up
  balance, buy a pack, history). Everyone sees the balance in the copilot panel. A warning at 80%
  and at 100%, by email to the principal.

Built (39.1 to 39.3): settings page Agency → Website bot (on or off, name, first message, who gets
leads on the agency site, own answers, recent chats); bookings use the agent's own booking settings
(Sprint 33.3) and land in the inbox like any booking; hand-overs become an inbox enquiry with the
chat. Main-site chats with details are Admin → Enquiries → Website chat; demo hours are set on
that page.

## 39.2 Ask Soldly on soldsolo.com.au

- A chat button on every page of the main site. Answers from `FeatureCatalogue`, plan prices,
  "Sell it yourself" packages and help articles, so it can't invent a feature or a price.
- Books a demo: shows free times from Soldly's own demo calendar (HQ sets the hours and who takes
  them) and confirms by email with a calendar invite; or starts the free trial.
- Every conversation becomes a lead in HQ's inbox with the transcript, the visitor's answers
  (agency size, current CRM, state) and the booking. HQ pays: no tenant credits are used.

## 39.3 Ask Soldly on agency and agent websites

- On the agency's storefront and every agent's own site. Settings: the bot's name (default "Ask
  Soldly"), greeting, on or off, and which agent takes leads.
- Answers from the agency's listings, verified results, private-sale packages, contact details,
  agents and its own answers (a free-text FAQ on the settings page). Listing pages keep their own
  listing chat (the buyer assistant of Sprint 6.4), so the floating bot is hidden there and on the
  booking page.
- Books appraisals, calls and inspections into the right agent's calendar with the existing
  booking system; connects the visitor with the agent or agency (live in the inbox, an SMS to the
  agent, or a call-back request).
- One credit per conversation. With no credits left, the bot takes the visitor's details for a
  call back, and the principal is told.

## 39.4 Credits on the website

- Plan cards (home, pricing, join, billing), the pricing table ("AI credits a month" row) and the
  feature list show each plan's AI credits, read from the settings, so they change when HQ changes
  them.
- HQ report in Admin → Pricing → AI credits: credits used this month by source, the ten agencies
  using most and what they have left, packs sold and their revenue before GST, and how many agencies
  ran out.
- Owner decision 4 applied to the pricing page: a "price on application" plan's "Book a call" now
  goes to Soldly's own demo booking (/demo), not the MCS calendar, which stays in the back office.

## Verification

Tests for the ledger and the monthly reset, top-up billing with GST, the copilot spending credits,
each bot's answers being limited to its sources (with a fake AI client), bookings, hand-over, the
out-of-credits fallback, and the settings HQ and tenants change.
