# Sprint 32: SRE statement, portal account links, the move to Soldly, launch check

Status: spec for the owner's approval (13 December 2026). Plan: `sprint-30-32-plan.md`.

The last sprint of the plan. Soldly gets a monthly statement of what it owes socialrealestate.ai,
agencies can be linked to Soldly's portal accounts with an approval step, the site moves from
soldsolo.com.au to soldly.com.au under the Soldly name, and the whole product is tested end to end
before launch.

## What we have today

- Order lines for the SRE part of Soldly packages (`order_items.kind = 'sre'`, 31.4), SRE orders
  placed by agents (`sre_orders`, 31.2), launch fees (`portal_launches`, 31.1).
- Agencies choose "Through Soldly" for realestate.com.au and Domain themselves (31.1); there is no
  approval step and no per-agency portal agent IDs under Soldly's account.
- The brand name is a setting (`soldly.brand.name`, "SoldSolo"), but "SoldSolo" is also written
  directly in about 160 page files and 320 server files (copy, emails, PDFs, SEO).
- Domains are settings (`soldly.domains.*`); storefronts, the house site, developers and the edge
  hosts follow them. Agencies' own domains point at the edge by CNAME.

## Market leaders

| | What they do | Where they fall short |
|---|---|---|
| **Buymyplace** | One brand, sells under its own portal account. | No statement for partners; no agency side. |
| **Mantis** | Agencies hold their own portal accounts; billing statements per agency. | Nothing like a partner statement or a shared portal account. |
| **Rex, VaultRE, AgentBox** | Portal uploads per agency, upload reports in the CRM. | No shared-account approvals; partner billing is manual. |
| **realestate.com.au (Ignite)** | Listing upload reports and invoices per agency. | Statements cover REA only, never a partner like SRE. |

Gaps we fill: a partner statement that reconciles itself against the partner's own figures, an
approval queue before an agency lists under Soldly's accounts, and a rename with zero broken links.

## Our plan

### 32.1 SRE statement

- A monthly statement (Australian time, calendar month) of what Soldly owes SRE: every paid order
  line of kind `sre` (Soldly packages with SRE), less refunds, with the order, listing and date.
- Agencies' SRE orders (31.2) are listed for information only (SRE invoices agents directly).
- **Reconciliation:** SRE's own monthly figures (from its API, or a CSV the team uploads) are
  matched line by line: matched, only in Soldly, only in SRE, amount differs. Differences need a
  note before the month can be closed.
- Close the month: the statement is locked, a PDF and CSV are kept, and the SRE team is emailed.
  Admin page: Finance, SRE statement. Optional SRE referral fee to Soldly (owner decision: a setting,
  off by default) shows as a separate line when on.

### 32.2 Linking agencies to Soldly's portal accounts, approved in admin

- "Through Soldly" (31.1) becomes a request: the agency asks, the Soldly team approves or declines
  in admin (with a reason). Until approved, listings keep going through the agency's own account,
  or wait.
