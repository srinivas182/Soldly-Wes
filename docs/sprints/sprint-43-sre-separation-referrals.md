# Sprint 43: Soldly and socialrealestate.ai as two separate partner businesses, plus referrals both ways

Status: approved by the owner on 15 Dec 2026.

Owner's direction (Wes, 15 Dec): Soldly and socialrealestate.ai (SRE) must look like two totally separate businesses
that partner with each other. Publishing to SRE stays the core purpose and stays highlighted, in bold, everywhere.
SRE users should promote Soldly and Soldly users should promote SRE (one-level referral programme from Sprint 40).

Sub-sprints: 43.1 partner presentation and naming · 43.2 the referral API for SRE (SRE members promote Soldly) ·
43.3 referrals from Soldly to SRE · 43.4 checks and the website.

## What the leaders do

| Who | Strength | Weakness |
| --- | --- | --- |
| Mantis + CampaignAgent | Clear partner integration: each brand keeps its own name, terms and payments | The partner is buried in settings; agents rarely see what it adds |
| REA / Domain + CRMs (Rex, VaultRE, AgentBox) | Portals shown by their own name and logo inside the CRM | Portal status and costs are hard to see; no shared referral benefit |
| SaaS partner programmes (Xero, HubSpot, PartnerStack-based) | A partner gets a link, a dashboard of clicks, sign-ups and commission, and automatic payouts | The partner must sign up and log into yet another portal to see it |

Our approach: each business is clearly its own (name, logo, legal entity, support, invoices), the partnership is
visible and positive ("Soldly is socialrealestate.ai's listing partner"), and referrals work from inside each
product without a second login.

## 43.1 Partner presentation and naming

- **One source for SRE's details**, set by HQ (Admin → Integrations → socialrealestate.ai): website, logo, legal name,
  ABN and support email, shared with every page. The name stays "socialrealestate.ai" (it is SRE's own brand and
  domain). Unsafe links (not https) and invalid emails are never shown.
- **A partner badge** wherever SRE appears: SRE's own logo and name with "Partner", linking to SRE's site. Soldly
  never restyles SRE's logo in Soldly colours.
- **Legal clarity**: footer line on public pages and on invoices: "socialrealestate.ai is run by <SRE legal name>,
  a separate business. Soldly is its listing partner." Privacy policy and consent screens describe sharing with SRE
  as sharing with a separate company (APP 6), naming what is shared. Terms say each business is responsible for
  its own services.
- **Money is separate**: SRE charges appear only on SRE's own invoices. On a Soldly private-seller package that
  includes SRE, the invoice says "Includes publishing to socialrealestate.ai (paid by Soldly)" rather than an SRE
  charge. (Automatic SRE billing to agencies is Sprint 48.)
- **Support is separate**: questions about an SRE account, plan or SRE invoice point to SRE's support; Ask Soldly
  answers "socialrealestate.ai is a separate partner business" and gives SRE's contact.
- **Emails**: Soldly never writes as SRE. Emails about SRE say "from Soldly about your socialrealestate.ai listing".
- **Copy sweep**: every page that mentions SRE (about 25 pages) reviewed for wording that implies one business
  ("our portal", "Soldly's socialrealestate.ai"); the bold "Publishes to socialrealestate.ai" highlight stays.

## 43.2 The referral API for SRE: SRE members promote Soldly

SRE shows each of its members a "Refer Soldly" panel in SRE's own dashboard, powered by Soldly's partner API.
SRE members never need a Soldly login.

- `POST /api/v1/partners/sre/referrers` (SRE's API client, scope `referrers`): SRE account id, name, email, and the
  member's consent (time and wording version). Creates or returns the member's Soldly partner record with their
  link (`/r/{code}`) and code. Same partner rules as Sprint 40: one level, HQ sets the rate for "SRE members"
  (new partner type, next to agency, agent and outside partners), commission for the life of the subscription by
  default, first link or code used wins.
- `GET /api/v1/partners/sre/referrers/{account_id}`: clicks, leads, trials, paying agencies, commission earned, pending and paid,
  by month.
- `POST /api/v1/partners/sre/referrers/{account_id}/payout-setup`: a one-time Stripe link where the member adds their bank
  details for payouts (Stripe Connect Express, as Soldly partners already use). The member's bank details never pass
  through SRE or Soldly's servers.
- Webhooks to SRE (existing signed format): `referral.lead`, `referral.trial_started`, `referral.converted`,
  `commission.earned`, `commission.paid`, so SRE can notify its member. They never carry the referred person's name
  or email. An ABN is needed before a payout (as for every partner).
- HQ sees SRE-sourced partners as their own group on the Partners page and can pause the whole group.
- Abuse checks as for all partners: no self-referral, one partner per agency, refunds reverse commission.

## 43.3 Referrals from Soldly to SRE

- Agencies and agents on Soldly who are not SRE members see "Join socialrealestate.ai" (on the SRE panel and the
  Integrations card) with a link that carries Soldly's referral reference.
- SRE reports each payment a referred member makes as a `referral.paid` event (account, referrer code, plan, amount
  before GST, paid time; refunds negative). Each event is recorded once. The monthly SRE statement shows
  "socialrealestate.ai memberships from people we referred" and adds them to what Soldly's referral fee is worked
  out on, at the rate HQ already sets ("Referral fee from SRE").
- How SRE rewards the people who joined through Soldly is SRE's own decision; Soldly does not track or pay it.

## 43.4 Checks and the website

- Tests: no hard-coded SRE name in pages or emails; partner badge on every SRE mention; API scopes, consent,
  first-link-wins, commission and reversal; webhooks signed and retried; payout link created only for the member.
- The partner API contract in `docs/integrations/socialrealestate-ai.md` gets the new section for the SRE team.
- FeatureCatalogue: "Refer and earn, from Soldly or socialrealestate.ai" and the partner wording.

## Owner decisions (15 Dec 2026)

1. Payouts to SRE members (commission on Soldly subscriptions from agencies they refer): paid directly by Soldly to
   each member's bank through Stripe, like every other Soldly partner. Soldly runs its payouts independently;
   socialrealestate.ai runs its own.
2. Commission rate: the same for all partner types (agency, agent, outside partner, SRE member).
3. Rewards for referring people to SRE: SRE's decision, not tracked by Soldly.
4. SRE's legal name, ABN, support email and logo: HQ sets them later in Integrations; sensible defaults until then.

Risk note: no changes to listing feeds, payments or sign-in during 18–19 Dec (Real Estate Geelong go-live). 43.1 is
wording and presentation; the API parts (43.2, 43.3) go live after 19 Dec.
