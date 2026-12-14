# Sprint 37: the brand from .env, and pricing by agency and agent

Status: 37.1 approved and built (14 December 2026). 37.2 and 37.3 proposed, for the owner's approval.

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

## 37.2 Pricing: agencies and agents first, then selling yourself (proposed)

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
- Open for the owner: the per-agent prices were written in USD; everything else is in AUD.
  Sprint 35's rule "no upsell layer: everything ships to everyone" conflicts with features that
  differ by plan; the alternative is every plan with every feature and plans differing by AI
  allowance and support.

## 37.3 socialrealestate.ai first (proposed)

Owner (14 December 2026): listing on socialrealestate.ai is the core purpose; with
realestate.com.au and Domain publishing it should be highlighted, in bold, everywhere.

- Wherever listing places are shown (home page, feature list, plans, packages, the listing
  studio, portal status, seller and agent dashboards, emails), the line reads "Listed on
  **socialrealestate.ai**, **realestate.com.au** and **Domain**", in that order, in bold.
- A shared component and a server helper produce the line, so the order and emphasis can't
  drift; a test checks the pages that show listing places use it.
