# Sprint 70: Paid assisted leads and "Your agent"

Owner model, 29 Dec 2026: private selling stays with Soldly. A home owner who wants an expert asks for a local
agent; verified agencies nearby are told, and **the first agency to accept and pay HQ's fee gets the lead to
itself**. HQ sets the fee. The fee is credited if the seller can't be reached. The seller gets one free switch and
sees "Your agent" in their back office.

## Sub-sprints

| # | What | Status |
|---|---|---|
| 70.1 | Paid assisted leads: HQ's fee in Admin → Pricing, first to accept and pay, invoice, credit back, wording | Done |
| 70.2 | "Your agent" in the seller's back office, one free switch, notifications both ways | Done |
| 70.4 | Retest pack with ratings by segment (PDF for the MCS test team) | Done |
| 70.5 | Fixes found by the five end-to-end role stories | This PR |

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

## 70.2 "Your agent" and the free switch

**Market check.** realestate.com.au and Domain hand the owner's details to agents and step out: the owner has no
place to see who is helping them, and changing agent means starting again. OpenAgent offers a switch by phone
only. Agency CRMs (Mantis, Rex, VaultRE) have no owner-facing view at all.

**Built**
- "Your agent" at the top of the private seller's home: the agent's name and agency, Call and Email buttons, and
  "Not the right fit? Switch agent".
- While agents have the request: "We're finding you an agent in Manly", with when to expect an email.
- With no request yet: "Want an expert on your side?" with "Get a free price estimate" (the house site's
  estimate) and "Ask a local agent" (the main site's request form), so a seller can start either from their back
  office.
- One free switch: the seller can say what wasn't right (optional). The current agent is emailed that the owner
  chose someone else, and their agency's lead fee is credited (or never billed). The request is offered again to
  the other agencies' agents, who are emailed; the next agent to accept pays the fee as usual. After one switch
  the button is gone and the seller is pointed to us for help.
- Notifications both ways: the owner is emailed when an agent accepts (from 29.5, now worded for one agent); the
  agent is emailed when the owner switches; agents are emailed when a request is offered again.

**Tests**
- `YourAgentTest`: no agent, finding, connected with phone; the switch credits the fee, tells the agent, offers
  others; the next agent accepts and pays; a second switch is refused.
- `your-agent.test.tsx`.

## 70.4 Retest pack

A PDF for the MCS test team covering 69.1 to 70.2: what to test, logins (no super admin), step-by-step checks with
expected results and an ease-of-use score per item, ratings by segment, and the open questions for Wes (lead fee,
HQ portal agreements, the photo upload message, agents' CRM). Nothing in the product changes in this sub-sprint.

## 70.5 What the end-to-end role stories found

Five stories (private seller, buyer, agency principal, agent, solo agent) were run start to finish on a fresh demo,
clicking every button a tester would. Everything that stopped or confused a step is fixed here.

- Agency and agent website designs still offered "Sell privately, with our help" and private-sale packages (missed
  by 69.4). The cards, hero lines, FAQs and the Selling page's package table now talk about full service and helping
  owners who have started selling privately.
- A buyer who tapped Save was sent to "Start your free listing". Sign-up now shows "Create your free buyer account"
  with buyer points and buyer email wording (recorded as its own consent) when they come from a listing.
- The inspection booking and enquiry forms on a listing now fill in a signed-in buyer's name, email and phone.
- A solo agent's listing went to "Send for approval" with no Approvals page to approve it. Solo agents now see
  "Publish", and it goes live straight away.
- The buyer home card said "Ready to buy: 0 of 5" while the Ready to buy page counted 4. The card is now "Your buying
  checklist".
- The socialrealestate.ai panel said "0% off" when there is no discount; the saving now only shows when there is one.
- "1 offers so far" now reads "1 offer so far".
- The AI writer's headline buttons say "Use this headline: …" to screen readers, matching the visible "Use this".
- Demo data: Raj's 14 Ridge Street is now an HQ private sale (agencies don't sell private sales since 69.4), and
  today's demo open homes never fall at night after the 3am rebuild.

**Tests:** `StoryFindingsTest` (buyer sign-up wording, templates free of private-sale packages, solo publish),
`AreaAccessTest` (demo counts), `studio.test.tsx`.

## 70.6 Every customer finds their own start

The owner checked the live main site on 29 Dec 2026: How it works, Switch to Soldly, Pricing and Start free trial only
spoke to agencies, and the private seller pages were hidden because private selling defaulted to closed.

**Market check.** Mantis and Buymyplace each sell to one customer, so one sign-up button is enough for them. Rex,
VaultRE and AgentBox sell only to agencies and have no path for a licensed agent working alone. realestate.com.au and
Domain split agents and home owners across separate sites. Soldly serves agencies, solo agents and private sellers
from one site, so every "start" must ask who is signing up rather than assume an agency.

- **Private selling is on by default.** `SOLDLY_HQ_PRIVATE_SALES` now defaults to true, so the Private sellers tab,
  pages and home page section show unless HQ closes private selling on the Private selling desk (that switch still
  wins).
- **Start free trial asks who is signing up.** Every Start free trial button (header, footer, home page slides and
  closing call to action) goes to /join: an agency, a solo agent, selling my own home (local agents while private
  selling is closed), or buying a home. The agency and solo sign-ups each link to the other.
- **How it works has a tab per customer:** Agencies, Solo agents and Private sellers (while open), each with its own
  three steps and button. `?for=agents` and `?for=sellers` open a tab directly. The search description no longer
  mentions packages.
- **Switch to Soldly** says solo agents can move their data in too, with an agency and a solo agent trial button.

**Tests:** `StartFreeTrialTest`, `start.test.tsx`, `how-it-works.test.tsx`, `sell-pages.test.tsx`,
`platform-pages.test.tsx`.

## 70.7 Fixes from the QA retest (30 Dec 2026, set 1)

The MCS QA team ran the private seller story on the live site and recorded five observations.

**Approach.** Each fix keeps the person where they are working: a document opens beside the page rather than replacing
it, a new seller always lands on their own sale, and long question lists use the width of a desktop screen.

- **FAQ cards in two columns (Observation 01).** The home page "Questions agencies ask" puts the heading on top and the
  cards in two columns on tablets and desktops; phones keep one column. `FaqList` has a `columns` option.
- **Seller heading (Observation 02).** The private seller story starts on the home-seller site
  (homes.soldsolo.com.au), not the main site; the story now says to type that address. No code change.
- **Verification after choosing a package (Observation 03).** By design since Sprint 48.28: someone who chose a package
  on Pricing goes back to buy it after confirming their email. The story now explains both starts (estimate first goes
  to My sale; package first goes to the package).
- **New seller landed in the buyer area (Observation 04).** Sign-up on the home site now records whether the person
  signed up to sell or to buy (`users.signed_up_as`). A seller who has not listed yet now lands on My sale, whose empty
  state offers "Get a free price estimate", "Choose a package" and "Packages you have bought" (it used to say the
  Listing Studio opens in the next release).
- **Invoices open in a new tab (Observation 05).** Tax invoices, receipts, agency invoices, proposals and authorities
  open their PDF in a new tab, with "opens in a new tab" for screen readers.

**Tests:** `RetestSetOneTest`, `faq.test.tsx`, `seller-checkout.test.tsx`, `agency-billing.test.tsx`.
