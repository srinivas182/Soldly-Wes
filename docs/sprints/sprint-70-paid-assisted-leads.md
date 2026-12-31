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

## 70.8 Homes for sale on the main site, and HQ's view of private listing leads

Owner, 30 Dec 2026: add a main-site menu item and page that shows every private listing with search, without
changing anything else on the main site; HQ gets a copy of every buyer lead on a private listing and sees how many
leads each listing has had; add demo private listings with real photos.

**Approach.** The big portals show private and agency homes together. Soldly's page shows only the homes private
sellers are selling with Soldly, with open-home and "new this week" filters and the next open home on each card, and
each card opens the existing listing page where buyers book, ask and offer.

- **Homes for sale** (`/homes-for-sale`, `HomesForSale`): the main menu shows "Homes for sale" before Contact us while
  private selling is open (`brand.sellersOpen`); the page redirects to /sell when it is closed. Search by suburb or
  postcode, property type, price from and to, bedrooms and bathrooms; quick filters (open this week, new this week,
  under offer, land, units); sort by newest or price. Cards show the cover photo, price, address, type, facts, the
  next open home in the property's time zone (or "Private inspections, book online"), and open the listing on
  Soldly Homes. Agency listings never appear.
- **HQ copies of leads** (`HqLeadCopies`, `PrivateListingLeadCopy`): every new enquiry on a private listing (form,
  booking, portal) emails HQ a copy, to the support address by default. The seller still gets and answers the lead.
  Super admins change the address or switch copies off on Live listings.
- **Live listings** (`/admin/private-selling/live`, `HqPrivateListings`): a tab and menu item listing every private
  listing with buyer leads, leads this week, leads waiting for the seller, inspection bookings and offers, most leads
  first, with totals and a link to Buyer follow-up. The Sellers list shows each seller's buyer leads.
- **Demo homes**: six more private sellers' homes (Bayview, Seaview, Parkside, Northbank) with real photos (Unsplash,
  or the free Pexels photos bundled with the app), open homes and buyer leads.

**Tests:** `HomesForSaleTest`, `homes-for-sale.test.tsx`, `platform-pages.test.tsx`, `DemoModeTest`.

## 70.9 Add the demo private homes without a reset

The live demo site was built before 70.8 and now has real testers' and agencies' accounts, so the nightly reset
refuses to run (it never deletes real accounts). `DemoPrivateHomesSeeder` adds only the six demo private sellers'
homes, with photos, open homes and buyer leads; running it again changes nothing:
`php artisan db:seed --class='Database\Seeders\DemoPrivateHomesSeeder' --force`.

**Tests:** `DemoModeTest::test_the_six_demo_private_homes_can_be_added_to_an_older_demo_site_without_a_reset`.
## 70.10 Fixes from the QA retest (30 Dec 2026, set 2 and Akshay's notes)

- **"View the listing page" opened a 404 (set 2, observation 01).** The seller's My sale and the Listing Studio linked
  to the listing page's path on the main site; private listings live on Soldly Homes (and agency listings on the
  agency's site). Both now link to the full address on the right site (`PublicListings::absoluteUrl`).
- **Estimate address (Akshay).** The hint and the error no longer show together. When nothing matches, the box says
  how to find the address: add the suburb after the street, or type the suburb or postcode (the suburb fallback
  needs the suburb when no street-address service is connected).
- **Crop tool (Akshay).** The dark mask around the crop frame stays on the photo instead of covering the pop-up.
- **AVIF and other photo types (Akshay).** "Keep as it is" (and any photo that needs no crop) is sent as a JPEG when
  it is not JPEG, PNG or WebP, the same as a cropped photo. The picker also offers AVIF.
- **Make an offer: the demo code (Akshay).** On the demo site the test code confirms a mobile number too, as it does
  at sign-in. Never on a live site.
- **Inbox count for sellers (Akshay).** The seller's menu shows how many buyers wait for a reply on Inbox, and offers
  waiting on Offers.
- **New seller from Pricing landed in the buyer area (set 1, observation 04, found again while validating).** Choosing
  a package on Pricing signs up on the main site, not on Soldly Homes, so the 70.7 fix did not cover it. Sign-up on
  the main site now records a seller too when the person came to buy a package.
- **Not changed:** photos under 800 × 600 are still refused before upload (realestate.com.au and Domain need that
  size; the message says so and the crop tool never crops below it). The HQ desk 502 was a gateway error while the
  site restarted; the desk opened normally in set 2 (step 18).

**Tests:** `RetestSetTwoTest`, `address-combobox.test.tsx`, `photo-cropper.test.tsx`.

## 70.11 Fixes from the QA retest (30 Dec 2026, set 3 and Akshay's 9 pm notes)

