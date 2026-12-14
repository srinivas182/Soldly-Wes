# Sprint 38: socialrealestate.ai auto-publish, per-plan switches, brand leftovers, prices plus GST

Owner instructions (14 Dec 2026):

- The platform exists to give socialrealestate.ai (SRE) listing feeds. Agencies can already push to
  SRE, but the website only mentioned realestate.com.au and Domain. Lead with "Auto-publish to
  socialrealestate.ai" in bold. Billing stays the same.
- HQ switches the AI copilot, CRM sync, project stock and the API on or off per plan.
- The developer API reference files follow the brand.
- All Soldly prices are shown without GST. HQ sets the GST percentage, and GST is collected on top.

| Sub-sprint | Branch | What |
| --- | --- | --- |
| 38.1 | `sprint-38.1-sre-autopublish` | SRE auto-publish first and bold on the website; on for new agencies; one-click card for existing ones |
| 38.2 | `sprint-38.2-plan-switches` | Per-plan switches for copilot, CRM sync, project stock and API, enforced and shown in the plan table |
| 38.3 | `sprint-38.3-api-docs-brand` | OpenAPI v1 and v2 files use the brand from `.env` |
| 38.4 | `sprint-38.4-plans-plus-gst` | Agency plans before GST; HQ sets the GST rate; Stripe adds GST; HQ moves existing subscribers |
| 38.5 | `sprint-38.5-mobile-comparison` | Owner report: the home page comparison and the /pricing plan table didn't fit a phone |
| 38.6 | `sprint-38.6-oneoffs-plus-gst` | Soldly's one-off prices (its own seller packages, templates, website requests, letterbox, credits, launches) before GST |

## Market check

| Who | Portal publishing | Where they fall short |
| --- | --- | --- |
| Mantis | realestate.com.au and Domain, through the agency's own portal contracts | No social or AI portal; feeds are opt-in per listing; no live status per portal |
| Rex, VaultRE, AgentBox | Bulk feeds to REA and Domain (and some smaller portals) | Feed setup is a support ticket; the agency pays every portal separately |
| Buymyplace | REA and Domain inside the private-seller package | Only on its own packages; no agency software |
| realestate.com.au, Domain | Their own portal only | One portal each |

**Parity:** one-click REA and Domain publishing with live status (built in Sprints 11 and 31).
**Additions:** SRE auto-publish is on by default for every new agency at no extra cost on its plan.
It comes first everywhere the portals are named. An existing agency switches it on with one
click, and its consent is recorded (the 31.3 rule: never switch it on without asking).

## 38.1 Auto-publish to socialrealestate.ai

- Website: the home hero has a bold line, "**Auto-publish to socialrealestate.ai**, plus
  realestate.com.au and Domain through your own accounts or ours". The live mock shows the SRE row
  first. The first "Why" card, the comparison row, the plan card line (a migration swaps only the
  37.2 wording, so HQ edits stay), the feature catalogue (sprint 38, top item) and the
  /for-agencies and /for-agents badges all lead with it. `Rich` bolds the portal names.
- Sign-up: a ticked box, "Auto-publish my listings to socialrealestate.ai". It is switched on
  through `AgencyBilling::setSreFeed`, which writes the `subscription.sre_feed_on` audit, and only
  while the feed costs nothing on the chosen plan, so sign-up never adds a charge.
- New agency packages: socialrealestate.ai is ticked first in the channel list
  (`PackageRules::CHANNELS` order: sre, rea, domain, website).
- Existing agencies: the principal's dashboard shows "Auto-publish to socialrealestate.ai" with one
  button, which calls the existing Billing feed switch. The card hides once the feed is on, for
  non-principals, and on plans where HQ has priced the feed.
- No billing changes. Soldly's own seller packages and the "Sell it yourself" page are unchanged
  (they show the channels their packages really use).

## 38.2 Per-plan switches

- Adds `copilot`, `crm_sync`, `project_stock` and `api` to the per-plan switches HQ sets in Admin →
  Pricing (settings key `agent_tools.off_by_plan`).
- Each is enforced where the feature is used, with the message "Not on your plan" and a link to
  Billing. The plan table on /pricing shows a row for each, from the same switches.

## 38.3 Developer API reference files

- `public/developers/openapi-v1.yaml` and `openapi-v2.yaml` are served through the app with the
  brand name and domain from `.env`. Header names (`Soldly-Signature` and so on) stay unchanged.

## 38.4 Agency plans plus GST

Market check: Rex, VaultRE, AgentBox and Mantis all quote subscriptions before GST ("+ GST"), the
norm for Australian business software. Soldly matches that and adds what they don't do: the
calculator shows subtotal, GST and total, and HQ changes the rate in one place.

- `Gst` reads the rate from Admin → Pricing → GST (setting `billing.gst_percent`, default 10%). No
  GST is added while `SOLDLY_GST_REGISTERED` is false. `Gst::add` and `Gst::on` add GST to a price,
  and `Gst::includedIn` works the GST out of an amount paid, at any rate.
- Plan, per-agent and SRE feed prices are stored before GST. `StripePlanSync` sends Stripe the price
  plus GST (still "inclusive" on Stripe, so each invoice line is exact), records `gst_percent` in
  the price metadata, and makes new prices when the rate changes. Archived prices are still
  recognised from their metadata, so webhooks for subscribers not yet moved keep their items.
- `PlanPricing::quote` returns the subtotal, GST and total. The calculator, plan cards, home, join,
  pricing and billing pages show "+ GST" and the GST line. MRR in Admin stays before GST.
- Existing subscribers: `agency_subscriptions.gst_percent` (null for the old prices). Admin →
  Pricing lists them, and "Move existing subscriptions" swaps each Stripe item to the current
  price with `proration_behavior: none`, so nothing is charged now and the next bill is the new
  price. The principals are emailed the new amount (`PricesNowPlusGst`), and the move is audited.
  Until then their billing page shows their current price, including GST.

## 38.5 Comparison tables on phones

- Home "Why agencies choose": on phones each feature is a card with our answer first and the typical
  software's beside it; the table stays from the sm breakpoint up.
- /pricing "What each plan includes": no minimum width, so the three plan columns fit 390px without
  scrolling sideways.
- Checked at 390px wide for anything wider than the screen: home, pricing, sell it yourself,
  features, for agencies, for agents, move, join, developers, help.

## 38.6 One-off prices plus GST

- Soldly's own seller packages ("Sell it yourself"), templates, website requests, letterbox drops,
  listing credits and portal launch fees are shown before GST, and GST is added to the order.
- Prices agencies set on their own packages, proposals, authorities and services are theirs, and
  are not changed.

## Verification

Each item has a test: `SreAutoPublishTest`, plan switch tests, OpenAPI brand test and GST tests.
`FeatureCatalogueTest` checks the catalogue against these documents.
