# Sprint 31: SRE and the portals

Status: spec for the owner's approval (13 December 2026). Plan: `sprint-30-32-plan.md`.

The sprint makes portal publishing a choice an agency can make in one step: through its own
realestate.com.au and Domain accounts, or through Soldly's. It also makes socialrealestate.ai (SRE)
follow what was bought: a package with SRE included turns the SRE feed on, and SRE costs show on the
seller's invoice.

## What we have today

- Portal connectors for realestate.com.au (REA), Domain, a REAXML feed and FTP, Juwai, ListingLoop
  and SRE (Sprints 5 and 28). Each agency connects its own portal accounts; private sellers on
  SoldSolo's storefront list through one "house" agency account set in the server config.
- Per-portal status for each listing (queued, sending, live, rejected) with the portal's reason.
- SRE: link an SRE account by sign-in, membership plans, member discounts, a health check, and
  SRE reporting a listing's status back through our API.
- Packages with SRE included (30.3), an agency "SRE feed" switch and price (30.1), channels per
  package (30.2).

**Gaps:** an agency can't choose to list through Soldly's accounts; there is no launch fee; the SRE
feed doesn't follow the package bought; SRE accounts are only linked, never created for the agent;
SRE costs aren't on the invoice; there is one health check for SRE only, not for every portal.

## Market leaders

| | How listings reach the portals | Where they fall short |
|---|---|---|
| **Mantis** | The agency's own REA and Domain accounts through its feed. Private sales run by the agency. | No way to list without your own portal subscriptions; nothing for SRE. |
| **Buymyplace** | Private sellers list on REA and Domain under Buymyplace's own agency account, "until sold", with upgrades bought for 30 or 45 days. | The listing shows Buymyplace, not a local agent; no agency or agent tools. |
| **Rex, VaultRE, AgentBox, MyDesktop** | Every CRM sends REAXML to the agency's own portal accounts and shows upload reports. | The agency must hold every subscription; REA charges a subscription plus a fee for each listing, by tier. No private-seller route. |
| **realestate.com.au / Domain** | Agencies subscribe, then pay per listing. Private individuals can't list directly; they use an approved listing provider. | Costly for small agencies and new agents; no shared route. |

What nobody does: let a small agency or a new agent publish to the big portals **without its own
subscriptions**, with its own details on the ad, and switch to its own accounts later without
re-listing.

## Our plan

### 31.1 Publish through Soldly's accounts, and the $99 launch fee

- On **Portals**, each agency chooses for REA and for Domain: **"Our own account"** (today's flow)
  or **"Through Soldly"**. The choice can change at any time; live listings move over without
  being taken down (we send the update under the new account, then withdraw the old one).
- Through Soldly: the listing goes out under Soldly's portal account. The ad shows **Soldly's
  branding with the agent's name, photo, phone and licence number**, and the agency's name and
  licence in the description (state rules on licensee details in ads). Enquiries come back to the
  agent's inbox as today.
- **Launch fee**: $99 (admin setting) charged once when a listing first goes live through Soldly's
  accounts. Refunded automatically if the portal refuses it and it never goes live. None for
  agencies on their own accounts. A plan can include free launches each month (admin setting).
- The fee is paid by card on file (Stripe) before sending; the agent sees the price before they
  press "Go live".
- Admin: the Soldly portal account details (encrypted), the fee, free launches per plan, and a list
  of launches and refunds.
- Private sellers keep going through Soldly's account (their package covers it; no launch fee).

### 31.2 SRE feed by the package bought, SRE packages from the listing

- A listing's SRE feed follows its package: a Soldly package with SRE included, or an agency
  package with the "sre" channel, turns SRE on for that listing. No package with SRE means no SRE.
- The agency's SRE feed switch (30.1) still works as the agency-wide default for listings without
  a package (agency-run sales).
- **SRE packages from the listing**: the agent sees SRE's packages (from SRE's API) on the
  listing's Portals tab, picks one and orders it. SRE invoices the agent directly (owner decision:
  Soldly never collects SRE's money from agents).
- A **default SRE package per agency**, used for every new listing unless changed.
- SRE's API isn't ready yet: we build against a stand-in with the agreed shape, switched by a
  setting, so the real API drops in without code changes.

