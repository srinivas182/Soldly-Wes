# Sprint 40: Referral partners

Owner request (15 Dec 2026): a referral programme so socialrealestate.ai (SRE) users promote Soldly
and Soldly users join SRE, "one feeds the other". The fee is paid from each monthly fee, not only
up front. Soldly is the feeder that opens new markets before SRE launches in them.

Owner decisions (15 Dec 2026, 02:17):

1. One level only. HQ sets the rate.
2. Commission for the life of the referred agency's subscription by default. HQ can change the term
   later; existing referrals keep the terms they started on and new ones get the new terms.
3. Everyone can be a partner. Every agency and agent is one by default; anyone else can join.
4. HQ configures payouts; runs are generated and partners notified automatically.
5. Agencies earn commission too; HQ sets each rate (agency, agent, outside partner).
6. Videos for the Academy (Sprint 41) start as YouTube or Vimeo links.
7. Simulator sessions use 1 AI credit (Sprint 41).
8. Courses are HQ's; HQ can let an agency add its own for its agents (Sprint 41).

Leaderboards: HQ sees the full leaderboard. A principal sees their own agents only. There is no
public leaderboard; HQ can switch on an agent-level one later.

| Sub-sprint | Branch | What |
| --- | --- | --- |
| 40.1 | `sprint-40.1-partner-links` | Every agency and agent a partner; link, code, QR; clicks, leads, trials, attribution on sign-up |
| 40.2 | `sprint-40.2-partner-commission` | Commission from each paid monthly fee, terms kept per referral, refunds reversed |
| 40.3 | `sprint-40.3-partner-payouts` | HQ payout settings; runs generated, approved or automatic, paid by Stripe or bank file; statements |
| 40.4 | `sprint-40.4-partner-dashboards` | Partner KPIs and wallet; HQ partner management and leaderboard; outside partners; SRE cards |

## Market check

| Who | Programme | Where it falls short |
| --- | --- | --- |
| Mantis | No public partner programme | Growth by sales team only |
| Rex, VaultRE, AgentBox | Reseller or referral deals by arrangement | Not self-serve; no dashboard; usually one-off fees |
| Generic SaaS programmes (for example PartnerStack- or Rewardful-style) | Recurring commission, dashboards | A separate tool and login, a percentage of revenue to the tool, nothing about property or SRE |
| Real-estate franchise referral networks | Referral fees on settled sales | Only on sales, not on software; slow and paper-based |

**Parity:** a link and code, click and sign-up tracking, recurring commission, payouts and a dashboard.
**Additions:** every agency and agent is a partner without signing up; commission on every month
for life by default, with terms locked per referral; a wallet showing pending, available and paid;
statements that work as tax invoices; HQ funnel and leaderboard by agency; SRE cross-promotion.

## Rules

- Commission is a percentage of what the referred agency actually paid for its subscription that
  month, before GST, only after Stripe confirms payment. Refunds reverse it.
- One referrer per agency: the first link or code used, within the cookie window (90 days, HQ can
  change). No self-referral: an agency can't refer itself and an agent can't refer their own agency.
- Joining is free and nothing is paid for sign-ups alone, which keeps the programme clear of the
  pyramid-selling rules in the Australian Consumer Law. The partner terms are a draft until a
  lawyer reviews them.
- Partners give an ABN before their first payout (statements are recipient-created tax invoices
  where they are registered for GST).

## Data

- `partners`: kind (agency, agent, partner), the agency or user it belongs to, code, status, rate
  override, payout account (Stripe Express) or bank details (encrypted), ABN.
- `partner_clicks`: partner, visitor hash, landing page, day (one click per visitor per day).
- `partner_referrals`: partner, referred agency (null while a lead), lead name and email, source,
  rate and term in months (null = lifetime) locked at the start, lead, trial, converted, cancelled
  dates.
- `partner_commissions`: referral, Stripe invoice, base before GST, rate, amount, status (pending,
  available, paid, reversed), available date, payout.
- `partner_payouts`: partner, period, amount, method, status (ready, approved, paid, failed),
  statement number.

## 40.4 delivered: dashboards, HQ management, outside partners

- Admin → Partners now shows the funnel (clicks, leads, free trials, converted, active, earned, paid) for this
  month, the last 90 days or all time; the top-10 leaderboard; and every partner with filters by agency, kind and
  search. HQ can set a partner's own rate (applies to new referrals only) or pause them (paused links stop
  attributing). Changes are audited.
- Principals see their own agents' board on the agency partner page; agents see it only when HQ turns on
  "agent leaderboard". There is no public leaderboard.
- /partners is the public "Become a partner" page (with the SRE cross-promotion). Anyone can sign up; signed-in
  users can join with one click. Outside partners get their own "Referral partner" area at /partner with the same
  dashboard, payout details and statements.
