# Sprint 69: agencies, solo agents and private sellers on one platform

Owner decision, 29 Dec 2026 (meeting with Wes). Soldly stays a SaaS company for agencies and agents. Private selling
moves fully to Soldly itself. The three segments never compete:

- **Agencies** get everything except private-sale packages: agency, agents, CRM, marketing, websites, portals.
- **Solo agents** (licensed to trade in their own name) get the same for one person: their own website and web
  address, the website builder, contacts, listings and portals. They get no team, offices or private-sale packages.
- **Private sellers** sell with Soldly directly, using HQ's packages and HQ's portal accounts. If they want help,
  verified local agencies are offered the lead, and the first to accept and pay HQ's lead fee is connected.

Agencies and solo agents connect their own realestate.com.au and Domain accounts, and Soldly does not interfere
with that. HQ lists private sellers through HQ's own accounts once Wes confirms the portal agreements.

## Sub-sprints

| # | What | Status |
|---|---|---|
| 69.1 | Solo agent plans: plan audience, three default plans, Admin → Pricing, Billing | Done |
| 69.2 | Solo agent sign-up with the licence check; one-person back office | Done |
| 69.3 | Website: home page journey, Why us for each segment, pricing tabs | Done |
| 69.4 | Private selling only with Soldly; agency wording without private-sale packages (was 70.3) | Done |
| 69.5 | HQ switch to open private selling; Private selling desk and menu | Done |
| 69.6 | Desk pages: Sellers and each seller's story, Assisted sellers, Listings to check with send-back reasons | Done |
| 69.7 | Buyer follow-up with automatic seller reminders, Portal publishing failures, private seller orders | This PR |
| 70.1 | Paid assisted leads | |
| 70.2 | "Your agent" in the seller's back office; notifications | |
| 70.3 | (Moved into 69.4, so no page promises what agencies can no longer do) | Done in 69.4 |
| 70.4 | Stories and retest pack | |

## Market check

| Leader | Agencies | Solo agents | Private sellers | Where it falls short |
|---|---|---|---|---|
| Mantis | Agency CRM, websites, portals | Same product, priced per office | Not sold to the public | One product for all; a solo agent pays for office features they never use |
| Rex | Full agency CRM | Not a separate plan | None | Built for large offices; set-up takes weeks |
| VaultRE | Agency CRM | Not a separate plan | None | Same as Rex; no consumer side |
| AgentBox | Agency CRM | Not a separate plan | None | Same; dated interface |
| Buymyplace | None | None | Fixed-price packages, portal listing | No path to a local agent when a seller needs help |
| realestate.com.au / Domain | Agency subscriptions | Agency subscriptions | Private listing through a provider | Sell advertising, not software; a seller who needs help is on their own |

**What Soldly adds:** one platform with a plan made for each segment; a solo agent's plan priced for one person;
private sellers who need help are passed to verified local agencies as paid leads, so agencies win business from
private sellers instead of competing with them; every visitor is routed to their own page in one click.

## 69.1 Solo agent plans

**Built**
- `agency_plans.audience`: `agency` (default) or `solo`. Scopes `forAgencies()` and `forSolo()`; `isSolo()`.
- Three solo plans added once by migration, switched on: Solo Start $69, Solo Pro $119, Solo Max $169 a month
  before GST (yearly = 10 months). Each is for one member and one office, flat priced, with a 14-day trial.
  HQ edits them in Admin → Pricing under their own heading, "Solo agent plans".
