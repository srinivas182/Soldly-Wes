# Sprint 71: Private seller journey review (Wes's minutes, 31 Dec 2026)

Source: "Social Real Estate | Minutes of Meeting: Private Seller Journey & Listing Studio" (31 Dec 2026), 10 topics.
Next meeting: Monday, next project demo. Status: **approved by Srini, 31 Dec 2026** (decisions below).

## Decisions (Srini, 31 Dec 2026)
1. Photo tips never block moving between steps; the 4 photos + floor plan check applies only at "Send for approval".
2. Extra portals are priced from an HQ price table (portal × postcode group × price band × package); HQ confirms the
   final price before the seller pays.
3. The private number is included in every package (cost in the package price), with a monthly calls and texts limit
   HQ sets per package. Provider: Twilio (already used for the AI phone lines), behind one connector.
4. The seller picks agents covering the suburb, up to a limit HQ sets (3 to 5, default 3); first to accept wins.

Mantis: its private-sale studio sits behind an agency sign-up, so we did not check it for this sprint.

For each topic: what Soldly does today (checked in the code on 31 Dec), what the market does, where it falls short,
and what we build. Only facts we checked are stated about other companies; sources at the end.

## 1. Property categories and fields

**Today.** Four groups in `config/listing.php`: Indoor (14), Outdoor (12), Eco (6), Accessibility (4). No Nearby,
General, Heating/Cooling or Services groups.

**Market.** socialrealestate.ai (the portal the minutes ask us to match) uses General, Indoor, Outdoor,
Heating / Cooling, Accessibility (11 items: step-free entry, elevator, bathroom rails, wider doors, roll-in shower,
accessible parking, disability access, disabled bathroom, lower cabinets, non-slip floor, ramped access), Nearby
(16 items) and Services (14 items: power, water, sewerage, gas, NBN, mobile coverage, tanks, bore, dam, septic,
off-grid, solar). realestate.com.au added accessibility filters in April 2024, but they work by finding words in the
description, so a home only shows up if the words are in the listing text.

**Falls short.** realestate.com.au misses accessible homes whose description doesn't use its words. SRE has no
plain explanation of what each accessibility item means.

**We build (71.1).**
- The same groups, headings and items as socialrealestate.ai, in the same order, so a listing moves to SRE with
  nothing lost. Energy (energy rated, solar panels, solar battery, double glazing, heat pump) and water (water tanks,
  grey water, mains water, bore, dam) sit in General and Services as on SRE.
- Existing listings keep every feature they have: each old item maps to its SRE item; anything without a match stays
  under "Other features" and shows on the page.
