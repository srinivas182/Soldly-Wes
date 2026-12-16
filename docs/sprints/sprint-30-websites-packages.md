# Sprint 30: websites, packages and pricing

Status: approved by the owner on 13 December 2026 with all four recommendations (below). Built one
Update (Sprint 15C.1, 16 Dec 2026): the HQ minimum package price below was removed at the owner's request; agencies set their own prices.
sub-sprint at a time; each section ends with what was built.
Plan and owner decisions: `sprint-30-32-plan.md`. Branch per sub-sprint: `sprint-30.<m>-<slug>`.

Every sub-sprint below has five parts: **what we build**, **what we have today**, **what the
market leaders do**, **where they fall short**, and **our plan** (the easiest version for
sellers, agents, agencies and HQ), followed by **done when** (what the tests prove).

Market leaders checked (December 2026): Mantis (first), Rex, MRI Agency Studio, Agentbox,
Reapit, Placester (US, for per-agent website pricing), Buymyplace, realestate.com.au and Domain.

---

## 30.1 Website tiers and how they are priced

**What we build.** Website tiers that HQ sets in admin. Each tier has a standard price and an
SRE-feed price. It is charged either **per agent** (the default) or **per agency** with N agents
included plus a price for each extra agent.

**What we have today.** `AgencyPlan` has one monthly price, one yearly price, and limits on
members and offices. There is no per-agent charge, no SRE-feed price and no extra-agent price.

**Market leaders**
- **Mantis:** a flat monthly CRM plan from about $75, websites quoted separately, and add-ons
  such as property management that need a higher plan.
- **Rex and MRI Agency Studio:** quote by demo. Prices are not public, and multi-office groups
  are custom.
- **Placester:** per-agent "active agent" pricing. It charges only for agents whose website is
  launched (about US$25 a month each) and includes some agent slots in team plans.

**Where they fall short**
- Hidden prices (Rex, MRI) slow agencies down.
- Flat plans (Mantis) make a one-agent agency pay the same as a ten-agent agency.
- Nobody shows the agency the exact monthly total before it changes plan.

**Our plan**
- Tier fields:
  - `pricing_model`: per agent or per agency
  - `price_per_agent`
  - `included_agents`
  - `price_per_extra_agent`
  - `sre_feed_price` (per agent or per agency, following the model)
  - `page_limit` (used in 30.7)