- What each solo plan leaves out (Admin → Agent tools defaults, only where HQ hasn't set them):
  - Solo Start: follow-up plans, newsletters, goals, AI lead briefs, paid ads, CRM sync, project stock, API.
  - Solo Pro: goals, CRM sync, project stock, API.
  - Solo Max: goals, project stock, API.
- Solo Pro and Solo Max include your own domain and automatic vendor reports; Solo Max includes an AI phone line
  for each listing. AI credits a month: 100, 300 and 600.
- Every agency list stays agency-only: the home page, pricing, sign-up, Ask Soldly, FAQs, website plan sections,
  agent seats. "Going independent?" now compares with the solo plans.
- Billing: a solo agent sees the solo plans and can move up to an agency plan; agencies see agency plans only.
  The existing plan limits stop a solo plan from having a second member or office.

**Tests**
- `SoloPlansTest`: the migration's plans and defaults, the scopes, agency lists exclude solo plans, Billing's
  choice of plans, the limits, the own-domain, vendor report and phone line plan lists.

## 69.2 Solo agent sign-up

**Market check.** Mantis, Rex, VaultRE and AgentBox sign up an office: a sales call, then set-up over days or weeks,
with no separate path for one agent. None asks whether the licence lets the agent trade alone, so a salesperson can
buy a product they can't legally use on their own.

**Built**
- `/solo-agents/join` (`agents/{slug}` is an agent's own website): the same four guided steps as agencies, worded
  for one person: Your plan, Your web address, Your website, Licence and you. No agent count, no "who pays".
- "Your business name" (most agents use their own name) becomes the web address, checked live.
- A required "My licence lets me trade in my own name" box, which explains that a salesperson or agent's
  representative registration must work under a licensed agent. HQ verifies the licence like any agency's before
  listings go to the portals.
- The solo form takes solo plans only and the agency form agency plans only.
- Thank-you and welcome pages for one person: "Bring your contacts" replaces "Invite your team"; the checklist's
  team step counts as done.
- The agency back office hides Team and Approvals for a solo agent (`currentAgency.solo`). The plan limits stop a
  second member or office, with a message that points to an agency plan.
- The site funnel records "Solo agent trial started".

**Tests**
- `SoloAgentSignUpTest`: the solo form's plans, signing up, the licence box, each form's plans, the welcome.
- `join.test.tsx`: the solo steps and what's sent; `navigation.test.ts`: the team-only menu items.

## 69.3 The website for all three

**Market check.** Mantis, Rex, VaultRE and AgentBox each have one home page for agencies; a solo agent or a home
owner has to work out alone whether the product is for them. Buymyplace and realestate.com.au talk only to sellers.
Most ask for a name, email and phone before showing a price ("book a demo"), which loses visitors who wanted an
answer first.

**Built (owner-approved preview of 29 Dec 2026)**
- Home page: "One platform. Built for how you work." straight after the hero, the first step of the visitor's
  journey. Each choice answers at once and asks for no details:
  - I run an agency: slide the number of agents and see the monthly price, worked out by the same quote as the
    pricing calculator.
  - I'm an agent on my own: type your name and see a preview of your website at your web address.
  - I'm selling my home: slide the value and see a 2% commission against the cheapest package (an example,
    labelled as one). Shown only while Soldly sells to home owners.
  - Each choice leads to its own Why us page and its own pricing tab.
- Why us: tabs for Agencies (the existing page), Solo agents and Private sellers. The two new pages use the same
  road of steps, then each challenge and Soldly's answer, then a call to action.
- Pricing: the same tabs. Solo agents shows the solo plans from Admin → Pricing with their trial and the licence
  note; Private sellers shows HQ's packages, GST included. While private selling is closed the tab is hidden and a
  "Find a local agent" box points home owners to verified agents.
- The current tab is marked for screen readers (`aria-current`); the others are links.

**Tests**
- `ThreeAudiencesTest`: the home page's journey data, the pricing tabs open and closed, the Why pages.
- `audiences.test.tsx`, `why-audience.test.tsx`, `sell-pages.test.tsx`: the answers, the tabs and the links.

## 69.4 Private selling only with Soldly

**Owner decision (29 Dec 2026):** agencies and solo agents can never switch private selling on; if they could,
Soldly would compete with its own customers. No live agency sells packages yet, so nothing needs carrying over.

**Market check.** Mantis and Buymyplace both sell private-sale packages to owners and software to agents, so the
same company competes with its own customers for the same seller. realestate.com.au and Domain avoid this only by
selling advertising, not service. Soldly separates them: owners buy packages from Soldly; agencies get the owners who
want help as leads.

**Built**
- `Storefront::offersPrivateSelling()` is true for Soldly's own storefront only. Agency storefronts, the website
  plans section, the website bot and checkout never offer agency packages; checkout says
  "<agency> doesn't sell private-sale packages. Packages are sold by Soldly."
- The private-selling switch can be turned off but not on (with the reason shown). The Packages and pricing menu
  item is gone; its address shows a short page explaining the change, with links to New leads and Portals.
- Migration: every agency's switch goes off and their own packages stop selling. Nothing is deleted; orders and
  success fees on packages sold before keep working.
- The demo agency and developer sandboxes no longer switch private selling on.
- Agency wording rewritten so no page promises packages (this was 70.3, brought forward so the site is never
  wrong):
  - Home: "Build your own agency. Win more sellers."; the second hero slide is "Home owners near you, sent to
    you." with example seller leads; the module card is "Seller leads near you"; "Sound familiar?" now answers the
    DIY seller with leads; the package income calculator and the "Payments" integrations are removed.
  - How it works step 3: "Go live and win more sellers", with team and seller leads instead of packages and Stripe.
  - Why us for agencies: journey steps 1 and 4, and the "Seller leads near you" module replacing packages.
  - /for-agencies, page titles and descriptions, the Starter plan's first line ("Seller leads from home owners
    near you", reworded on live plans HQ never edited), sign-up and welcome lines.
  - FAQs: "Does my agency sell private-sale packages?", "How do seller leads work?", "I work on my own. Is there a
    plan for me?" (price from Admin), own domain on Solo Pro and Solo Max.
  - FeatureCatalogue: the agency package items are replaced by "Seller leads near you".
  - Ask Soldly knows private selling is Soldly's alone and knows the solo plans.
- Every claim about leads is true today: "match me with agents" already tells verified agencies covering the
  suburb and connects the ones who accept. 70.1 adds HQ's lead fee.

**Tests**
- Updated: `PrivateSellingSwitchTest`, `AgencyPrivateSaleTest`, `EasierPackagesTest`, `PackageServiceLevelsTest`,
  `SellerCheckoutTest`, `SuccessFeeTest`, `DemoFixturesTest`, `StorefrontRoutingTest`, `AskEverywhereTest`,
  `AgentPricingTest`, `HomeWordingTest`, `SeoTest`, and the platform page tests.

## 69.5 HQ Private selling desk

**Market check.** Buymyplace and similar private-sale sites run support from a shared inbox and a CRM built for
something else, so staff hunt across tools. Mantis, Rex and VaultRE have no consumer side at all. Agency CRMs
show counts per page, which we copy, but none shows "what needs you now" first.

**Built (owner-approved preview of 29 Dec 2026)**
- HQ menu group "Private selling": Desk, Sellers, Listings to check, Assisted sellers, Questions, Buyer
  follow-up, Get Help tasks (moved from Product), Portal publishing, and for super admins only Orders and refunds,
  Packages and lead fee. Five items show a count of what waits: listings to check, assisted sellers with no agency
  yet, new questions, buyer enquiries unanswered for over 24 hours, and private listings a portal rejected.
- Until each has its own page (69.6), the menu items open the existing pages filtered to private sellers.
- Desk: the open/closed switch, four figures (live listings, packages sold this month, package revenue this month,
  assisted sellers waiting), "Needs you now" with each line linking to the work, where every private listing is,
  the latest assisted sellers with their status, and the newest questions.
- Opening and closing private selling is now HQ's choice on the desk (super admins, password confirmed, with a
  plain confirmation and an audit entry). It replaces the server setting, which stays as the starting value. The
  website, Pricing, Why us, the house storefront, checkout and package credits all follow it.