- The approval checks the agency's licence is verified and records the portal's agent ID for each
  of the agency's agents under Soldly's account (REA and Domain need one per agent for the ad to
  show the agent's photo and details). Missing IDs are listed for the team to add.
- Soldly can suspend an agency's link (listings move back or are withdrawn, with an email first).
- Agencies already "Through Soldly" before this sprint are approved automatically, so nothing stops.

### 32.3 Move to soldly.com.au and rename to Soldly

- Every name people read comes from the brand setting: the hard-coded "SoldSolo" in pages, emails,
  PDFs, invoices and SEO is replaced by the setting, then the setting changes to "Soldly". Code,
  config keys, commands and HTTP header names stay as they are (they already say Soldly).
- New domains: soldly.com.au (main site), homes.soldly.com.au (private sellers), developers and
  storefront hosts under soldly.com.au. Certificates through the existing Caddy edge.
- **301 redirects** from every soldsolo.com.au address to the same path on soldly.com.au, kept for
  at least two years; sitemaps, canonical links, structured data and robots updated; Google Search
  Console change of address checklist in the runbook.
- Email: sending domain soldly.com.au set up (SPF, DKIM, DMARC) before switching; replies to old
  addresses still arrive. Stripe, REA, Domain, SRE webhooks and OAuth redirect addresses updated,
  with the old ones accepted during the change-over.
- Agencies' own domains keep working (they point at the edge, not at the old domain); agencies on
  the old storefront host get the new one with a redirect.
- A dry run on a staging copy, then a scheduled switch with a rollback plan.

### 32.4 Full end-to-end test and launch check

- Scripted journeys run against staging in a real browser (Playwright): private seller (estimate,
  package, listing, portals, offers, contract), landlord, agency sign-up and trial, website builder
  and templates, agent workspace, portals through Soldly and own accounts, SRE, billing, admin.
- Launch checklist: security headers, rate limits, backups and a restore test, error alerts,
  queues and schedules running, accessibility (WCAG 2.2 AA) checks on key pages, page speed,
  privacy policy and terms naming Soldly, data residency in Sydney.
- A short report: what passed, what was fixed, anything waiting on outside parties.

## Rules this follows

- **GST and tax invoices:** the statement is a record of amounts owed; SRE issues its own tax
  invoice to Soldly. Amounts are GST-inclusive, as on the orders.
- **Privacy Act:** the statement shows order and listing references, not sellers' contact details.
- **Spam Act and email:** the sending domain changes only once SPF, DKIM and DMARC pass.
- **Consumer law and advertising:** the rename keeps the same legal entity details on invoices; the
  licensee details on ads (31.1) are unchanged.

## Decisions to confirm

1. The SRE statement is **monthly** (recommended), not per order.
2. "Through Soldly" needs **admin approval** from now on, and agencies already using it are
   approved automatically (recommended).
3. Redirects from soldsolo.com.au stay for **at least two years** (recommended).
4. The switch to soldly.com.au happens **after 32.4's staging test passes**, on a date you pick
   (recommended), rather than as soon as 32.3 is merged.

## Order and size

| Sub-sprint | Depends on | Size |
|---|---|---|
| 32.1 SRE statement | 31.2, 31.4 | M |
| 32.2 Portal account links, approved in admin | 31.1 | M |
| 32.3 Move to soldly.com.au, rename | none | L |
| 32.4 End-to-end test, launch check | 32.1 to 32.3 | M |

## Owner decisions (13 December 2026)

All four recommendations agreed: monthly statement; "Through Soldly" needs admin approval with
existing users approved automatically; redirects kept at least two years; the switch to
soldly.com.au after the 32.4 staging test, on a date the owner picks.

## Built (32.1)

- `SreStatements`: for a month (Australian time), every paid order line of kind `sre` plus a
  negative line for each refund's share of the SRE part; agencies' SRE orders listed for
  information; optional referral fee (`sre.referral_percent`, 0 = off, on admin Pricing).
- SRE's figures from `GET /api/partner/v1/statements/{month}` or an uploaded CSV, matched by order
  reference: matched, only in Soldly, only in SRE, amounts differ. Every difference needs a note.
- Closing (after the month ends, with no unexplained lines) locks a snapshot, and emails the PDF and
  CSV to `SRE_STATEMENTS_EMAIL`. Page: `/admin/sre-statement` (super admins), linked from Pricing.

## Built (32.2)

- Choosing "Through Soldly" is now a request: the agency sees "Waiting for Soldly to approve" and
  keeps its own account meanwhile; the Soldly team gets an email. Approved agencies switch back and
  forth freely; agencies already through Soldly before 32.2 count as approved.
- `/admin/portal-links` (super admins): approve (only once the licence is checked), decline or
  pause with a reason the agency sees by email, and each agent's ID under Soldly's account. Pausing
  moves listings back to the agency's own account, or they wait.
- The agent's ID under Soldly's account goes in the REAXML `listingAgent` as `agentID`, so the ad
  shows the agent.

## Built (32.3)

- `App\Support\Brand` (name, domain, text): about 340 strings in emails, notifications, PDFs, SMS,
  invoices, AI prompts and help text now read the brand setting (`SOLDLY_BRAND_NAME`,
  `SOLDLY_BRAND_DOMAIN`) instead of saying "SoldSolo" / "soldsolo.com.au". Constants that can't call
  code are passed through `Brand::text()` where they're shown. Admin command descriptions and seeded
  default content keep the old wording (editable).
- Pages: `vite.brand.js` renames "SoldSolo" and "soldsolo.com.au" in page code at build time from
  `VITE_BRAND_NAME` / `VITE_BRAND_DOMAIN`, which the deploy workflow passes from GitHub repository
  variables. Unset, the build is unchanged.
- Old addresses: `SOLDLY_LEGACY_HOSTS` maps old hosts to new ones (exact, `www.`, and `.domain`
  suffixes for storefronts). Pages answer 301 to the same path and query; webhooks, feeds, OAuth
  callbacks, the API, health and non-GET requests are served in place. Old hosts keep certificates.
- Runbook: `docs/deploy/move-to-soldly.md` (DNS, email authentication, settings, outside services,
  Search Console change of address, rollback). The switch itself waits for 32.4 and the owner's date.

## Built (32.4)

- `soldly:launch:check` now also checks: AI on the Claude API (or Bedrock only in `ap-southeast-*`);
  Soldly's REA and Domain accounts on the partner agency (required with `--live`); socialrealestate.ai
  connected, its statement email and per-package amount; the public address on the brand domain; old
  soldsolo.com.au addresses redirecting once the brand domain changes (required then); the scheduler
  heartbeat (required with `--live`). Each run now starts fresh (it kept old rows when run twice).
- `tests/e2e/journeys.py`: a real browser signs in as visitor, private seller, agency principal,
  agent and super admin (two-step code included), opens 45 main pages and checks status, console
  errors, one main heading, image alt text, named buttons and links, labelled fields, page language
  and load time; plus security headers and five public pages at phone width. Read-only, safe to
  repeat on staging.
- Result on the demo data: 51 of 51 clean. Report and the rest of the launch list (backups and a
  restore test, manual keyboard and screen-reader pass, legal review, outside dependencies):
  `docs/launch/launch-check.md`.

Sprint 32 complete. The switch to soldly.com.au follows `docs/deploy/move-to-soldly.md` after the
journeys pass on staging, on the owner's date.
