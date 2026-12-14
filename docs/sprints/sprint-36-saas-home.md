# Sprint 36: soldsolo.com.au sells the software again

Status: direction approved by the owner (Srini, with Wes's agreement) on 14 December 2026.
Owner: "Main page should represent our value, why one should use it, what all we offer in one
place, and packages. It cannot be agency-style home search pages." 36.1 approved to build; 36.2 to 36.4 for the owner's approval of the section and page list.

## Why

Owner (14 December 2026): "soldsolo.com.au is always SaaS selling software. Each agency creates an
account and gets home search and the rest, and chooses how they want it. If the main website shows
listings, how can we sell to agents and agencies? How do they know what the platform is? It was
like that before; on top of it, add a few more pages or sections based on what was recently built,
and cross-check."

This reverses the Sprint 29.2 decision (13 December 2026) that made the main site home a listings
portal. Listings stay where agencies and sellers choose to show them: each agency's own site (its
sub-domain, its own domain, or soldsolo.com.au/<agency>), and homes.soldsolo.com.au for private
sellers. The main site's buyer pages (/buy, /rent, /sold, Find an agent, property pages) keep
working for links and search engines, but are no longer the front door.

## What the market leaders do

| Site | What they do well | Where they fall short |
| --- | --- | --- |
| Mantis (mantisproperty.com.au) | Home sells to agencies: product, features, "book a demo" | No prices, features not split by role, nothing for independent agents or private sellers |
| Rex | Feature pages by area, integrations list | Prices behind a demo; migration is a paid project |
| VaultRE | Clear product tour, customer stories | Prices behind a demo; no self-serve trial |
| AgentBox | Feature list, integrations | Dated, no pricing, no trial |
| Buymyplace | Private-seller packages with prices | Nothing for agencies or agents |
| realestate.com.au, Domain | Listings portals | Not software for agencies; agents pay to appear |

SoldSolo: one site that shows what an agency, an agent and a private seller each get, with real
prices from Admin → Pricing, a free trial, a free move from the agency's current system, and the
calculator for agents going independent.

## 36.1 The home page sells the software (approved)

- "/" on soldsolo.com.au shows the software page (today's /for-agents page). /for-agents
  redirects there (301).
- Header: Features, Agencies, Agents, Private sellers, Pricing, Move to SoldSolo, Help, Log in,
  Start a free trial, and "Search homes" linking to homes.soldsolo.com.au.
- Buy, Rent, Sold and Find an agent move to the footer. Their pages and addresses are unchanged.
- A home page published in Admin → Website (the builder) still replaces "/", as before.

## 36.2 The home page covers what has been built (approved 14 December 2026)

Every line is checked against the code before it ships, and prices come from Admin → Pricing.

1. Hero: private-sale and agency software for Australia; free trial; "Move in free".
2. Who it's for: three cards: agencies, agents (including independent), private sellers.
3. Agencies: branded site on a sub-domain or own domain, packages paid to you, publishing to
   realestate.com.au and Domain, price estimate, buyer matching, team, offices and lead routing,
   pipeline, appraisals, proposals and online listing authority, vendor reports, brand kits and
   campaigns, website builder with AI draft and review, rentals, HQ controls.
4. Agents: their own website, contacts and "who to call today", booking calls and appraisals,
   follow-up plans, newsletters and market updates, mailbox and number, goals and AI lead briefs,
   paid ads, AI copilot and phone line, services and fees for verified sellers, going
   independent (calculator and plans).
5. Private sellers: packages, free price estimate, contract before listing, help from local agents.
6. Portals and integrations: REA, Domain, socialrealestate.ai, VaultRE, Rex, AgentBox, MRI Eagle,
   ChatGPT and Claude, API, feed and website widget.
7. Move to SoldSolo free: any system, three screens, checked before anything goes live.
8. Trust: verified results, scam and fake-buyer protection, Australian hosting.
9. You shape it: ideas board and What's new.
10. Plans and packages (live), questions, and a closing call to action.

- **Built (36.2):** `FeatureCatalogue` holds every feature by audience (agencies, agents,
  private sellers, connections), each with the sprint that built it; the home page shows the
  highlights, /features shows all of them. "Why SoldSolo" (four points), the comparison table
  (now with moving in free, everything in one system and prices on the page), "Recently added"
  (the latest published releases, unless HQ unticks "On soldsolo.com.au" in Admin → Releases),
  private-seller packages and agency plans, all from the admin. The trial length and "from" price
  come from the plans. Keeping it current: `FeatureCatalogueTest` fails when a sprint document
  is neither in the catalogue nor in `NOTHING_TO_SHOW`, and CLAUDE.md makes this part of every
  sprint.

## 36.3 New pages (approved 14 December 2026)

- /features: built in 36.2.
- /for-agencies and /for-agents: one page each for the two audiences (agents includes
  independents). (/agencies and /agents are already the directory.)
- /move: moving from MRI Eagle, VaultRE, Rex, AgentBox, Mantis or anything else, free.
- **Built (36.3):** /for-agencies and /for-agents (hero, the audience's full feature list and the
  connections, plans), /move (systems from the move tool, three steps, done-for-you with 7 days'
  access, two-way sync for the CRMs with an API), all in the sitemap. Header: Features, Agencies,
  Agents, Private sellers, Pricing, Help, Search homes; footer "Agencies and agents" adds For
  agencies, For agents, Move to SoldSolo free and Going independent. Agent profiles get "Visit
  agency website" (the agency's sub-domain or own domain); agency profiles use the same label.

## Owner rule: where agency sites live

Owner (14 December 2026): "Agency design will always be a sub-domain or their own domain linked."
Already true since Sprint 18.8: each agency's site is `<agency>.soldsolo.com.au` or its own domain;
soldsolo.com.au never shows an agency's design. Open question for the owner: the main site's
directory pages from Sprint 29.3 (soldsolo.com.au/agencies/<agency> and /agent/<agent>, with the
35.6 services and fees) stay as short directory pages, with a "Visit agency website" button to the
agency's sub-domain or own domain (owner, 14 December 2026; built in 36.3).

- **Built (36.1):** "/" serves the software page (canonical "/"); /for-agents redirects (301);
  one header on every main-site page (Features, Private sellers, Websites, Pricing, Go
  independent, Help, Search homes, Sign in, Book a demo, Start free trial); the listings home and
  its controller are removed; a new builder home starts from the software page.

## 36.4 Checks

- A table of every claim on these pages against the code that does it.
- Links, accessibility (WCAG 2.2 AA), search (canonical, SoftwareApplication schema), mobile.
- Tests: "/" renders the software page; /for-agents redirects; header and footer links.