- **Addition:** each accessibility item has a one-line meaning shown on tap ("Roll-in shower: no step or lip into
  the shower"), and the chosen accessibility items are added as a plain sentence at the end of the description sent
  to the portals, so the home appears in realestate.com.au's accessibility filter.
- **Addition:** an optional "Accessibility details" box (door widths, ramp gradient) that shows on the listing page.

**Built (71.1).** 132 items in SRE's seven groups (`config/listing.php`), SRE's abbreviations written out ("Broadband
Int" → "Broadband internet", "DLG - Large" → "Large double lock-up garage"). Left out on purpose: SRE's test item
"TEST_AMENITY", the rental and commercial deal terms "Price Altered", "Lease Incentives", "Fit-out Funding" and
"Smokers", which are not features of a home for sale, and "Fertile, arable land", which belongs to rural listings.
Every code from before is kept. The listing page, the Studio, buyer alerts (grouped and folded) and the API
(`feature_details`, `accessibility_details`) use the same headings; REAXML gains split system, reverse cycle,
evaporative and ducted cooling, hydronic and gas heating, and workshop; the accessibility sentence goes to
realestate.com.au, Domain and every REAXML feed.

## 2. AI-based listing content

**Today.** The Listing Studio asks for the headline and description before photos. "Write it for me" writes from
the facts; the AI looks at photos only to suggest features.

**Market.** Portals and private-sale services ask the seller to write the text or pay for a copywriter; we found no
private-sale service that writes from the seller's photos and documents.

**We build (71.2).**
- Photos and documents (floor plan, building report, strata report, rates notice) come first in the Studio.
- "Write it for me" uses the photos, the documents' text, the features and the seller's own notes ("tell us in your
  own words what you love about it") to suggest three headlines and a description. The seller edits and approves
  every word, as today.
- It never states what it cannot see or read; anything uncertain becomes a question to the seller.

## 3. Photo upload and validation

**Today.** Near-identical photos give a warning but are kept. Photo tips (size, light, order) are shown; at "Send for
approval" a home for sale needs 4 photos and a floor plan (Wes, 21 Dec). The cover is the first photo.

**We build (71.2).**
- Tips never stop the seller moving between steps; nothing is required until "Send for approval".
- The same photo twice in the same room group is refused with "You already have this photo in Kitchen". A
  near-duplicate in another group still gets the warning.
- The photo the AI labels "Front of the property" becomes the cover automatically unless the seller chose one; the
  seller can change it with one tap.
- Every photo gets a room label from the AI (Kitchen, Living, Bedroom…), which the seller can change; the gallery
  orders photos the way buyers expect.

**Built (71.2).** The Studio opens on "Photos and documents". "Write it for me" sends up to 8 photos (each named with
its room) and up to 2 PDF documents (4 MB each at most) with the facts and the seller's words; anything it took from
the photos or documents comes back as "check these" for the seller. Next is never blocked; only "Send for approval"
checks the listing. A photo that is the same as one already added in the Studio is refused ("You already have this photo
(photo 2)"); a very similar one is kept with a warning. Imports from an agency's old system keep every photo they bring
(with the warning), so nothing the agency had is dropped. When the AI labels a clean photo "Front of the property", it becomes the
cover, unless the seller has put the photos in their own order (`listings.photos_arranged`).

## 4. Listing portals and pricing

**Today.** Every package lists on realestate.com.au, Domain and our website at one price. HQ checks the listing after
payment.

**Market.** Buymyplace includes a standard listing on realestate.com.au and Domain until sold in every package
(from $745), lists on Homely, Allhomes and others, and sells portal upgrades as add-ons for 30 or 45 days.
Portal prices themselves vary by location and price.

**Falls short.** Buymyplace's upgrade prices are only shown inside the listing account, after joining.

**We build (71.3).**
- socialrealestate.ai and realestate.com.au are on by default. Domain, Homely, Allhomes and View.com.au are off by
  default; the seller can turn any of them on.
- The extra cost shows next to each portal before the seller confirms, worked out from the suburb (postcode), the
  asking price and the package. HQ keeps the price table in Admin (portal × postcode group × price band × package).
- New order: the seller sends the listing and portal choice for approval; HQ checks the listing and confirms the
  final price (or changes it with a reason); the seller sees the final price and pays; the listing goes live.
  Nothing is charged before HQ confirms.

**Built (71.3).**
- `config/soldly.php` `private_portals`: included socialrealestate.ai, realestate.com.au (and realcommercial for
  commercial homes); optional Domain, Homely, Allhomes, View.com.au, commercialrealestate.com.au. Only portals that
  suit the listing are shown.
- HQ price table (`portal_prices`): Admin → Private selling → Portals. Each row is a portal, a postcode range, a price
  band and a package (any blank means "all"); the most specific matching row gives the price, ex GST. No matching row
  means "price confirmed by us".
- The seller ticks extras on the last Studio step ("Where your home will be listed") while the listing is a draft;
  the running extra total shows with "You pay only after we have checked your listing and confirmed the price".
- Send for approval keeps a copy of the choice and quoted prices on the review. In the approval queue HQ sees each
  extra with its quoted price and can type the final price; approval is refused while an extra has no price.
- On approval the listing goes live on the included portals. Paid extras wait on hold and the seller gets an order
  (plus GST) and an email with a Pay button; once paid, the extras are sent. Extras priced at $0 go straight away.
  The package payment is unchanged: it is still taken before approval, as before.
- Tests: `tests/Feature/Listing/ExtraPortalsTest.php`, `resources/js/components/soldly/portal-choice.test.tsx`.

## 5. "Your listing is live"

**Today.** One line of text in the Studio.

**We build (71.4).** A full-width confirmation the moment it goes live: a large tick, "Your listing is live", the
listing photo, where it is live (with links as each portal confirms), and the next three things to do (share it,
set an open home, print the QR sign). The same message by email and text.

**Built (71.4).** `app/Domain/Listing/Live/LiveNotice.php`, `components/soldly/listing-live.tsx` on the seller's home
(My sale), above everything else. It shows for 14 days after approval, until the seller closes it (`live_seen_at`).
It has the front photo, a link to the listing page, each portal's status with a link once the portal confirms, and
three buttons: Share it (the phone's share sheet, or copy the link), Set an open home, Print the QR sign. The approval
email now lists the same three steps. The text goes from `SendLiveText`, queued at approval and held until 8 am
Sydney time if approved at night; it is skipped if the seller has no mobile or the listing is no longer live.
Tests: `ListingLiveTest`, `listing-live.test.tsx`.

## 6. Repayments guide

**Today.** A Studio switch, on by default; the guide on the listing page starts with a 20% deposit, 6.2% and 30 years.

**We build (71.4).**
- The switch stays in the Studio, labelled plainly, on by default (seller can turn it off).
- The price is filled in. Deposit, interest rate and loan term start empty; the estimate shows only once the buyer
  has entered all three, with "This is a guide only, not a loan offer."

**Built (71.4).** `RepaymentsGuide` in `components/soldly/listing-extras.tsx`: price filled in; deposit, interest rate
and loan term (10 to 30 years) empty, with "Enter your deposit, interest rate and loan term to see an estimate." until
all three are filled. The Studio switch keeps its plain label and is on by default; its help text now says buyers
enter their own figures. Test: `listing-extras.test.tsx`.

## 7. Private seller contact and privacy

**Today.** Plus and Assisted include a private enquiry number (calls forwarded); the seller's own mobile can be shown
with a switch (`show_seller_phone`).

**Market.** carsales hides private sellers' numbers and offers a virtual number as an add-on or in its top ad;
buyers call it and are put through without seeing the seller's number. carsales' virtual numbers are landline-style,
so buyers can't send texts to them.

**Falls short.** No texts on carsales' virtual numbers; buyers who prefer texting can't.

**We build (71.5).**
- The seller's own mobile is never shown to buyers, on any package; the switch is removed.
- Every package gets a private number. Calls and texts are forwarded to the seller, with "Soldly: buyer about
  12 Smith St" before each one; the seller can reply by text from the same number. Numbers are released 30 days after
  the sale.
- A Privacy Notice and the seller's consent (one tick, with a link) before the number is set up and before their
  details are used.
- HQ sees each number's monthly cost (number rental, minutes, texts). Twilio's Australian list prices (US$): mobile
  number with voice and texts $8.25 a month; receiving calls $0.01 a minute; calls put through to the seller's
  mobile $0.075 a minute; texts $0.0515 out and $0.0075 in. A listing with 60 forwarded minutes and about 100 texts a
  month costs about US$17 (roughly A$26). Included in every package, with a monthly limit HQ sets per package.

**Built (71.5).** `app/Domain/Voice/PrivateLines.php`, on top of the AI phone line (Sprint 16.2).
- Seller's mobile: never on the listing page or in the contact panel (`PublicListings`), whatever the old switch says;
  the Studio switch is gone and a migration turns it off for every private listing.
- Consent: "Your private number" on the Studio's last step and on My sale. One tick, linking to the new "Private
  numbers for private sellers" section of the Privacy Notice (what we use, calls not recorded, Twilio may process
  calls and texts in the United States, number given back 30 days after the listing closes). Logged in the audit log.
  Without it no number is set up; the listing still goes live with enquiries through the page.
- Set up: when HQ approves the listing (or straight away if it is already live when the seller agrees). Its own
  Australian mobile number with calls and texts where the Twilio bundle is set (`TWILIO_AU_BUNDLE_SID`); until then
  the shared number with a 4-digit code, calls only. The demo uses ACMA's numbers for fiction, and "Try it: a test
  buyer texts this number" shows a text going through.
- Calls: in the seller's hours (8 am to 8 pm in the listing's state) the seller's mobile rings showing the private
  number; they hear "A buyer is calling about 7 Elm Court. Press 1 to take the call." If they don't take it, or
  outside those hours, or when the month's minutes are used, the AI assistant answers and writes the call in the inbox.
- Texts: a buyer's text goes to the seller as "Soldly: buyer about 7 Elm Court: ... (Reply to this text to answer
  them.)"; the seller's reply goes to the last buyer who called or texted, from the private number. Every text is in
  the inbox. Over the month's texts, they stay in the inbox only.
- HQ: monthly minutes and texts per package in Admin → Pricing; Admin → Private selling → Private numbers lists each
  number's minutes, texts and cost this month at Twilio's list prices (`messaging.voice.costs_usd`).
- Tests: `tests/Feature/Voice/PrivateNumberTest.php` (7), `private-number.test.tsx` (4).
- 71.10: the listing page shows the private number in the "Sold by the owner" card ("Call 04xx", "Text 04xx" on a
  number of its own, the code on the shared number), with "Your call goes through to the owner, whose own number stays
  private". Found while making the client feedback document: it was only in a card at the bottom of the page.
- 71.11 (Srini, 31 Dec: "add-on to buy" and "show what it costs us"): when the month's minutes or texts run out the
  seller gets one email that month (calls go to the assistant, texts stay in the inbox) with "Add more calls and
  texts". The add-on `number-top-up` (HQ's, A$15 for 30 minutes and 50 texts by default; HQ changes price and amounts
  in Plans and pricing) raises this month's limits when paid; next month starts from the package's limits again. It is
  offered only for a listing with a private number. My sale shows this month's use and the add-on link from 80% used.
  Plans and pricing shows next to each package's limits what they cost us a month per listing at Twilio's list prices
  (every minute put through, every text sent on, plus the number), and for the top-up what it costs if all used.
  Tests: `PrivateNumberTest` (2 more), `private-number.test.tsx`.
- Live needs: an Australian regulatory bundle and address in Twilio (`TWILIO_AU_BUNDLE_SID`, `TWILIO_AU_ADDRESS_SID`)
  for numbers of their own; without them, real listings get the shared number (calls only).

## 8. Agent selection for private sellers

**Today.** "Ask a local agent" sends the request to every verified agency covering the suburb; the first to accept
pays the lead fee and gets the seller.

**We build (71.6).**
- The seller sees the agents who cover the suburb (photo, agency, sales in the area, rating) and picks the ones they
  want, up to a limit HQ sets (3 to 5; default 3).
- Only the chosen agents get the request; the first to accept wins, the others are told it was taken.
- If none of the chosen agents accepts within the time HQ sets, the seller is asked to choose more.

**Built (71.6).** `AppraisalMatches` (open, choices, addAgents, moreChoices, tick), on top of "match me with agents".
- Ask for a free appraisal (`/appraisal`): once the seller types their suburb, the agents who cover it are listed
  (`GET /appraisal/agents`), most sales in the last year first, with photo, agency, licence check, sales, homes for sale
  and rating. They tick up to the number HQ sets; only the ticked agents are offered the request.
- First to accept wins (one agency when HQ charges a lead fee; three while leads are free, as before). When the places
  are filled, the agents still waiting get "The appraisal request in Manly has been taken" and nothing is charged.
- If none of the chosen agents accepts within HQ's wait (business hours), or all of them decline, the seller gets
  "Choose more agents" with a signed link (`/appraisal/more/{id}`, valid until the request closes) listing the agents
  not asked yet. Choosing them asks them and restarts the wait.
- HQ: Admin → Pricing → lead fee: "Agents an owner can choose" (3, 4 or 5; default 3) and "Hours before the owner is
  asked to choose more" (default 4).
- Requests made without choosing (older links, or a suburb whose list did not load) still go to every covering agent.
- Tests: `tests/Feature/MainSite/ChooseAgentsTest.php` (4), `choose-agents.test.tsx`.

## 9. Simple journey

**We build (71.7).** A count of steps and clicks for each seller task, before and after (target: list a home in 7
screens or fewer); one main button per screen; plain words; help text on every field; tested by someone who has
never seen the Studio.

**Built so far (71.2 to 71.9, and 71.7).**
- Tips never block a step (71.2); Next keeps your place (71.9); the preview opens in its own tab (71.9).
- 71.7: asking for a local agent while signed in fills in the seller's street, suburb, type of home and mobile from their
  listing, so the agents who cover the suburb show straight away (5 fields fewer); the repeated hint under the address
  box is gone.
- The step counts from the live story run are in the client feedback document (point 9).

## 71.12 Portal status a private seller can act on (found in the live run for the client feedback document)

Right after approval, "Your listing is live" showed both portals as "Needs a fix" in red, because the demo's partner
agency licence and portal connections are not finished. A private seller cannot fix that. Now, for a private sale,
when every blocking problem is on HQ's side (partner agency, licence check, portal connection, portal not ready) the
portal reads "Being set up" in amber, and the message says the team is connecting it and the seller needn't do
anything. Problems the seller can fix (photos, headline, price) still read "Needs a fix". Agencies keep "Needs a fix",
since they connect their own portals. Test: PrivatePortalWaitingTest.

## 71.13 Twilio's Australian bundle on HQ > Integrations (Srini, 1 Jan)

The bundle (BU…) and address (AD…) that private numbers need were server settings only. They are now two fields on
HQ > Integrations > Text messages, saved encrypted like the rest, with a step explaining where to find them in Twilio.
Test reads the account and checks Twilio has approved the bundle and that the address exists, and says which is wrong.
In demo mode these read-only checks now reach Twilio (GET only, and only with a real account SID); texts, calls and
buying numbers stay in Messages sent until go-live. Tests: IntegrationsTest (+2).

## 10. Logins for Wes

**We do (71.7).** A one-page PDF with Wes's private seller and buyer sign-ins on the demo site, what to try in each,
and how to send feedback. Wes's feedback goes into the next sprint.

**Done (71.7).** "Soldly - Sign-ins for Wes.pdf": seven demo accounts (two private sellers, buyer, agency principal,
agent, agency admin, HQ support), each checked on soldsolo.com.au on 31 Dec, with what to try. No super admin sign-in.

## Sub-sprints

| Sub-sprint | What | Size |
|---|---|---|
| 71.1 | Feature groups matching socialrealestate.ai, mapping old items, accessibility meanings and portal sentence | M |
| 71.2 | Photos and documents first, AI writing from photos and documents, duplicates refused, front photo as cover, tips never block | L |
| 71.3 | Portal choice per listing, HQ price table, approval before payment | L |
| 71.4 | "Your listing is live" and repayments guide | S |
| 71.5 | Number hidden always, private number with texts, privacy notice and consent, cost tracking | L |
| 71.6 | Seller picks 3 to 5 agents, first to accept | M |
| 71.7 | Fewer steps review, Wes's sign-ins PDF, story 1 re-run | S |

## 71.8 Retest fixes (31 Dec 2026, set 2)

Akshay's "soldly dec31 -2" and Parul's "Observation 31-12-2026 Set 2". No market check needed: these are fixes.

| ID | Observation | Fix |
|---|---|---|
| A-12, A-13 | Inspection alerts and Details open a separate bare page | `BookingLink`: the booking opens in a pop-up on the buyer's page (Add to calendar, Cancel my booking with a confirm step). Links in emails and texts still open the booking page. |
| A-14 | 404 on homes.soldsolo.com.au/admin; its buttons loop | `RequireSite`: HQ pages on a storefront address redirect to the platform address. |
| A-15 | Sign-out from HQ: "This page was open too long", even after refreshing | Since one sign-in (70.13), browsers that signed in before it held the old one-host XSRF-TOKEN and sent it first. `ShareSignInAcrossSubdomains` expires the one-host cookies once (marker cookie). |
| A-16 | Listing Studio not lit with a listing open | Menu addresses may use `*` for a listing id; Studio and Legal and documents claim their listing pages. |
| A-17 | Settings tabs show a scrollbar | Tab bar hides its scrollbar and doesn't scroll up and down. |
| A-18 | Error on /buyer/alerts at 16:28 IST | The 71.2 deploy was finishing (10:54 to 10:58 UTC); the page works. No change. |
| P2-01 | Page behind the phone or tablet preview scrolls | The preview locks the page behind it. |
| P2-02 | "Your home" and "Your details" headings sit on the card border | Inside their cards, like "Sending to". |

Tests: `SharedSignInTest` (2 new), `booking-dialog.test.tsx`, `navigation.test.ts`.

## 71.9 Parul's set 3 (31 Dec 2026)

No market check needed: fixes, plus one decision by Srini (31 Dec): photos just above the headline.

| ID | Observation | Fix |
|---|---|---|
| S3-01 | "Book a place" under Inspections and auction did nothing | It jumped to the booking box, often already on screen. It now opens the booking form for the next time and moves to it. |
| S3-02 | Photos and documents should sit above Headline and description | Steps: Property, Features, Price and sale method, Photos and documents, Headline and description, Review. Still before the headline, as the minutes say. |
| S3-03 | Preview as buyers see it opened in the same tab | Opens in a new tab. |
| S3-04 | Photos and floor plan open as an overlay in the preview, a new tab for buyers | The preview has its own photos page (`/{area}/listings/{id}/preview/photos`), opened in a new tab like buyers'. |
| S3-05 | No confirmation after Copy the link (Inspections, Stay safe) | Shows "Link copied" for 3 seconds, and tells screen readers. |
| S3-06 | Next jumps to the top of the page | Moves only when the step's top is out of sight, and then to the step, not the page top. |
| S3-07 | No way back from an offer to My offers | "Back to My offers" at the top for a signed-in buyer. |

Tests: `inspection-booking.test.tsx`, `studio.test.tsx`, `ListingPreviewTest`.

## Sources

- socialrealestate.ai feature list: https://www.socialrealestate.ai/property/lifestyle-vic-doreen/15970534 (31 Dec 2026)
- Buymyplace packages: https://www.buymyplace.com.au/sell ; upgrades: https://buymyplace.com.au/help
- realestate.com.au accessibility filters: https://www.qld.gov.au/housing/renting/help-to-find-a-rental-home/finding-an-accessible-property-to-buy-or-rent ;
  https://www.realestatebusiness.com.au/tech/27639-accessibility-filters-on-listings-an-industry-game-changer
- carsales virtual number: https://help.carsales.com.au/hc/en-gb/articles/203859809
- Twilio Australia prices: https://www.twilio.com/en-us/sms/pricing/au ; https://www.twilio.com/en-us/sip-trunking/pricing/au ;
  https://www.twilio.com/voice/pricing/au
