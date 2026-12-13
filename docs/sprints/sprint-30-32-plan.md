# Sprints 30 to 32: plan after the owner's answers (13 December 2026)

Status: agreed with the owner (Srini, for Wes) on 13 December 2026. Each sub-sprint gets its own
spec section (market leaders, gaps, design) before it is built.

## Owner decisions (Wes, 13 December 2026)

- **REA and Domain.** An agency needs its own realestate.com.au account (about $400 a month) and
  Domain account (about $1,000 a year) only if it wants to publish directly. Otherwise it lists
  through **Soldly's accounts**, and the portal listing shows **Soldly's branding with the agent's
  details** (the portals block other companies' branding on Soldly's account). Portal fees are
  paid by the agency directly; Soldly only links. Legal check pending on the combined wording
  (state rules on licensee details in advertising).
- **Launch fee** for a listing through Soldly's accounts (recommended, owner agreed to set it in
  admin): **$99 per listing**, charged once when it first goes live, refunded if the portal
  refuses it; agencies with their own accounts pay none. Optional free launches in the top tier.
- **Billing.** SRE invoices agents directly; Soldly never collects SRE's money from agents. Soldly
  pays SRE only for private-seller packages bought from Soldly, which sellers pay upfront.
- **Packages and properties.** A seller buys a package for a named property and can use it
  themselves or **give it to any agent**. Agents can also buy a package upfront to launch a
  listing.
- **Soldly's packages** (recommended; prices set in admin): Essentials about $850, Plus about
  $1,450, Premium about $1,995, **SRE FlexSale included in every package**.
- **Agencies' own packages:** any price at or above a **minimum of $695** (admin setting) for any
  package that publishes to realestate.com.au, Domain or SRE; a free "our website only" listing is
  allowed.
- **Website pricing:** per agent by default; admin can set a tier to per agency with N agents
  included and a price per extra agent. Standard and SRE-feed prices per tier, set in admin.
- **Rentals:** the main site shows rentals from agencies **and private landlords**.
- **Brand:** when the site moves to soldly.com.au, the name changes from SoldSolo to Soldly.
- **SRE referral fee to Soldly:** not decided; an admin setting, off by default.
- **Real Estate Geelong:** MRI is used for listings and CRM only; Wes wants a basic site live by
  19 December 2026 so he can cancel MRI. Setup track, run alongside the sprints.

## Sub-sprints

### Sprint 30: websites, packages and pricing
- 30.1 Website tiers: standard and SRE-feed prices; per agent or per agency (N included plus per
  extra agent), set in admin.
- 30.2 Agency switch for private selling; minimum agency package price ($695).
- 30.3 Soldly's three packages with SRE FlexSale; package bought for a named property; give it to
  any agent; agents buy a package upfront.
- 30.4 Paid change requests (quoted and paid upfront); a finished change can be sold to other
  agents as an add-on.
- 30.5 Website builder: drag sections in from a library, edit on the page, undo.
- 30.6 AI draft and AI review of website pages (Bedrock, Sydney).
- 30.7 Page limits by tier, and ready-made templates per tier.
- 30.8 Rentals from private landlords ("Rent out privately").

### Sprint 31: SRE and the portals
- 31.1 Publish through Soldly's REA and Domain accounts (Soldly branding with the agent's details)
  or the agency's own; the $99 launch fee.
- 31.2 SRE feed set by the package bought; SRE packages listed and ordered from the listing
  (SRE's API); a default package per agency.
- 31.3 Automatic SRE accounts with consent; agent profiles to SRE labelled "Soldly agent".
- 31.4 SRE costs on the seller's advertising invoice; website price switches when the feed is
  off or the SRE account lapses.
- 31.5 Two-way sync and health alerts.

### Sprint 32: statement and the move to Soldly
- 32.1 SRE statement: what Soldly owes SRE for private sellers' packages; agencies' SRE orders for
  information; reconciliation against SRE's figures.
- 32.2 Linking agencies to Soldly's portal accounts, approved in admin.
- 32.3 Move to soldly.com.au and rename to Soldly, with redirects from soldsolo.com.au.
- 32.4 Full end-to-end test and launch check.

## Waiting on

- SRE's API (packages, orders, accounts, totals): built by the SRE team; Soldly's side is built
  against a stand-in until then.
- Whether REA and Domain have approved Soldly as a listing provider (decides when Geelong's
  listings reach the portals automatically).
- Geelong materials: MRI REAXML export, DNS access at TPP Wholesale, logo, team, licence number,
  company name and ABN, Brevo key.
