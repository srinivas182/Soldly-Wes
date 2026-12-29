# Sprint 70: Paid assisted leads and "Your agent"

Owner model, 29 Dec 2026: private selling stays with Soldly. A home owner who wants an expert asks for a local
agent; verified agencies nearby are told, and **the first agency to accept and pay HQ's fee gets the lead to
itself**. HQ sets the fee. The fee is credited if the seller can't be reached. The seller gets one free switch and
sees "Your agent" in their back office.

## Sub-sprints

| # | What | Status |
|---|---|---|
| 70.1 | Paid assisted leads: HQ's fee in Admin → Pricing, first to accept and pay, invoice, credit back, wording | This PR |
| 70.2 | "Your agent" in the seller's back office, one free switch, notifications both ways | |
| 70.4 | Stories and the retest pack | |

## Market check

| Leader | How seller leads work | Where it falls short |
|---|---|---|
| realestate.com.au (Agent Match / Seller leads) | Owners compare agents; agencies pay for profile placement and leads | The same owner goes to several agencies; agencies pay to compete for one seller |
| Domain (Agent Compare) | Owners shortlist up to three agents | Shared leads, no refund when an owner never answers |
| OpenAgent, LocalAgentFinder | Referral fee of a share of the commission when the home sells | Costly (often about 15% of commission or more), paid months later, hard to forecast |
| Mantis, Rex, VaultRE | No consumer side; agencies buy leads elsewhere | Nothing to match |
| Buymyplace | Private sellers only; no path to an agent | A seller who needs help is lost |

**What Soldly adds:** one agency per lead (exclusive, so no race to undercut), a fixed fee known before accepting
(no commission share), the fee on the agency's normal invoice, and a fair credit when the seller can't be reached,
after which the seller is offered to other agents so they still get help.

## 70.1 Paid assisted leads

**Built**
- HQ's lead fee in Admin → Pricing ("Assisted seller lead fee", before GST; default $99). Super admins only, with
  the password confirmed and an audit entry. $0 keeps the old rule: free leads, shared by the first three agents.
- With a fee, a request goes to one agency: the first agent to accept. The offer email and the Appraisal requests
  page say the fee before accepting ("Accept and pay $108.90"). Other agents see "taken by another agent".
- The fee (including GST) goes on the agency's next Stripe invoice. Without a card on file it waits and is billed
  daily once there is one, like portal launches.
- Within 14 days of accepting, the agent can ask for the fee back, saying how they tried to reach the owner. The
  request shows at the top of HQ → Private selling → Assisted sellers (and in "Needs you now" and the menu count),
  with the seller's phone and email so HQ can check. Super admins credit the fee (a credit line on the next
  invoice, or never billed if it hadn't been) or let it stand. Crediting offers the seller again to the other
  agencies' agents and tells them by email.
- The home owner's pages and emails say "the first to accept becomes your agent" when leads are paid.
- Wording updated to "accept and pay" across the home page carousel, the leads module, Features, the agency FAQ,
  the feature catalogue and the agency note on the old packages page.

**Not in this sub-sprint:** the seller's free switch and "Your agent" (70.2).

**Tests**
- `AssistedLeadFeesTest`: first to accept pays and gets the lead alone, the invoice line, the fee waiting for a card,
  asking for credit (validation, once only, own leads only), HQ crediting and reopening, HQ letting it stand,
  the fee setting and $0 keeping leads free.
- `AppraisalMatchTest` runs with leads free (the Sprint 29.5 rules).
- `appraisal-requests.test.tsx`, `assisted-sellers` in `private-sellers.test.tsx`.