- **Booking, questions and offers failed on the listing page (set 3, observations 01 and 03 to 07).** All six came from
  one cause fixed in 70.10: "View the listing page" opened the listing on the main site, where the buyer is not signed
  in (so the forms were blank) and the booking, question and offer forms do not work. Since 70.10 the link opens the
  listing on Soldly Homes; booking, asking, the offer form and the filled-in name and email were checked there again.
- **Listing page scroll (set 3, observation 02).** On wide screens the right-hand column (open homes, "Ask about this
  property", private inspection) stayed fixed while the page scrolled. With all three it is taller than the window,
  so its lower part could not be reached until the end of the page. It now scrolls with the page.
- **Mobile codes on the demo site (Akshay).** Testers have no Australian mobile. Every mobile box that sends a code
  (private inspection, Make an offer, Ready to buy, ask a local agent) now shows, on the demo site only: use an
  Australian mobile such as 0412 345 678, then type the demo code, with "Use it" to fill the box. Nothing shows on a
  live site, and the demo code itself still works only in demo mode.
- **Demo homes in the wrong state (found while testing the live site).** On a site with the full Australian suburb
  list, the demo world picked suburbs by name alone, so some demo homes landed in Seaview VIC and Parkside SA, and no
  demo agent covered Seaview QLD. The demo now picks its five suburbs by name, postcode and state.
  `DemoPrivateHomesSeeder` also moves existing demo homes (ids starting "demo-") back; real listings are never touched.

**Market check:** none needed; these are fixes to agreed behaviour and to demo data.

**Tests:** `DemoModeTest::test_the_demo_world_stays_in_the_demo_suburbs_when_other_states_have_the_same_names`,
`test-mobile-hint.test.tsx`.

## 70.12 Fixes from Parul's retest (31 Dec 2026)

Retest R-01 to R-07 all passed. Two of the three new observations are fixed here:

- **The demo code was refused on the first try (Make an offer).** The page shows 123456 up front, so it was typed
  before "Text me a code" was pressed, when no code had been sent yet. On the demo site the test code is now accepted
  in that case too. Outside demo mode nothing changes: a code must be sent first, and the test code never works.
- **"1. The property" sat on the card's top border (Buy a package).** The heading is now inside the card.

The third, blank buyer forms on an agency listing (Bayview, on northbank.soldsolo.com.au), comes from signing in per
site: Mia is signed in on Soldly Homes, not on the agency's own website. It is left for the owner's decision on
one sign-in across soldsolo.com.au.

**Tests:** `RetestSetTwoTest::test_the_demo_code_works_even_before_a_code_was_asked_for_on_the_demo_site_only`.

## 70.13 One sign-in across soldsolo.com.au (owner decision, 31 Dec 2026)

Parul's retest found blank buyer forms on an agency listing (31 Ocean Parade, Bayview, on northbank.soldsolo.com.au)
while they filled in on Soldly Homes. Sign-in belonged to one site: Mia was signed in on homes.soldsolo.com.au only.

- Signing in on the platform domain, Soldly Homes or any agency website under it now signs you in on all of them,
  and signing out signs you out of all of them. Forms fill in on every listing a signed-in buyer opens.
- An agency on its own domain (not under soldsolo.com.au) keeps a sign-in of its own: browsers only send a cookie to
  the domain it belongs to.
- The shared cookie has a new name, so everyone signs in once more after the release.
- Safe to share: every subdomain runs this app and no agency can run scripts of its own on its pages.
  `SOLDLY_SHARED_SIGN_IN=false` turns it off; an explicit `SESSION_DOMAIN` always wins.

**Market check:** none needed; this fixes agreed behaviour (a signed-in buyer's details fill in on listings).

**Tests:** `SharedSignInTest` (4 tests).

## 70.14 Fixes from Akshay's notes (31 Dec 2026, agency back office)

- **Inbox filter reset when a conversation was opened.** With "Waiting on the buyer" chosen, opening Mia Lopez
  brought back "Needs a reply". Opening a conversation (and the phone's back link) now keeps the filter and the search.
- **Two scroll bars on the pipeline panel.** With a prospect's panel open, the board behind it scrolled too. While a
  panel or pop-up is open (prospect panel, Lost reason, call outcome, quick add, photo viewer) only it scrolls now,
  and the page stays where it was.
- **The menu lost its highlight on tab pages.** Appraisal QR, Newsletters and Ads (Brand and marketing), Portal
  health, Feeds, Your CRM and the others (Portals and integrations), the Website, Team and Get Help tabs, every
  Settings page and HQ's money tabs now keep their menu item lit. The closest match wins, so Website changes, not
  Website, is lit on its own page. A test fails if a tab is added without its menu item covering it.

**Market check:** none needed; these are fixes to agreed behaviour.

**Tests:** `inbox.test.tsx` (keeps the filter), `use-lock-body-scroll.test.tsx`, `navigation.test.ts` (the lit menu item).
