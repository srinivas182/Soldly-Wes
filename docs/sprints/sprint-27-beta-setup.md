# Sprint 27: setting up the end-to-end beta

The team wants to test SoldSolo end to end on the live site (soldsolo.com.au) with real emails and
test payments, before agencies and sellers are invited. Each sub-sprint is one PR.

## 27.1 A beta test agency with an account for every role

**Problem.** Every role has to be tested together: SoldSolo staff, an agency (principal, admin, two
agents, an assistant), private sellers on SoldSolo Homes and on an agency storefront, and buyers.
Today each account has to be made by hand through sign-up forms, the agency then waits for its
licence check, and its free trial ends after 14 days, part-way through the beta. `soldly:launch:check`
also says nothing about SMS, although buyers can't make an offer without a texted code.

**Market leaders.** Rex, VaultRE and AgentBox give new agencies a training copy with sample users
for each role. Mantis and Buymyplace test with staff accounts on the live site. Stripe's test mode
is the standard way to test payments. None of them check SMS or AI settings before a launch.

**What we build.**
- `php artisan soldly:beta:team <team inbox>` creates (or, run again, refreshes) one test agency,
  "Beta Test Realty", made through the normal agency sign-up, then approved as SoldSolo would:
  active, licence checked, a free trial for the beta (90 days by default, `--trial-days`).
- Accounts, each with a "+role" alias of the team inbox so every email lands in one place (Gmail and
  Google Workspace deliver plus addresses), or a real address per role with `--as=role:email`:
  SoldSolo support staff; agency principal, admin, two agents and an assistant; a private seller on
  SoldSolo Homes; a seller on the agency's storefront; two buyers. Emails are marked confirmed.
- Nobody gets a password from the command. It prints a one-time set-password link for each account
  (60 minutes; run it again for fresh links), or emails each person their link with `--send`.
- It never changes an existing super admin, and it refuses an account that is already SoldSolo
  staff for a non-staff role.
- `soldly:launch:check` adds: text messages (Twilio) set up, needed for offer and inspection codes;
  AI (Amazon Bedrock) set up, optional, with a note that the AI writer and buyer assistant are off
  without it.

**Tests.** `BetaTeamTest`, `LaunchCheckTest`.

## 27.2 Testing on the demo site: one password, no nightly wipe

**Problem.** The team wants to test now, on the demo site as it is, without the full beta set-up.
Two things get in the way: the demo rebuilds itself at 3am Sydney time, wiping the test agency and
its accounts, and demo emails are only shown on "Messages sent", so set-password links have to be
handed out by hand every day.

**Market leaders.** Rex's and VaultRE's training sites keep data until it is reset on request, and
share one known login per role for training.

**What we build.**
- `SOLDLY_DEMO_NIGHTLY_RESET=false` pauses the 3am rebuild while the team tests. It is on by default.
- `soldly:beta:team <inbox> --password=...` gives every test account the same password, on the demo
  site only (refused when demo mode is off; at least 8 characters). The password is never printed.
- Two-step login on the demo site keeps using the fixed test code (`SOLDLY_TEST_TWO_FACTOR_CODE`).

**Tests.** `BetaTeamTest`.

## 27.3 A quiet scrollbar in the side menu

**Problem.** In every back-office area (agency, agent, seller, buyer, admin), a menu taller than the
screen showed the browser's default white scrollbar, with arrow buttons, on the dark green menu
(reported by Srini on 12 December from the agency dashboard on Windows).

**Market leaders.** Mantis, Rex, VaultRE and Domain's agent tools use a thin scrollbar in the menu's
own colours, or show it only while the pointer is over the menu.

**What we build.** A `scrollbar-menu` style on the side menu: a thin, rounded, translucent thumb
with no track or arrow buttons, a little brighter on hover, in Chrome, Edge, Safari and Firefox.
Keyboard and mouse scrolling are unchanged.

**Tests.** vitest for the back-office shell; checked by eye in the built page.
