# Sprint 29: the main site (week 1 of the 30-day plan)

Status: approved by the owner (13 December 2026); building. Complete: 29.1 to 29.10 (and the 29.2 fix), 13 December 2026.

## Why

Wes (owner, 13 December 2026): Soldly is its own business and brand, a marketing and listing
partner of socialrealestate.ai (SRE). The main site must be a professional, multi-page property
website that shows listings from every participating agent, agency and private seller, and
appeals equally to traditional agents, independent agents and sellers who want more choice.

Today the platform domain (soldsolo.com.au) is one long page that sells to agencies. Buyers and
sellers are served by separate storefronts: `homes.` for private sellers and `<agency>.` for each
agency. Nothing shows all listings, all agents or all ways to sell in one place.

The site stays on soldsolo.com.au until every change in the 30-day plan is done, then moves to
soldly.com.au (after the plan).

## The 30-day plan (agreed 13 December 2026)

| Week | Sprint | What |
| --- | --- | --- |
| 1 | 29 | Main site, partner wording, SRE card in Integrations, beta fixes |
| 2 | 30 | Website tiers and per-agent prices, private-selling switch, paid change requests and add-ons, drag-and-drop builder with AI draft and review |
| 3 | 31 | SRE automation: feed by package, SRE packages ordered from the listing, default package, automatic SRE accounts, profiles to SRE, seller recharge, automatic price switching, two-way sync |
| 4 | 32 | SRE statement and reconciliation, REA and Domain central-account approval, RealEstateGeelong.com.au pilot |

## Owner decisions that shape this sprint

- Soldly and SRE are separate businesses. Soldly never presents SRE as its own product; it says
  "Soldly is a marketing and listing partner of socialrealestate.ai" where the relationship
  matters (footer, pricing, privacy policy, collection notice).
- Each business bills its own customers (REA-style for SRE, settled in Sprint 31).
- Discounts and prices are set by Wes in the admin area, never in code.
- Agencies using the central REA and Domain accounts sign their own written agreement with the
  portal first (Sprint 32).

## Sub-sprints

Each sub-sprint: what the market leaders do, where they fall short, and what we build so it is
the easiest for everyone (buyers, sellers, agents, agencies, the super admin).

### 29.1 Every home in one search: Buy, Rent, Sold and the property page

**Market leaders**

| Who | What they do | Where they fall short |
| --- | --- | --- |
| realestate.com.au, Domain | National search, map, filters, saved searches and alerts. | Private sellers can't list without an agency; alerts on some searches are daily. |
| Agency websites (Rex, VaultRE, AgentBox partners) | Only the agency's own stock. | A buyer must visit many sites. |
| Homely | Fast alerts. | No private-sale path. |

**Gap:** a buyer can't see agency listings and private-seller listings together on one
independent site.

**What we build**

- `/buy`, `/rent`, `/sold`: all public listings from active storefronts (agencies and private
  sellers), with the filters buyers use most (suburb, price, beds, baths, parking, property type,
  private or agency), list and map views, sort, and paging.
- An agency can switch "Show our listings on the Soldly main site" off in Storefront settings
  (on by default); private sellers' listings always show.
- Each result says who listed it ("Listed by Harbour Realty" or "Private seller") and opens the
  listing's own page on its storefront (agency site or SoldSolo Homes). Decision made while
  building: one page per listing keeps every feature (inspections, offers, buyer assistant,
  translations) working unchanged, keeps one address for search engines, and gives the agency the
  visit. An enquiry made after arriving from the main site is recorded as source "SoldSolo",
  detail "Main site search", so agencies can see what the main site brings them.
- Filter "Sold by": anyone, private sellers or agencies (Buy and Sold).
- Saved searches and alerts across all homes move to 29.2 with the home page (today's alerts
  belong to one storefront).

**Easiest for everyone:** buyers search once; sellers and agents get more buyers without doing
anything; enquiries land where they already work.

### 29.2 The front door: home page, navigation and footer

Fix after release: each deploy used to publish the agency landing page as the website builder home
page (Sprint 19.6), which hid the new home on the live site. The deploy step now takes that
untouched starter page off the site (kept as a draft); a page the owner changed is never touched.

Also: saved searches and alerts across every home on the main site.

**Market leaders**