### 31.3 Automatic SRE accounts, with consent

- When an agent first sends a listing to SRE and has no SRE account, they're asked once:
  "Create my socialrealestate.ai account with these details?" (name, email, phone, licence,
  photo). Nothing is sent to SRE without that yes (Privacy Act, APP 6).
- The agent's profile goes to SRE labelled **"Soldly agent"**, and stays in step when they change
  it. Agents can disconnect at any time; their SRE account stays theirs.
- Agency principals can invite all their agents at once; each agent still consents.

### 31.4 SRE costs on the seller's invoice; website price follows the SRE feed

- For a private seller's Soldly package with SRE included, the invoice shows the SRE part as its
  own line (what Soldly pays SRE), so the statement in 32.1 can add it up.
- For agency listings, SRE's orders show on the listing for information only (SRE bills the agent).
- When an agency turns its SRE feed off, or its SRE account lapses, the website price switches
  from the SRE-feed price to the standard price at the next billing date, with an email first.

### 31.5 Two-way sync and health alerts

- One **health page** for every portal: live, waiting, refused (with the portal's reason and a fix
  link), and the last successful send, per agency and for Soldly's own accounts.
- Changes made on SRE (price, status, sold) come back to the listing, with the newest change
  winning and an audit entry.
- Alerts: email the agency when a listing is refused or a portal stops answering; email Soldly's
  team when Soldly's own accounts fail. A daily check resends anything stuck.

## Rules this follows

- **Advertising rules:** every ad shows the licensee's name and licence number (state laws differ;
  legal wording check pending, as the owner noted).
- **Privacy Act (APP 6, APP 8):** SRE accounts are created only with the agent's consent; data
  shared is listed on the consent screen.
- **Australian Consumer Law:** the launch fee is shown before it's charged, and refunds are
  automatic when a portal refuses.
- **Portal terms:** listings under Soldly's account follow REA's and Domain's provider rules on
  branding; nothing is sent for a property without an agency or a private seller behind it.

## Decisions to confirm

1. Moving between "own account" and "Through Soldly" moves live listings without taking them down
   (recommended), rather than only applying to new listings.
2. A launch fee is charged once per listing per portal (REA and Domain each $99), or **once per
   listing for both** (recommended: once per listing, simpler for agents).
3. Refund of the launch fee only when the portal refuses and the listing never went live
   (recommended), not when the agent withdraws it later.
4. Until SRE's API is ready, SRE packages are shown from the stand-in in test and demo only; on the
   live site the SRE package picker is hidden until the real API is switched on.

## Order and size

| Sub-sprint | Depends on | Size |
|---|---|---|
| 31.1 Through Soldly's accounts and the launch fee | none | L |
| 31.2 SRE feed by package, SRE packages | 30.3 | M |
| 31.3 Automatic SRE accounts | 31.2 | M |
| 31.4 SRE costs on invoices, price switch | 31.2 | S |
| 31.5 Two-way sync and health | 31.1 to 31.4 | M |

## Owner decisions (13 December 2026)

All four recommendations agreed: live listings move over when switching; $99 once per listing for
realestate.com.au and Domain together; no refund needed because the fee is charged only when a
listing first goes live (a refused listing is never charged); the SRE package picker stays hidden
on the live site until SRE's real API is switched on.

## Built (31.1)

- Portals page: for realestate.com.au and Domain, "With our own account" or "Through Soldly's
  account". Soldly's account must be connected on the partner agency first.
- Through Soldly, listings go out under the partner agency's portal account; the ad's description
  ends with "Listed by {agent} of {agency}, licence {number}, {phone}, through Soldly." (REAXML and
  Domain). The pull feed for Soldly's account includes those listings.
- Switching moves live listings: each is sent under the new account and the old ad is withdrawn
  once the new one is live (`TakeDownOldAd`).
- Launch fee: `portal_launches`, one per listing, made when a listing first goes live through
  Soldly's account (`ChargePortalLaunch`). Free if the plan's `free_launches` for the month are not
  used up; otherwise a Stripe invoice item on the agency's next invoice, or "due" until a card is on
  file (billed daily at 03:10). The fee (`portals.launch_fee_cents`, $99) and free launches per plan
  are set on the admin Pricing page, with recent launches listed.
