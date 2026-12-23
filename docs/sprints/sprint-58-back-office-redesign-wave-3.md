# Sprint 58: back-office redesign, wave 3

Owner, 23 Dec 2026: the remaining agency and agent pages, using the wave 1 building blocks.

## 58.1 Files, related pages as tabs, numbers and empty states

- Every file box (26 pages: brand kit, storefront, contacts import, website, ideas, legal documents and
  more) now looks like the other buttons instead of the browser's "Choose File, No file chosen".
- Get Help: Prices, Jobs, Reports, Results and verified reviews and Full service requests as one row of tabs
  on each of those pages (shared LinkTabs), instead of underlined links.
- Portals: Portal health as the main button; numbers (connected, live on portals, waiting, need fixing);
  links to Partners and API, feeds, CRM and switching moved to the foot of the page.
- Empty pages say what happens next: What's new (with a link to share an idea), Campaigns (drafted for you
  when a listing goes live), and the Academy no longer says "you've finished every course" when there are
  none yet.
- The page-foot note is a block, so it can hold paragraphs and forms.

Market check: Rex, VaultRE and Mantis all leave the browser's own file box and link lists; none says what
an empty page is waiting for.

## 58.2 Error pages, tables and tabs on phones

- Error pages (403, 404, 419, 429, 500, 503) in the product's look: a plain title, the reason (for a refused
  page, the real reason in sentence case rather than capitals), and "Back to your dashboard" or "Go to the
  home page" plus "Go back". Rex and Mantis show the framework's bare error page.
- Listings: status, agent and the row buttons stay on one line.
- The underlined section tabs (Listings and pipeline, Storefront, Brand and marketing) scroll sideways on a
  phone instead of making the page wider than the screen.

Tests: ErrorPagesTest.

## 58.3 Website link, integrations as tabs, the menu regrouped (owner, 23 Dec 2026)

- Dashboard: the agency's website address under the name, with View website and Copy link; "Set up your
  website" when it isn't live yet.
- Portals, Portal health, Feeds, Your CRM, Partners and API and Switch to Soldly as one row of tabs on each of
  those pages (tabs the plan leaves out are hidden). One menu item: "Portals and integrations".
- Agency menu: Today (Dashboard, New leads, Inbox, Approvals) · Sales (Pipeline and listings, Contacts,
  Inspections, Offers) · Marketing (Brand and marketing, Portals and integrations) · Website (Website,
  Packages and pricing, Website assistant, Website changes) · Team (Team, Get Help, Move to Soldly) ·
  Account (Billing, Payments, Settings) · Help and learning.
- Agent menu: Today · Sales · Marketing · Me · Help and learning, in the same order of importance.

Market check: Rex and VaultRE menus run to 20+ flat items; Mantis mixes settings into work. Ours is seven
short groups, work first. Every address is unchanged.
