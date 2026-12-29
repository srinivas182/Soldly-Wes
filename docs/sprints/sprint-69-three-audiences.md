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
| 69.3 | Website: home page journey, Why us for each segment, pricing tabs | This PR |
| 69.4 | Private selling locked off on agency and solo plans | |
| 69.5 | HQ switch to open private selling; Private selling desk and menu | |
| 69.6 | Desk pages: Sellers, Assisted sellers, Buyer follow-up; send-back templates; seller reminders | |
| 70.1 | Paid assisted leads | |
| 70.2 | "Your agent" in the seller's back office; notifications | |
| 70.3 | Agency wording without private-sale packages | |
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