| Who | What they do | Where they fall short |
| --- | --- | --- |
| realestate.com.au, Domain | Search box first (Buy, Rent, Sold), then "Sell" and "Find agents" in the menu. | Built for agents' leads: a seller who wants to sell privately is steered to agents. |
| Buymyplace | Private-seller brand: fixed-price packages, "list on REA and Domain until sold", 7-day support. | One path only (private). No agents, no search across other sellers' homes on its own site. |
| Mantis | Sells a private-sale portal to agencies; its own site is agency-facing (flat monthly plans). | No consumer front door: a seller starts from an agency's link. |
| OpenAgent, LocalAgentFinder | Agent comparison and free appraisal requests as the main action. | No listings, no private selling. |

**Gap:** nobody gives one front door that treats buying, renting, selling privately,
agent-assisted selling and selling with an agent as equal choices.

**What we build**

- New main-site home on the platform domain:
  - Search first: tabs **Buy, Rent, Sold**, one box for suburb, postcode or address.
  - "How do you want to sell?" with three equal cards: **Sell it yourself**, **With an agent's
    help** (agent-assisted), **With an agent** (full service). Each says who it suits, the price
    range (from admin) and one button.
  - Latest homes (aggregated, 29.2), agents near you (29.3), a price estimate box (existing),
    trust strip (Australian hosting, verified agents, partner line).
- Menu: Buy · Rent · Sold · Sell (three ways) · Find an agent · For agents (Websites, Pricing,
  Join). Mobile: one menu button, the search box stays on screen.
- Footer: sitemap links, "Soldly is a marketing and listing partner of socialrealestate.ai",
  legal entity and ABN (existing settings), privacy and terms.
- The current agency landing page moves to `/for-agents` (301 from any old link that pointed to
  its sections).
- Privacy policy and collection notice name socialrealestate.ai as a partner that receives
  listing details and agent profiles, and say what for.
- Content of every section editable in the website builder (existing section types plus new
  ones in 29.2 to 29.4), so Wes changes wording without a developer.
- Fix: the demo bar no longer says "Everything resets at …" when the nightly reset is off.

Built (29.2), with these details settled while building:
- Menu and footer links to pages from later sub-sprints (Find an agent, the Sell pages, Websites,
  Pricing, Join) appear by themselves once those pages exist (`MainSiteNav`), so no link leads
  nowhere while the sprint is under way. Until then the Sell cards open SoldSolo Homes.
- Saved searches: "Save this search" on Buy opens the home alerts on SoldSolo Homes, which already
  cover every home (agency and private).
- A home page published with the website builder still replaces the built-in one.
- Agency pages (`/for-agents`, demo, join) keep the agency menu and buttons; every other platform
  page uses the main-site menu with "Sell your home".

**Easiest for everyone:** one search box; three plain choices to sell; nothing hidden behind
sign-in; every page works on a phone first.

### 29.3 Find an agent: directory, profiles and appraisal requests

**Market leaders**

| Who | What they do | Where they fall short |
| --- | --- | --- |
| realestate.com.au Agent Search | Compare local agents by sales, days on market and reviews; request appraisals. | Agents pay for prominence; private selling isn't an option shown beside them. |
| OpenAgent, LocalAgentFinder | Compare agents; book free appraisals; details shared only when the owner chooses. | Referral fee charged to agents; no listings, no private-sale choice. |
| Domain | Agent profiles and advice to ask two or three agents for appraisals. | Same agent-lead focus. |

**Gap:** no directory that also tells the owner they can sell privately or with an agent's help,
and none that lets them request several appraisals in one go with clear consent.

**What we build**

- `/agents` and `/agencies`: search by suburb or name; filters (services offered: full service,
  agent-assisted, Get Help jobs; languages); each card shows photo, agency, suburbs, active and
  sold listings on Soldly, review score from Get Help jobs (existing).
- Agent profile `/agents/{slug}` and agency profile `/agencies/{slug}`: bio, listings, sold,
  reviews, services, and **Request an appraisal**.
