# Soldly backlog: Sprints 1–15

Two-week sprints after Sprint 0 (foundations). Each sprint starts with its own detailed
specification in `docs/sprints/`, including what the market leaders do, where they fall short
and what Soldly adds, approved before building. Durations and scope are refined at each sprint
review.

## Phase 1: Seller MVP (Sprints 1–6, then a one-week release)

| Sprint | Goal | Main deliverables | Beats the leaders by |
| --- | --- | --- | --- |
| 1 | Public site and seller start | Landing page (mockup 01), seller sign-up, free price estimate with suburb lookup, matched-buyer teaser, public SEO basics | Value before payment; Mantis and Buymyplace ask for money first |
| 2 | Packages, payments and approvals | Seller packages and add-ons, Stripe checkout and GST invoices, super admin approval queue with AI pre-check, agency onboarding, agency subscription plans (priced against Mantis), agency-run private sale (agency's own seller packages and prices, seller sign-up links, Stripe Connect payouts to the agency, agency approval of its sellers' listings) | Guided setup instead of warning banners |
| 3 | AI Listing Studio I | One smart listing form for every category, photo and floor plan upload, AI headline and description, Listing Score | One form, not seven menus; agent-quality copy for private sellers |
| 4 | AI Listing Studio II and storefronts | Photo coaching and quality checks, templates v1 (listing page, brochure, social image), public listing pages, agency storefront v1 | Marketing pieces generated automatically, in the agency's brand |
| 5 | Portal publishing and switching | REAXML exporter, realestate.com.au upload, Domain API, per-portal validation, live status per portal, portal enquiries in, "Switch to Soldly" import tool | Real-time sync with plain-English errors; switching in a day |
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
| 13 | Feed API and connectors | Listings Feed API (OAuth 2.0, change feed, webhooks), developer portal, scheduled XML feed, website widget and WordPress plugin, more portal connectors | An open platform partners can pull from |
| 14 | CRM sync and agent tools | Two-way CRM sync (Rex, VaultRE, AgentBox), AI agent copilot, agent back office (mockup 04) | No double entry; more selling time |
| 15 | Mobile and platform insights | iOS and Android apps (React Native), super admin analytics and revenue (mockup 07), trust and safety tools | Everything on the phone; full platform visibility |
| Release | Phase 3 launch | Hardening, app store releases, UAT | |

## Phase 4: Scale (ongoing)

Learned matching from real outcomes, white-label licensing to other operators, rentals and
property management, New Zealand and other markets.
