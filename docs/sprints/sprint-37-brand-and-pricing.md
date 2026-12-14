# Sprint 37: the brand from .env, and pricing by agency and agent

Status: 37.1 built; 37.2 and 37.3 approved by the owner on 14 December 2026.

## 37.1 The brand from .env (approved)

Owner (14 December 2026): "Wherever we use the word SoldSolo, if tomorrow the platform name
changes, it should automatically update from .env", and "In .env change the default name to Soldly".

What already existed (Sprint 32.3): `Brand::name()` and `Brand::domain()` read
`SOLDLY_BRAND_NAME` and `SOLDLY_BRAND_DOMAIN`; the build plugin (`vite.brand.js`) swaps the name in
every page at build time, but from GitHub repository variables, not the server's `.env`.

- **Built (37.1):**
  - The deploy reads `SOLDLY_BRAND_NAME` and `SOLDLY_BRAND_DOMAIN` from the server's `.env` before
    building, so one setting drives pages, emails, PDFs and messages (repository variables are
    the fallback). Only letters, digits, spaces, dots and hyphens are accepted.
  - The default name is **Soldly** (config, the build plugin, `.env.example`, the production
    example); the house storefront ("<brand> Homes"), the legal entity line and `APP_NAME`
    follow it unless set.
  - Every server string that typed the name now uses `Brand::name()`/`Brand::domain()`, or
    `{brand}`/`{domain}` in fixed text read through `Brand::text()` (feature list, MCS, partner
    statement, Get Help, portal routing, SRE, support access, AI prompts, config FAQs and consent
    text). Config files read `.env` directly, as they load before the brand setting.
  - The logo's wordmark is built from the one name; the app manifest is served from the brand.
  - `BrandLiteralsTest` fails if server code or config types the name again (comments, HQ
    commands and the `.env` fallbacks are allowed). `BrandFromEnvTest` switches the brand and
    checks pages, the feature list, emails, labels and messages.
  - Not changed: code names, settings keys, commands and webhook headers that say "Soldly";
    text people have saved (packages, pages, emails written in the admin), which HQ edits;
    the two static API reference files for developers.

## 37.2 Pricing: agencies and agents first, then selling yourself (approved)

Owner (14 December 2026): agency flat fee $50 a month; per agent Starter 99, Pro 149, Network
249; two pricing pages, agencies and agents first, then a page for selling your home yourself;
list what each package gets (especially the AI); prices editable in the admin.

| Market leader | What they do | Where they fall short |
| --- | --- | --- |
| Mantis | Per-office pricing, AI on Premium only | Prices behind a demo; AI costs extra |
| Rex | Per-user pricing, add-ons (API, AI) | Add-ons priced separately; hard to compare |
| VaultRE | Per-user tiers | Prices on request |
| AgentBox | Per-user | No public pricing |
| Buymyplace | Seller packages with prices | Nothing for agencies |

Proposal:
- **/pricing: Agencies and agents.** Each plan is the agency fee plus a price per agent, using the
  existing "per agency" model (agency price, 0 agents included, a price per agent). Admin →
  Pricing keeps every number editable. A table shows which features each plan includes, from the
  feature list, with AI marked.
- **/pricing/sell-it-yourself: "Sell it yourself".** The private-seller packages, the comparison
  with commission, and the landlord packages.
- **Recommended plan contents** (agency fee $50 for every plan):
  - Starter, per agent: agent website, contacts and who to call today, pipeline, appraisals and
    online listing authority, AI listing studio, publishing to **socialrealestate.ai**,
    **realestate.com.au** and **Domain**, enquiries, inspections and offers, vendor reports, buyer
    matching, booking calls, mailbox, moving in free.
  - Pro, per agent: everything in Starter, plus follow-up plans, newsletters and market updates,
    paid ads, AI copilot, AI lead briefs and goals, AI phone line, brand kits and campaigns,
    two-way CRM sync, services and fees for verified sellers.
  - Network, per agent: everything in Pro, plus networks and referrals, shared project stock,
    group reporting, Listing Loop and Juwai, API, feed and widget, priority support.
- Owner decisions (14 December 2026): all prices in AUD; features differ by plan (this replaces
  Sprint 35's "everything ships to everyone"); the seller page is "Sell it yourself".
- **Built (37.2):** `AgentPricing` sets Starter, Pro and Network on the live platform to $50 for
  the agency plus $99, $149 or $249 per agent a month (yearly = 10 months), "per agency" model
  with no agents included, offices 1 / 3 / unlimited, no member cap, new plan wording; Starter
  starts with follow-up plans, newsletters, goals, AI lead briefs and paid ads switched off
  (Admin → Agent tools), unless HQ already chose. /pricing: agencies and agents (plans,
  calculator, "What each plan includes" from FeatureCatalogue and the same per-plan tool switches
  the app enforces, AI marked); /pricing/sell-it-yourself: the private-seller packages. The home
  page shows plans before "Sell it yourself". The test seeder keeps the old prices as fixtures.
- Next (37.4): copilot, AI phone line, CRM sync, networks, project stock and the API become
  switchable tools too, so Pro and Network differences beyond the agent tools are enforced and
  shown in the table.

## 37.3 socialrealestate.ai first (approved)

Owner (14 December 2026): listing on socialrealestate.ai is the core purpose; with
realestate.com.au and Domain publishing it should be highlighted, in bold, everywhere.

- Wherever listing places are shown (home page, feature list, plans, packages, the listing
  studio, portal status, seller and agent dashboards, emails), the line reads "Listed on
  **socialrealestate.ai**, **realestate.com.au** and **Domain**", in that order, in bold.
- A shared component and a server helper produce the line, so the order and emphasis can't
  drift; a test checks the pages that show listing places use it.
- **Built (37.3):** `ListedOn` and `Rich` (frontend) put socialrealestate.ai first and the three
  names in bold: the home page (hero, comparison, meta description), pricing, plan and package
  cards (channel lists in that order), the feature list (home, /features, audience pages), the
  sign-in panels and the seller pages. Wherever the places depend on packages, only the places
  the packages really use are named: "Sell it yourself" and each storefront's home read their
  packages' channels. Server messages name socialrealestate.ai first.
- Open for the owner: SoldSolo's own paid seller packages list on our website,
  realestate.com.au and Domain, not socialrealestate.ai. Adding it is a tick per package in
  Admin → Pricing (channels), and its costs go on the seller's invoice (Sprint 31.4).