- Appraisal requests (owner decision, 13 December 2026, three ways):
  1. **The owner picks up to three agents** (built in 29.3): tick them in the directory or start
     from a profile, then one form. Only those agents receive the owner's details; the consent
     wording says so and is recorded. Each becomes an appraisal lead in that agency's Pipeline,
     routed to the named agent ("Asked for by name"; if the agent is away, their cover agent).
  2. **"Match me with agents", first three to accept** (29.5).
  3. **Inside an agency** (29.6): an agency profile's "Ask for an appraisal" is routed by the
     agency's own lead rules, which already include round robin among agents working now (built
     in 29.3); 29.6 adds the agency's choice of first to claim or a named agent.
- Addresses: the directory is `/agents`, an agent's profile `/agent/{id}-{name}` (the agency
  storefronts already use `/agents/{name}` for agents' own pages), an agency `/agencies/{name}`.
- "Soldly agent" badge on profiles (the same label SRE shows, Sprint 31).
- Search engines: `/agents?place=<suburb>` pages are indexable with their own canonical address,
  and profiles carry RealEstateAgent structured data with ratings.

**Easiest for everyone:** owners compare and ask in one step; agents get the lead in the
pipeline they already use.

### 29.4 Suburb and address suggestions

Owner question (13 December 2026): should we connect an address finder so suburb search works
perfectly? Suburb search needs SoldSolo's own suburbs list, not a paid service; street addresses
are where Addressfinder (Platform, Integrations, Address lookup) helps.

- Every main-site suburb box (home, Buy, Rent, Sold, Find an agent, appraisal form) and storefront
  search suggests real suburbs as people type; picking one fills in "Manly NSW 2095".
- Searches read a picked suggestion as that exact suburb and postcode (`PlaceQuery`); typed names
  and postcodes still work.
- The appraisal form suggests full street addresses (Addressfinder when connected, otherwise
  suburbs and street parsing) and fills in the street and suburb boxes.
- Main-site addresses are `/suggest/suburbs` and `/suggest/addresses`: storefronts already use
  `/suburb-suggestions` and `/address-suggestions`, and one address can only have one route
  (the 29.3 lesson).

### 29.5 Match me with agents (first three to accept)

Built:
- On the appraisal form, picking nobody means "Match me with agents who cover my suburb". The
  suburb must be picked from the suggestions (so it is a real suburb); the consent wording
  (`main_appraisal_match`) says only the first three agents to accept get the owner's details.
- Every directory agent who covers the suburb (territory, homes there, or office) gets a place
  and an email with the suburb, type of home and timing only. If nobody covers it, the owner is
  told straight away and offered nearby suburbs or picking agents.
- Agents answer on **Appraisal requests** in their area (`/agent/appraisal-requests`): Accept or
  Decline. Accepting is locked so only three ever succeed; each accepted place becomes an
  appraisal lead in that agent's Pipeline ("Asked for by name") and the owner is emailed with
  the agent's name and agency. The fourth agent sees "taken". The owner's details appear only
  after accepting.
- Every 15 minutes: if nobody has accepted within 4 business hours (in the suburb's state), the
  owner is emailed once with a link to nearby agents; requests close after 7 days.
- Tables `appraisal_matches` and `appraisal_match_agents`. A request belongs to no agency until
  an agent accepts, so agencies never see each other's places.

### 29.6 How an agency shares requests sent to it

Built: a new card on the agency's Lead routing page (principals and others who manage the team
change it; everyone sees it), "Appraisal requests sent to the agency". It applies when an owner
asks the agency from its main-site profile without picking an agent; a request to a named agent
always goes to that agent.

- **By our lead rules** (default): listing agent, rules, territory, then in turn among agents
  working now (round robin), and on to the next agent if nobody replies in time.
- **First to claim:** every active agent and principal is emailed; the request waits on their
  Appraisal requests page (suburb and type only) with a Claim button; the first claim wins
  (locked) and it becomes their lead. If nobody claims within the agency's reply time (business
  hours), the lead rules place it (the 15-minute check).
- **Always to one agent:** a named member of the agency (if they leave, the lead rules apply).

Columns: `agencies.appraisal_sharing`, `agencies.appraisal_agent_id`, `pipeline_deals.claim_until`.

### 29.7 Ways to sell, websites for agents, pricing and joining

Built:
- `/sell`: the three ways side by side (what you do, what you get, what it costs, who it suits);
  the private price is the cheapest active package in admin.