- Listings show the fee as a note before they first go live; the Portals page lists launches and
  free launches left this month.

## Built (31.2)

- `SreFeed`: a listing goes to socialrealestate.ai when its package includes SRE (Soldly's
  `includes_sre` or an agency package's "sre" channel). A package without SRE keeps it off and takes
  it down if it was there. No package: the agency's SRE feed switch or its SRE membership decides.
  Soldly-paid listings (a private seller's Soldly package with SRE) go without an SRE membership.
- Buying or changing a package re-checks SRE (`SreFeed::sync` from `ApplyPaidPackage`).
- SRE packages: `SrePackages` with an API driver (`GET /api/partner/v1/packages`,
  `POST /api/partner/v1/orders`) and a stand-in (`SRE_PACKAGES_DRIVER=stub`) for tests and demo.
  Agents and principals order from the listing studio's review step; orders are kept in `sre_orders`
  (SRE invoices the agent). On the live site the picker shows only once the admin ticks "Show SRE
  packages on listings" on the Pricing page.
- Default SRE package per agency (Portals page), ordered for the lead agent when a listing is first
  sent to SRE.

## Built (31.3)

- `SreAgentAccounts`: an agent's own SRE account, created only after they tick "I agree" on a screen
  listing exactly what is shared (name, email, mobile, licence, photo, agency). Labelled "Soldly
  agent"; `POST /api/partner/v1/accounts` (409 means an account already exists: connect it instead).
  Consent, the details shared and the time are kept on the membership.
- The listing studio asks the lead agent when a listing is going to SRE and nobody (agency or agent)
  has an account; anyone else sees who is being waited on. Agents also have
  `/agent/socialrealestate` (linked from the invite email) to create or disconnect.
- Profile changes (phone, photo, licence) go to SRE (`PATCH /api/partner/v1/accounts/{id}`) for
  accounts Soldly created. Disconnecting ends Soldly's link; the SRE account stays the agent's.
- Principals invite all agents without an account from Portals; each agent agrees for themselves.
- SRE can read the listings an agent with an account leads, and Soldly-paid SRE listings, through
  the partner API.

## Built (31.4)

- `SreCosts`: when a Soldly package includes SRE and the admin has set what Soldly pays SRE per
  package (Pricing, socialrealestate.ai card), the package's invoice shows that amount as its own
  line ("socialrealestate.ai FlexSale (included, paid to SRE by Soldly)", order item kind `sre`).
  The seller's total is unchanged. Applies to package credits and listing checkout.
- Agency listings: SRE orders show on the listing for information (31.2).
- SRE feed off: the feed and its price keep running to the next billing date, the principals get an
  email, and the billing page shows "Ending" with "Keep the feed on". With no paid period to finish
  it stops at once. An agency's SRE account lapsing does the same. A daily job (02:35) ends feeds
  whose date has passed and moves the subscription to the standard price.

## Built (31.5)

- `PortalHealth`: one page for every portal (agency: Portals > Portal health; Soldly team:
  `/admin/portal-health`): live, waiting (with anything waiting over 6 hours), refused with the
  portal's reason and a "Fix it" link to the listing, and the last good send. The team page also
  shows Soldly's own realestate.com.au and Domain accounts and their last error.
- Alerts: a refused listing emails the agency's principals and the lead agent (the seller for a
  private sale), at most once a day per listing and portal; refusals through Soldly's accounts also
  email the Soldly team. A portal that stops answering already emails the agency (Sprint 5).
- Daily at 05:10 anything queued over 6 hours, or sent with no answer for a day, is sent again.
- SRE `listing.updated` events bring price, status and sold price back to the listing; the newest
  change wins and each one is audited. Soldly-paid SRE listings are accepted too.

## Sprint 31 complete

31.1 to 31.5 merged. Waiting on outside parties: Soldly's own REA and Domain accounts connected on
the partner agency; SRE's packages, orders, accounts and `listing.updated` endpoints (built against
stand-ins; switch on in admin when live); the legal check of the ad wording through Soldly.
