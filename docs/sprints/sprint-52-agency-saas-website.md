# Sprint 52: Soldly as an agency-only SaaS, and a main website that sells it

Owner's decisions, 21 Dec 2026 (Srini, for Wes). Status: **approved 21 Dec 2026** from the previews
(home page v3.1 with the six-slide hero, the Why Soldly page with the journey road).

## Owner's decisions

1. **Soldly is SaaS for agencies only.** HQ does not sell to private sellers: no HQ seller packages, no HQ
   private-sale sign-up, no HQ seller menus. Agencies keep their own packages and their own private-sale service.
   The aim is no conflict or competition with the agencies we sell to.
2. **Owners who visit the main site are sent to agencies on Soldly**, never to an HQ package.
3. **"Find a Soldly agency"** shows in the menu only once HQ has at least 10 agencies live on the platform.
4. **The brand is Soldly.** soldsolo.com.au is only the domain (the server's `SOLDLY_BRAND_NAME` is set by the owner).
5. **The home page must read like the market leader's SaaS page**, not a website builder: a carousel hero of
   agency needs, the platform, a live demo booking, agencies' problems, the money, integrations, designs, Australian
   rules, switching, pricing and a founding-agency offer. Ask Soldly is on every page.
6. **Menu:** Home, How it works, Designs, Why Soldly, Switch to Soldly, Pricing, Contact us.
7. **Why Soldly (the features page)** opens with the agency's journey as a curved road, then every module with
   "The challenge" and "The Soldly way".

## Market check

General practice from the vendors' public sites, not verified against each current release:

- **Mantis** sells a turn-key private-sales portal to businesses at a flat monthly fee; it does not sell to home
  owners itself. Its site is a feature list with screenshots; no live demo without a call, no visible journey.
- **Rex, VaultRE (MRI Vault), AgentBox**: agency CRMs; "book a demo" first, prices hidden or "from" only.
- **Buymyplace, forsalebyowner**: sell to owners directly, which is exactly the conflict our owner rules out.
- **realestate.com.au, Domain**: portals that agencies pay; they do not run the agency's private-sale business.

Where they fall short, and what Soldly adds: prices on the page; a demo agency anyone can open without a call;
the owner journey that ends at an agency, never at the platform; one platform instead of five products; Australian
rules (state forms, altered-photo labels, data in Sydney) stated plainly.

## Sub-sprints

### 52.1 Agencies only

- New setting `soldly.hq_private_sales` (`SOLDLY_HQ_PRIVATE_SALES`, default **off**).
- With it off:
  - The house storefront's selling pages (home, price estimate, guides, suburb pages) redirect to the main site's
    "Selling your home?" page. Its listing pages, and existing sellers' sign-in and listings, keep working.
  - No new HQ seller orders: checkout on the house storefront is refused with a plain reason. Paid orders and
    listings are untouched.
  - Package credits can't be bought on the main site any more; credits already bought can still be used and given.
  - `/sell` becomes **"Selling your home? Sell with a local agency"**: why an agency on Soldly, ask up to three local
    agencies for a free appraisal (the existing `/appraisal` form), and the agency directory once 10 agencies are
    live. `/sell/privately`, `/sell/agent-assisted`, `/sell/with-an-agent`, `/pricing/sell-it-yourself` and
    `/rent-out-privately` redirect to it.
  - HQ's menu loses Approvals, Listings and Our own storefront (they were for HQ's own private sales). The pages
    stay for any old private sale still running.
- Agencies' packages, private selling, checkout and payments are unchanged.

### 52.2 The new home page, menu and How it works

- Home: the six-slide hero carousel (Platform, New income, Portals, Buyers, Ask Soldly, Websites) with tabs,
  auto-advance that pauses on hover and focus and when reduced motion is set, and arrow-key support; the portals
  strip; "One platform for every part of your agency" (nine modules, each linking to its section on Why Soldly by
  name); the live demo band; "Sound familiar?"; the income calculator with real sliders (plan price from Admin →
  Pricing); "Works with what you already use"; the ten designs; "Built for Australian rules"; Switch to Soldly;
  pricing from Admin → Pricing; the founding-agency offer (HQ setting, off until the owner switches it on, with
  the places taken counted from real founding agencies); the final call to action.
- Menu and footer as decided; no buyer search, private-seller or independent-agent links in the menu. Their pages
  keep working for old links.
- `/how-it-works`: sign up in four steps, move in free, go live.
- Ask Soldly button on every main-site page.

### 52.3 Why Soldly

- `/features` becomes Why Soldly: the journey road (nine stops; a numbered list on phones), then nine modules, each
  with the challenge, the Soldly way, what's included (from FeatureCatalogue) and a product picture.

### 52.4 Schedule a live demo, and the agency directory

- Changed by the owner, 21 Dec 2026: no shared demo account (Northbank is being removed with its old data). Instead,
  **"Schedule a live demo"** opens HQ's booking page, a GoHighLevel or Calendly link set in Admin → Plans and pricing,
  in a new tab. Every "Book a demo" on the main site uses it; with none set they open the demo page on this site.
- "Find a Soldly agency" in the menu and footer only when 10 or more agencies are live and listed; it opens the
  existing agent directory.

## Out of scope

Customer logos, quotes and results (none exist yet); the product video; company logos for integrations (names
only until permission is given).

## Built (21 Dec 2026)

- **52.1** `SOLDLY_HQ_PRIVATE_SALES` (off): `IdentifyStorefront` sends the house storefront's selling pages to `/sell`;
  `SellerCheckout::createOrder` refuses house orders; `PackageCreditController` create/store go to `/sell`;
  `SellPagesController::sell` renders "Selling your home? Sell with a local agency" (`directoryOpen` from
  `AgentDirectory::isOpen()`, 10 agencies); the old seller pages redirect (301). HQ menu without Approvals, Listings
  and Our own storefront; footer "Selling your home?". Tests: `AgenciesOnlyTest`; phpunit keeps the old house flow
  on for its existing tests.
- **52.2** `platform/home` rebuilt from `components/soldly/marketing/hero-carousel.tsx` and `home-sections.tsx`
  (Bricolage Grotesque for headings, self-hosted); `FoundingOffer` with Admin → Plans and pricing → Founding-agency
  offer (`PUT /admin/pricing/founding`); `/how-it-works`, `/designs`; new menu and footer. Tests:
  `AgencyHomePageTest`, `platform-pages.test.tsx`.
- **52.3** `/features` is Why Soldly: the journey road (`JOURNEY`, `roadPath`), nine modules with anchors, then every
  feature from FeatureCatalogue. Tests: `features.test.tsx`, `ShowcaseTest`.
- **52.4** `LiveDemo` (`demo.booking_url`, https only) set at `PUT /admin/pricing/live-demo`; shared as
  `brand.demoUrl`; `DemoLink` opens it in a new tab from the home band, the final call to action, the menu and the
  footer. `brand.directoryOpen` for the menu and footer. Tests: `LiveDemoAndDirectoryTest`, `platform-pages.test.tsx`.
- **52.5** (owner, 21 Dec 2026: "delete Northbank, keep only HQ"): `soldly:demo:reset --empty` and
  `./demo-fresh-start.sh <address> --empty` keep head office only and build no demo agencies; `SOLDLY_DEMO_WORLD=false`
  (written by the script) stops the 3am rebuild and deploys from bringing Northbank and Geelong back, while demo mode
  keeps everything from really being sent. Why Soldly opens at the section in the address (`#listings` from the home
  page). Tests: `DemoEmptyStartTest`, `features.test.tsx`.