- `/sell/privately`, `/sell/agent-assisted` (with the Get Help tasks from
  `config/marketplace.php`; agents set their own price per task), `/sell/with-an-agent` (Find an
  agent, or match me).
- `/websites`: the four website options described, today's agency plans, and "Register my
  interest" (a partner enquiry to the team) until Sprint 30 builds the tiers and prices.
- `/pricing`: Soldly's private-seller packages and agency plans from admin, GST included, with the
  partner line. `/join`: "I want to…" sends sellers, buyers, agents and agencies to the right place.
- Menu, footer and home page link to these by themselves (`MainSiteNav`).

### 29.8 socialrealestate.ai in Integrations

Built: a "socialrealestate.ai" card in a new **Partners** group of Platform, Integrations, with
steps, tips and four fields (SRE address, SoldSolo's client ID and secret on SRE, and the signing
secret for SRE's events; secrets encrypted and masked, like every card).

- **Test connection** (`SreTest`): signs in to SRE's partner API with client credentials; checks
  SRE has access to SoldSolo's listings (its API client from `soldly:sre:install`, which stays the
  way to create it because the secrets are shown once); reports listing updates delivered and
  failed in the past 24 hours, a paused webhook, and the last event SRE sent. Demo mode does not
  contact SRE and says so.
- **Alert** (`SreHealth::alertIfFailing`, hourly): super admins are emailed at most once a day
  while updates to SRE have been failing for an hour or the webhook is paused.
- The webhook address itself stays with the webhook (set at install), not on the card, so a
  change can't leave the two out of step.

### 29.9 Every Australian suburb, loaded by default

Owner request (13 December 2026): load all Australian suburbs by default (about 15,000 to
20,000) so everyone's search works; HQ can see the list; one Refresh button pulls it again.
Built next, ahead of 29.5, because suggestions and "match me" need real suburbs.

Built:
- Source: Matthew Proctor's Australian Postcodes CSV
  (`SOLDLY_SUBURBS_SOURCE_URL` to change it), which its author describes as public domain with no
  promise of accuracy; the admin page says so. Post office boxes and large mail receivers (LVR)
  are skipped: they have postcodes but are not suburbs. Checked against a copy of the list: 18,072
  suburbs, all with a map point, loaded in about 1.3 seconds.
- `SuburbList` downloads the CSV and loads it in batches of 500 (upsert on name, postcode and
  state; PostGIS points set in the same transaction). It adds and updates only: a suburb that
  homes, territories or alerts use is never removed. Two spellings with one web address
  ("St Kilda", "St. Kilda") keep the one already there.
- Deploy: `soldly:suburbs:refresh --if-short` loads the list when fewer than 5,000 suburbs are
  there; a failed download never stops a deploy. `soldly:suburbs:import <file>` still loads a
  local CSV.
- Admin, Platform, **Suburbs**: total and counts by state, the last refresh (when, worked or
  failed and why, new and updated), the source, a search by suburb or postcode and state, and
  **Refresh the list** for super admins (a background job, one at a time; support staff see the
  page only).
- The demo site may fetch the list (GET only).

### 29.10 Checks before the sprint is complete

Done:
- [x] Feature tests for every new page and form: search, opt-out, enquiry source, directory,
  profiles, appraisal requests (consent, three-agent limit), match me (first three, locking,
  owner emails, nobody-yet, closing), agency sharing (rules, claim, named), suggestions, suburb
  list, sell pages, SRE card and alert.
- [x] Accessibility: `axe-core` runs on the home page, Buy, Find an agent, the appraisal form,
  Sell, a way to sell, Pricing, Join and Websites (WCAG 2.0 to 2.2 A and AA rules that work
  without a browser; colour contrast needs a browser and is checked by eye with the design
  system's palette). Checked that axe catches problems (missing alt text and labels).
- [x] Search engines: the sitemap lists the main-site pages, every directory agent and agency;
  `llms.txt` and the site description describe the main site; agent profiles carry
  RealEstateAgent data; filtered searches are not indexed.
- [x] Speed: query budgets for Buy, Rent, Find an agent (with and without a suburb), Sell,
  Pricing and the agency page, on demo data plus 60 listings.
- Manual screenshots: the seller manual's screens are unchanged; the main site gets its own
  manual section when the site moves to Soldly (Sprint 32).
