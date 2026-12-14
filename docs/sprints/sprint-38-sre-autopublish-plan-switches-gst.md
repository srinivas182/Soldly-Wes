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
| 38.4 | `sprint-38.4-prices-plus-gst` | Soldly prices ex-GST; HQ sets the GST rate; GST added at checkout, on Stripe and on invoices |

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

## 38.4 Prices plus GST

- Admin → Pricing has a GST rate (default 10%). It applies only while the business is registered for
  GST.
- The prices of Soldly's own products are stored and shown without GST, as "$50 + GST": agency plans,
  per-agent prices, the SRE feed, Soldly's own seller packages, templates, website add-ons and
  letterbox drops. Checkout, the price calculator, Stripe (exclusive tax) and invoices show the
  subtotal, the GST and the total.
- Existing subscribers move over at their next billing date, after an email. Prices that agencies
  set on their own seller packages are theirs and are not changed.

## Verification

Each item has a test: `SreAutoPublishTest`, plan switch tests, OpenAPI brand test and GST tests.
`FeatureCatalogueTest` checks the catalogue against these documents.