- **Only active agents are counted.** An agent is billable when their login is active and their
  agent website is switched on (Placester's fairer model). Admins, assistants and suspended
  agents are free.
- A **live price calculator** on the agency's billing page and on the public pricing page shows
  "3 agents × $X + SRE feed = $Y a month" before anything changes.
- Changes take effect at the next bill and use Stripe quantity-based prices, so adding an agent
  mid-month is pro-rated automatically. The current monthly price stays as a fallback, so
  existing agencies are not affected.
- HQ admin: a tier editor with a preview of the price for 1, 3, 5 and 10 agents.

**Done when**
- Per-agent and per-agency totals are right for 1 to N agents, including extra agents.
- The SRE-feed price is added only when the feed is on.
- Existing plans bill exactly as before.
- The calculator matches the invoice.

**Built (30.1)**
- `agency_plans`: `pricing_model` (flat, the default, so existing plans are unchanged; per_agent; per_agency),
  `included_agents`, extra-agent and SRE-feed monthly and yearly prices, and the Stripe prices for those parts.
  `agencies.sre_feed`; `agency_subscriptions.billed_agents` and `stripe_items`.
- `PlanPricing`: who is billed (active principals and agents whose agent website is published), the quote part
  by part, and the Stripe quantities. The same sums run in the browser (`lib/plan-pricing.ts`).
- `AgencyBilling`: checkout sends each part; `syncAgents` adds, changes or removes the extra-agent and SRE-feed
  Stripe items (pro-rated) when a member or an agent website changes (queued `SyncBilledAgents`), when the feed
  is switched, on a plan change, and daily (`soldly:subscriptions:sync-agents`). Webhooks keep the extra items.
- Admin, Pricing: how each plan is charged, agents included, extra-agent and SRE-feed prices, and a table of
  the monthly price for 1, 3, 5 and 10 agents.
- Agency billing: the price part by part, agents counted, "with your agents" price on each plan, and the
  socialrealestate.ai feed switch. Prices page and join page: per-agent wording and "Work out your price".
- The feed switch is billing only for now; which listings go to SRE follows it from 31.2.

---

## 30.2 Agency private-selling switch and the minimum package price

**What we build.** An agency switch: "Offer private selling (agent-assisted) packages". Agency
packages cannot be priced below the admin minimum ($695) if they publish to realestate.com.au,
Domain or SRE. A free "our website only" listing is allowed.

**What we have today.** Agencies' `SellerPackage` rows have any price and no channel flags.
There is no switch.

**Market leaders**
- **Mantis:** sells a private-sales module to agencies (the owner signs up, lists, then pays).
  The agency sets its own prices with no floor.
- **Buymyplace:** fixed packages from about $745 to $1,995, all with realestate.com.au and Domain
  "until sold".

**Where they fall short**
- With no floor, agencies can undercut and the portal costs are not covered.
- Sellers can't tell which packages actually reach the portals.

**Our plan**
- Agency setting `private_selling_enabled` (off by default). When it is off, the agency's
  packages and the "Sell with us privately" links are hidden.
- Each package gets **channel ticks**: our website, realestate.com.au, Domain, SRE.
  - Ticking any portal or SRE enforces the minimum, with a plain message: "Packages that publish
    to realestate.com.au, Domain or SRE start at $695."
  - Website-only packages may be $0.
- HQ admin setting: `agency_package_minimum` ($695). If HQ raises it, existing packages below the
  new minimum are flagged for the agency. They are never changed silently.
- Sellers see the channel icons on every package card.

**Done when**
- A package below the minimum with a portal tick is refused.
- A $0 website-only package is allowed.
- The switch hides and shows the packages.
- Raising the minimum flags old packages.

**Built (30.2)**
- `agencies.private_selling_enabled` (off for new agencies; on for agencies already selling packages, the demo
  agency and developer sandboxes). Off hides packages on the storefront home, builder pricing sections and
  checkout; sellers already on a package keep their add-ons.
- `seller_packages.channels` (website, rea, domain, sre), set on existing packages from their price.
  `PackageRules`: the minimum ($695 by default, setting `packages.agency_minimum_cents`), checked when an agency
  saves a package that publishes to the portals or SRE; website-only packages and add-ons are free of it.
- Agency Packages page: the switch, "Where it's published" ticks, and a "Below the minimum" badge.
- Admin Pricing: "Agencies' packages" minimum with the list of packages below it; raising it emails the
  agencies affected (`PackagesBelowMinimum`) and changes nothing. Soldly's packages get channel ticks too.
- Sellers see "Listed on: ..." on package cards (storefront, main Prices page, builder pricing, checkout).

---

## 30.3 Soldly's three packages, bought for a property, given to an agent

**What we build**
- Soldly's own packages, set in admin: Essentials about $850, Plus about $1,450 and Premium about
  $1,995, each with **SRE FlexSale included**.
- A package is bought **for a named property**.
- The seller can use it themselves or **give it to any agent**.
- Agents can buy a package upfront to launch a listing.

**What we have today**
- The house storefront has packages, and `ApplyPaidPackage` links a paid package to a listing.
- There is no "for which property" step before the listing exists, no transfer to an agent and
  no SRE inclusion flag.

**Market leaders**
- **Buymyplace:** the package is tied to the listing at checkout, can't be passed to an agent,
  and includes portals until sold.
- **Mantis:** the owner pays after entering the listing, and the agency controls everything.
- **realestate.com.au and Domain:** sell only to agents, not to owners.

**Where they fall short**
- A seller who starts privately and then wants an agent loses what they paid.
- Nobody lets the owner carry a paid campaign to the agent of their choice.

**Our plan**
- **Buy for a property.** Checkout asks for the address first (our address suggestions), then
  the package. It creates a **package credit** linked to that address.
- The credit can be:
  - **used** by the seller (it starts their listing)
  - **given** to any agent on Soldly. The seller picks the agent from Find an agent; the agent
    accepts; the listing launches under the agent with the package already paid. Declines and
    expiry return the credit to the seller.
- **Agents buy upfront**: the same checkout from the agent area, for a named property.
- **SRE FlexSale included**: a package field `includes_sre` (ticked on Soldly's three). This
  records the SRE amount owed for Sprint 32's statement. The real SRE order is placed in 31.2.
- One credit is used once and is tied to one address. Refunds follow the existing refund policy
  until the listing goes live.
- Prices, names and inclusions are set in admin. Discount codes (existing Promo) work as they do
  now.

**Done when**
- A credit is created for the address.
- Give, accept, decline and expiry all work.
- The listing launches as paid under the agent.
- An agent's upfront purchase works.
- `includes_sre` is recorded.
- A credit can't be used twice or for another address.

**Built (30.3)**
- `package_credits` (`PackageCredit`) and `seller_packages.includes_sre`. A data step moves Soldly's Essentials
  and Plus to $850 and $1,450 where they were still at the old defaults, adds Premium ($1,995) if missing, and
  marks the three as including SRE FlexSale and publishing to SRE.
- `PackageCredits`: buy for an address (Soldly's paid packages, promo codes, paid to Soldly; an agent can buy
  for their agency), `paid` and `refunded` (order events), `use` (a draft listing with the package already
  paid: the seller's own, or under the agent's agency led by them), `give`, `takeBack`, `accept`, `decline`,
  and `tick` every 15 minutes (offers unanswered after 7 days go back; credits lapse after 12 months).
  Every step is locked and audited; emails `PackageGiven` and `PackageGiveAnswered`.
- Pages: `/packages/buy` (address first, then package, "Buying as" for agents) and `/packages` (bought by you,
  given to you; list it myself, give it to an agent with a directory search, take back, accept, decline).
  The Prices page sends paid packages to `/packages/buy`. Buying a package makes the buyer a seller.
- Admin: "Includes SRE FlexSale" tick on Soldly's packages.
- The SRE order itself is placed in 31.2; 32.1 reads `includes_sre` for the statement.

---

## 30.4 Paid change requests that become add-ons

**What we build.** An agency asks HQ for a website change. HQ quotes it, and the agency pays
upfront. When it's done, HQ can offer the finished change to other agencies as an add-on.

**What we have today.** Nothing. Change requests come in by email.

**Market leaders**
- **Rex, MRI and Mantis:** custom work through support tickets, quoted by email and invoiced
  later.
- **Real Coder** (agency web shop): hourly work from about $140 an hour.

**Where they fall short**
- No status for the agency to watch.
- Invoices arrive after the work.
- A useful change built for one agency is never offered to others.

**Our plan**
- Agency page **"Request a change"**: what you want, the page, a screenshot, and how urgent it is.
- HQ inbox. HQ writes a quote (price and days); the agency approves and pays by card.
  - Statuses: requested → quoted → paid → in progress → done.
  - Emails go out at each step.
- When it is done, HQ ticks **"Offer to other agencies"**. This creates a priced add-on
  (`SellerPackage` add-on style, but for websites) that other agencies switch on themselves.
- All payments use the existing Stripe and invoice code with GST.

**Done when**
- The full status flow works.
- Payment is needed before work starts.
- An add-on made from a request can be bought by another agency.
- Each agency sees only its own requests.

**Built (30.4)**
- `website_change_requests` and `website_addons`; order kind `website_work` (Soldly invoices the agency; the
  invoices show on the agency's Billing page).
- `WebsiteRequests`: submit (with screenshot, urgent flag; HQ emailed), quote, pay (Stripe Checkout on Soldly's
  account; a second click reuses the unpaid order), paid and refunded (order events), start, finish, decline,
  cancel, offer as add-on, buy add-on (an already-quoted request at the add-on price, so HQ sees it in the
  same queue). Emails at each step (`WebsiteRequestUpdate`).
- Agency: Marketing › Website changes (`/agency/website/requests`), principals and admins. HQ: Business ›
  Website requests (`/admin/website-requests`) with quote, start, done, decline, offer to other agencies, and
  the add-on list with how many agencies bought each.

---

## 30.5 Website builder: section library, editing on the page, undo

**What we build.** The easiest builder of its kind:
- drag sections in from a library
- click text on the page to edit it
- undo and redo

**What we have today**
- A builder with 14 section types.
- Drag to reorder in a side list, and a form per section.
- A preview of the saved draft, plus version history and restore.
- No undo, and no editing on the page.

**Market leaders**
- **MRI Agency Studio:** a drag-and-drop CMS, ten templates, and "basic customisations" only
  (colours, fonts, sections).
- **Reapit:** drag-and-drop editing with styling options.
- **Rex:** a managed CMS. Bigger changes go through Rex.
- **Mantis:** websites built by Mantis, plus WordPress and Wix plugins.
- **Placester:** a codeless builder and an AI website builder.

**Where they fall short**
- Builders made for professionals confuse agents.
- Simple builders can't do enough without support.
- Few have proper undo, and none checks a page before it goes live (we add that in 30.6).

**Our plan**
- **Section library panel** with thumbnails, grouped as Top of page, Selling, Trust, Listings and
  Contact. Drag a section into the preview, or click "Add here" between sections.
- **Click to edit** headings, text and buttons in the preview. Images open the media picker.
  The side form stays for full detail, and for keyboard and screen-reader users (WCAG 2.2 AA:
  every drag has a button alternative).
- **Undo and redo** (Ctrl+Z / Ctrl+Shift+Z and buttons) for the last 50 changes in the session.
  Autosave of the draft every few seconds, with "Saved" shown.
- **New sections:**
  - testimonials (from `SaleReview`)
  - video
  - suburb profile
  - map
  - contact form
  - logo strip
  - two columns
- **Duplicate section** and **hide on phone**.
- Publishing, history and restore stay as they are.

**Done when**
- Adding, moving, editing on the page, undo/redo and autosave all work.
- Keyboard-only use works.
- The new sections render on agency and agent sites.
- Old pages are unchanged.

**Built (30.5)**
- Section library: grouped (Top of page, Selling, Trust, Listings and people, Text and media, Contact) with a
  small sketch of each section; click to add, or drag it into the list; "Add a section after …" on every
  section, and a drop zone at the end. Keyboard users have a button for every drag.
- Click to edit: in the preview, clicking a section opens it in the editor and puts the cursor in the headline
  or text that was clicked (the preview tells the editor through a same-site message only).
- Undo and redo for the last 50 changes (buttons, Ctrl+Z, Ctrl+Shift+Z or Ctrl+Y outside text boxes).
- Autosave: the draft saves three seconds after the last change and the preview refreshes; publishing stays a
  deliberate click. "Draft saved 2:41 pm" shows the state.
- New sections: Reviews (verified, first names only, this agency's), Video (YouTube or Vimeo, privacy-friendly
  embed), Suburb profile (homes for sale and sold this year there, counted live), Map, Contact form (to the
  agency's inbox), Logos, Two columns. "Hide on phones" for any section; Duplicate already existed.

---

## 30.6 AI draft and AI review of pages

**What we build** (AI provider: the Claude API directly, owner decision 13 December 2026)
- **AI draft:** describe the page and get the sections filled in.
- **AI review:** a check before publishing for spelling, plain English, missing details,
  accessibility (alt text, link text) and property-advertising rules.
- Both run on Amazon Bedrock in Sydney.

**What we have today**
- `AiClients` (Bedrock and Anthropic), `ListingWriter` and `WordingChecks` exist for listings.
- Nothing for website pages.

**Market leaders**
- **Placester:** an AI website builder and an AI content assistant.
- **Hostinger:** generates a whole site from a prompt.
- **Rex, MRI and Mantis:** no AI page writing advertised.

**Where they fall short**
- Generic AI text, and nothing checks it against Australian advertising rules (state rules on
  licensee details, misleading price claims).
- AI output usually overwrites the user's work.

**Our plan**
- **"Draft with AI"** on a new or empty page. Pick the page type (About us, Selling with us,
  Suburb, Careers and others) and add a few facts; the agency profile, team and suburbs fill the
  rest. The AI returns **our own section JSON**, which is checked against `SectionTypes`, so it
  can't break the page. It arrives as a draft; nothing is published.
- **"Rewrite"** on any text field: shorter, friendlier, more professional.
- **"Check before publishing"** (also run automatically when Publish is pressed):
  - a list of findings, each with "Fix it" (AI suggestion) or "Ignore"
  - blocking findings only for legal items: licence number, and agency name on agency pages
- Costs: counted per agency in the existing usage meter, with a monthly allowance per tier
  (30.7).
- Bedrock in the Sydney region only, per our residency rule. Demo mode uses the fake client.

**Done when**
- A draft passes section validation.
- The review finds planted problems (missing alt text, missing licence number, all-caps price
  claim).
- Usage is counted.
- No AI call happens in demo mode or without Sydney routing.

**Built (30.6)**
- `PageAi`: `draft` (page type plus the user's facts and the agency's own details; the reply is our section
  data, cleaned section by section, so one bad section is dropped rather than the draft; never published),
  `rewrite` (shorter, friendlier, more professional, plainer; within the field's limit), and `review` (plain
  checks always: claims, who-should-live-here wording, vague button text, buttons without links, logos without
  names, empty video and map; an AI read on request, kept only for fields that exist on the page, each with a
  "Fix it" replacement). The brand voice shapes drafts and rewrites.
- Legal check: an agency site without its licence number or name cannot be published (the only blocking
  items); Publish runs the page check first and offers "Publish anyway" when only advice remains.
- AI runs on the provider set in Admin › Integrations. Owner decision (13 December 2026): use the Claude API
  keys directly, as the site runs on DigitalOcean; Bedrock stays possible, but only in an `ap-southeast-*`
  region. The demo and tests use their sample clients. Each use is logged in `site_ai_uses` against a monthly allowance
  (`ai.site_monthly_limit`, 40, until the tier's own allowance in 30.7).
- Editor: "Draft with AI", "Check page" and a Rewrite row under long text fields.

---

## 30.7 Page limits by tier and ready-made templates

**What we build**
- Each website tier has a page limit and an AI allowance.
- Ready-made site templates per tier.

**What we have today**
- Unlimited pages.
- One starter (the `SiteStarter` home).

**Market leaders**
- **Placester:** about 25 pages on its entry plan, 75 on the middle plan and more on the top
  plan.
- **MRI Agency Studio:** ten templates.
- **Mantis:** custom design.

**Where they fall short**
- Templates are visual only, without real-estate content, so agencies still face a blank page.
- Limits are found only when you hit them.

**Our plan**
- Tier fields: `page_limit` and `ai_allowance`. The builder shows "7 of 25 pages used" all the
  time and offers the upgrade before the limit, not after.
- Unpublished drafts count, deleted pages don't. Going down a tier never deletes pages; it only
  stops new ones.
- **Template gallery:**
  - six full-site templates (Classic, Modern, Coastal, Prestige, Rural, Rentals-first)
  - each with home, about, sell, rent, team and contact pages already written and filled from the
    agency's data
  - each tier allows a set of templates
- One click applies a template as **drafts**. Live pages change only when you publish.
- HQ can add and retire templates in admin.

**Done when**
- The limit is enforced, with a friendly message.
- Downgrading keeps the pages.
- A template creates draft pages filled with the agency's data.
- Template access follows the tier.

**Built (30.7)**
- `agency_plans`: `page_limit`, `ai_allowance`, `allowed_templates` (set in Admin › Pricing). The builder shows
  "9 of 10 pages used"; adding a page or a template past the limit is refused with a plain message; moving to a
  smaller tier never deletes pages. The AI allowance from 30.6 now follows the tier.
- `site_templates` with six built-in ready-made websites (Classic, Modern, Coastal, Prestige, Rural, Rentals
  first), each with Home, Our story, Selling, Renting and Get in touch pages, fully written, with professional
  photos and the agency's name, about text, phone and email filled in; listings, team, results and reviews
  come live. Owner request (13 December 2026): every template ships with default photos and content, so an
  agency only needs to edit.
- Photos: free-to-use Pexels photos (Pexels licence: free for commercial use, no attribution needed), stored
  on Soldly at `/images/site-templates/`. New hero style "Photo behind the text" (full-width banner).
- Template cards show a preview picture (`/images/site-templates/previews/<key>.jpg`, captured from the real
  page), a Preview button (the full home page with the agency's details, nothing saved), and Use (all pages
  added as drafts; nothing published). Templates outside the tier show as locked.
- HQ: retire or offer templates, and "Save these pages as a template" from Soldly's storefront site.

---

## 30.8 Rentals from private landlords ("Rent out privately")

**What we build.** Private landlords list rentals on Soldly, and the main site's Rent search
shows them beside agencies' rentals.

**What we have today**
- Private landlords can already start a rental (Sprint 17.3).
- Applications and tenant selection exist.
- The main-site Rent search includes listings with no agency.
- There is no "Rent out privately" page or package, and no clear label on the cards.

**Market leaders**
- **Buymyplace:** landlord packages listed on realestate.com.au and Domain "until leased".
- **realestate.com.au and Domain:** agents only, unless through a provider.
- **Mantis:** property management for agencies only.

**Where they fall short**
- Private landlords get the portals but no tools: no applications, no screening and no lease
  steps.
- Renters can't tell a private landlord from an agency.

**Our plan**
- Main-site page **"Rent out privately"** with landlord packages, set in admin like the sale
  packages (the same "bought for a property" credit from 30.3; the SRE inclusion is optional).
- A **"Private landlord"** label on rental cards and pages. The Rent search gets a filter: all,
  agencies, private landlords.
- The landlord's dashboard uses the existing applications and tenant-selection flow.
- Rentals from a landlord's package appear on the main site automatically.
- Footer and nav: "Rent out privately" under Homes.

**Done when**
- A landlord buys a package, lists, and appears in Rent with the label.
- The filter works.
- Applications reach the landlord.
- Agency rentals are unchanged.

---

## Order and size

| Sub-sprint | Depends on | Size |
|---|---|---|
| 30.1 Website tiers | none | M |
| 30.2 Private-selling switch and $695 minimum | none | S |
| 30.3 Soldly packages, credits, give to agent | 30.2 | L |
| 30.4 Paid change requests and add-ons | none | M |
| 30.5 Builder: library, edit on page, undo | none | L |
| 30.6 AI draft and review | 30.5 | M |
| 30.7 Page limits and templates | 30.1, 30.5 | M |
| 30.8 Private landlord rentals | 30.3 | S |

**Decisions to confirm with the owner**
1. Count only **active agents with their website on** for per-agent billing (recommended).
2. AI review **blocks publishing** only for legal items (licence number, agency name); everything
   else is advice.
3. Six templates to start; tiers decide which ones are available.
4. A package credit that isn't used expires after **12 months** and is refundable until the
   listing goes live.

### Built (30.7b): template redesign

- Six full sites, each with its own design (fonts, colours, corner shapes), a photo banner with a
  Buy/Rent/Sold search, and 10 to 12 home sections in its own order, plus Our story, Selling,
  Renting and Get in touch pages. 41 licence-free Pexels photos in `images/site-templates/library`.
- New sections: live numbers (overlap or band), featured home, photo mosaic, photo cards (services or
  places), full-width photo band, appraisal split with an address box. Spotlight reviews over a photo,
  portrait team, moving logo strip.
- Page "Design" setting in the editor; sections fade in on scroll (off for reduced motion); photos zoom gently on hover.
- Previews show example homes, figures and reviews only when the agency has none yet, each marked
  "example" and never shown on a live site.

### Built (30.8): rentals from private landlords

- Packages have an audience: sale (default) or rental. Two landlord packages, set in admin under
  "Landlord packages": Lease Essentials $199 and Lease Plus $349, both until leased, on
  realestate.com.au, Domain and SoldSolo. Prices are starting points for Wes to confirm.
- `/rent-out-privately` on the main site (menu footer under Homes): how it works, packages, the free
  start, the tools and questions. A package links to `/packages/buy?package=…`, which shows only
  landlord packages.
- A landlord package credit starts a rental listing. It cannot be given to an agent, and agencies
  cannot buy one (they list rentals from Listing Studio).
- "Private landlord" on rental cards in the main-site Rent search and on the listing page. Rent
  search has the "Listed by" filter: anyone, private landlords, agencies.
- Applications and tenant selection use the existing rental flow; agency rentals are unchanged.