- The contact form asks "What is it about?" (My agency or work as an agent / Selling my own home). Home owners'
  questions get the new "Private seller" type, show on the desk and under a "Private sellers" filter in
  Enquiries and demos. One inbox, no copies.
- Buyer enquiries stay with the seller; HQ only sees the ones left unanswered.

**Tests**
- `PrivateSellingDeskTest`: the desk and menu counts, the switch's permissions and its effect on the site, the
  contact form's seller questions, the filtered menu pages.
- `private-selling.test.tsx`, `navigation.test.ts`.

## 69.6 Sellers, Assisted sellers and Listings to check

**Market check.** Buymyplace-style sites keep sellers in a general CRM: staff open the CRM for the person, the
payments tool for what they paid and the inbox for what they asked. Rex and VaultRE show a contact's history, but
only for an agency's own vendors. Agency approval tools (Mantis, Rex) take a free-text reason only, so the same
"photos too dark" note is typed again and again.

**Built**
- Sellers (`/admin/private-selling/sellers`): every home owner with a private listing, newest first, searchable by
  name or email and filtered by listing stage. Each row shows the latest listing and its package, what they have
  paid, and the agency connected to them if they asked for one. Agencies' own sellers never appear.
- One seller's page: email and call buttons, every listing with its stage, package and buyer enquiries (unanswered
  ones flagged), every payment and refund, each time they asked for an agent and who was connected, and the
  questions they sent HQ. Each part links to the page that does the work (Approvals, Billing, Questions).
