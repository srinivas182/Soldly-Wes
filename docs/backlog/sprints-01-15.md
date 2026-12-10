# Soldly backlog: Sprints 1–15

Two-week sprints after Sprint 0 (foundations). Each sprint starts with its own detailed
specification in `docs/sprints/`, including what the market leaders do, where they fall short
and what Soldly adds, approved before building. Durations and scope are refined at each sprint
review.

## Phase 1: Seller MVP (Sprints 1–6, then a one-week release)

| Sprint | Goal | Main deliverables | Beats the leaders by |
| --- | --- | --- | --- |
| 1 | Public site and seller start | Agency landing site on soldly.com.au (mockup 08) with agency plans, storefront engine with host routing, Soldly's own storefront (mockup 01), seller sign-up, free price estimate with suburb lookup, matched-buyer count and buyer alerts, SEO and AEO for both front doors | Value before payment; Mantis and Buymyplace ask for money first |
| 2 | Packages, payments and approvals | Seller packages and add-ons, Stripe checkout and GST invoices, super admin approval queue with AI pre-check, agency onboarding, agency subscription plans (priced against Mantis), agency-run private sale (agency's own seller packages and prices, seller sign-up links, Stripe Connect payouts to the agency, agency approval of its sellers' listings) | Guided setup instead of warning banners |
| 3 | AI Listing Studio I | One smart listing form for every category, photo and floor plan upload, AI headline and description, Listing Score | One form, not seven menus; agent-quality copy for private sellers |
| 4 | AI Listing Studio II and storefronts | Photo coaching and quality checks, templates v1 (listing page, brochure, social image), public listing pages, agency storefront v1 | Marketing pieces generated automatically, in the agency's brand |
| 5 | Portal publishing, private API and switching | REAXML exporter; realestate.com.au upload and Domain Listings API with enquiries back in; Homely, Allhomes, realestateview.com.au and REIWA connectors; REAXML feed address for any other portal; per-portal validation and live status; agency Portals page (connect after subscribing: realestate.com.au agency ID, Domain approval); **private Listings API v1**: partners pull listings and a change feed with private keys (OAuth 2.0 client credentials), push webhooks that POST every new listing, change and sale within seconds (signed, retried, replayable), each partner approved by the agency with per-partner scopes, delivery log and one-click off; "Switch to Soldly" import tool | Real-time sync with plain-English errors; an API that pushes as well as pulls, controlled by the agency; switching in a day |
| 6 | Enquiries and inspections | Unified inbox (email, SMS, WhatsApp), AI buyer assistant v1, inspection booking and QR check-in, seller dashboard v1 (mockup 06), agency action dashboard v1 (mockup 03) | No missed buyers; dashboards of actions, not empty widgets |
| Release | Go live | Hardening, load and security testing, UAT with Wes, production launch | |

## Phase 2: Close the sale (Sprints 7–10)

| Sprint | Goal | Main deliverables | Beats the leaders by |
| --- | --- | --- | --- |
| 7 | Offers | Digital offers room (submit, compare, counter, best-and-final), buyer ID verification, finance pre-approval badge | Online offers for private sellers, not only agents |
| 8 | Compliance and settlement | State compliance wizard, document vault with tracked sharing, conveyancer hand-off, e-sign, sale journey tracker, net proceeds calculator | Legal confidence in every state |
| 9 | Buyers and matching | Buyer accounts, saved searches, instant alerts, matching v1 (rules + scoring), buyer dashboard (mockup 05), buyer-wanted briefs | Sellers see real demand; buyers see homes first |
| 10 | Get Help marketplace | Agency shortlist (top 3 with prices), task booking and payments (Stripe Connect), auto-dispatch for urgent jobs, reviews, scorecards | Paid work for agents; fair, transparent ranking |

## Phase 3: Agency network and apps (Sprints 11–15, then a one-week release)

| Sprint | Goal | Main deliverables | Beats the leaders by |
| --- | --- | --- | --- |
| 11 | Agency suite | Team and lead routing, pipeline, proposals and online listing authority, automatic vendor reports | Converts private sellers into agency clients |
| 12 | Brand and marketing | Brand kits, template marketplace, own-domain storefronts, just-listed / just-sold campaigns | Agency brand on every asset, automatically |
| 13 | Developer platform and more connectors | Developer portal (self-serve partner sign-up, keys, sandbox, docs, webhook tester), Listings API v2 (enquiries, inspections, sold data), scheduled XML feed, website widget and WordPress plugin, Listing Loop (pre-market and off-market) and Juwai (overseas buyers) connectors | An open platform partners can build on |
| 14 | CRM sync and agent tools | Two-way CRM sync (MRI Eagle, Rex, VaultRE, AgentBox; Eagle needs an MRI partner agreement), AI agent copilot, agent back office (mockup 04) | No double entry; more selling time |
| 15 | Mobile and platform insights | iOS and Android apps (React Native), super admin analytics and revenue (mockup 07), trust and safety tools | Everything on the phone; full platform visibility |
| Release | Phase 3 launch | Hardening, app store releases, UAT | |

## Sell faster and trust (Sprints 16–17)

Owner decision on 10 December 2026: build these two sprints next; spec in
`docs/sprints/sprint-16-17-sell-faster-and-trust.md`. Sprint 15's trust and safety work moves to 17.4.

| Sprint | Goal | Main deliverables | Beats the leaders by |
| --- | --- | --- | --- |
| 16 | Sell faster | Price and speed coach, AI phone line per listing, Soldly in ChatGPT and Claude (MCP), automatic reels and 3D tours | Weekly coaching on a live private sale; buyers reach the seller 24/7 without exposing their number |
| 17 | Prove it and stay safe | Contract bundle at checkout, verified results and reviews, rentals and leasing with PropertyMe/Console hand-off, scam and fake-buyer protection | Verified numbers instead of claims; protection private sellers don't get elsewhere |

Owner decision on 10 December 2026: add Sprint 18, agent networks, after Sprints 16 and 17
(`docs/sprints/sprint-18-agent-networks.md`), modelled on Oxbridge Global Real Estate's network on
MantisProperty.

| Sprint | Goal | Main deliverables | Beats the leaders by |
| --- | --- | --- | --- |
| 18 | Agent networks | Independent agents with their own billing, a website for every agent, referrals and revenue share, shared project stock, international reach, network admin | A modern cloud-brokerage platform that also serves private sellers |

## Phase 4: Scale (ongoing)

Learned matching from real outcomes, white-label licensing to other operators, rentals and
property management, New Zealand and other markets.

Later connectors, when those listing types arrive: realcommercial.com.au and
commercialrealestate.com.au (commercial), rent.com.au (rentals).

Owner decisions on 8 December 2026: the private Listings API (pull and push) moved from
Sprint 13 to Sprint 5; Homely, Allhomes, realestateview.com.au, REIWA, Listing Loop, Juwai and
MRI Eagle added.

Owner decision on 9 December 2026: build Sprints 11 to 14, then hardening and a beta launch for
Wes to review. Sprint 15 (mobile apps, super admin analytics and revenue, trust and safety tools)
follows that review.