- Assisted sellers (`/admin/private-selling/assisted`): every request for a local agent, with tabs for No agency
  yet, Waiting, Connected and Closed (with counts), a search, the seller's words, and email and call buttons. The
  ones no agency has taken are outlined in red. The wording stays true to today's rule (the first agencies to
  accept get the details); 70.1 changes it when paid leads go live.
- Listings to check opens Approvals, where HQ approves or sends back. Send back now offers the six most common
  reasons as one-tap buttons that add a line each; reviewers can still write their own.
- Desk, Sellers and Assisted sellers share tabs; "Needs you now" links to the exact filtered page.

**Tests**
- `PrivateSellerPagesTest`: the Sellers list (HQ sellers only, latest listing, paid total, search and stage
  filter), a seller's whole story and the 404 for agency sellers, assisted filters and counts, staff only.
- `private-sellers.test.tsx`, `approvals-reasons.test.tsx`, `private-selling.test.tsx`.

## 69.7 Buyer follow-up, Portal publishing and private seller orders

**Market check.** realestate.com.au and Domain send a private seller's enquiries to their email and stop there; an
unanswered buyer is lost silently. Buymyplace has no follow-up at all. Agency CRMs (Rex, VaultRE, AgentBox) flag
overdue enquiries for the agent, but nobody above the agent sees them. Portal rejections show only in a feed log
that support staff rarely read.

**Built**
- Automatic reminder: every hour, a private seller with buyer enquiries unanswered for 24 hours gets one email
  naming each buyer and listing, with a "Reply to buyers" button. Each enquiry is mentioned once, and only
  enquiries from the last seven days, so an old backlog never floods a seller. It is a service message about
  their own listing, so it does not depend on marketing consent.
- Buyer follow-up (`/admin/private-selling/follow-up`): every waiting buyer, oldest first, with how long they
  have waited, the buyer's words, the seller's name and phone, Call, Email and "Remind now". After 48 hours the
  card turns red and says "Call the seller"; a "Call the seller" tab shows only those. Support staff can send a
  reminder (it is customer service); the desk's "Needs you now" leads with the buyers to call.
- Portal publishing (`/admin/private-selling/portals`): private listings a portal rejected, with each problem
  and how to fix it, the number of tries, the seller, and a button to open the listing.
- Orders and refunds opens Billing → Payments filtered to private sellers (packages and pay at settlement).
- Every Private selling page shares one row of tabs.

**Tests**
- `BuyerFollowUpTest`: one email per seller for buyers waiting a day and never twice, agency listings and old
  backlog left out; the follow-up page, the call flag, the reminder button; portal failures for HQ listings only;
  the private seller orders filter.
- `buyer-follow-up.test.tsx`.
