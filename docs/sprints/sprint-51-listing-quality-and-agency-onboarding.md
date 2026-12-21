# Sprint 51: listing quality before approval, and a clear agency sign-up

Wes's feedback after the 21 Dec 2026 walk-through, passed on by Srini (8 points). Status: **approved 21 Dec 2026**
with the owner's answers below.

## Owner's answers (21 Dec 2026)

1. **Pricing:** the agency chooses who pays, agent by agent: the agency (on its bill) or the agent (their own card).
   Each agent has their own plan.
2. **Photos:** the layout's gallery minus one (the page shows 5, so at least 4). And the listing page itself must be
   as complete and professional as the big portals, with every section; no thin layouts.
3. **Floor plan:** required for homes for sale (houses, units, townhouses); optional for land, rural, rentals and
   commercial.
4. **HQ and agency approvals:** SoldSolo is a SaaS platform, so HQ approves only the private listings bought on
   soldsolo.com.au and does not see agencies' queues or listings. Agreed: no "Waiting in agencies" tab. Agencies'
   data stays theirs (the tenant rule in CLAUDE.md). HQ sees only counts it already has for billing and support
   health, never the listings.

## What is there today (checked in the code and on the demo, 21 Dec)

| # | Point | Today |
|---|---|---|
| 1 | Who approves | A private seller's listing bought on an agency's site goes to that agency's Approvals; one bought on soldsolo.com.au goes to HQ (super admin). Agency and agent listings go to the agency's principal or admin. HQ can't see what is waiting in each agency. |
| 2 | Preview in Approvals | Approvals shows the text and counts, and a link that opens the Listing Studio. No preview of the page buyers will see. |
| 3 | Photo size | Checked after upload: under 800×600 gets "too small", under 1600×1200 "may look soft", odd shapes "will be cropped". These are warnings only; nothing stops a listing with them, and there is no crop tool. |
| 4 | All details before submit | Headline, a description of 80+ characters, street, price guide and bedrooms are required. Photos are only "recommended" (5); a floor plan is not asked for at all. |
| 5 | Preview | Uses the buyer page, but an incomplete draft looks broken: grey boxes, "Contact agent" as the price, and the bug "This property has been draft." No phone/desktop view, no floor plan, no agent card. |
| 6 | Pricing | One plan for the whole agency: $50 a month for the agency plus a price for every agent on that plan (Starter $99, Pro $149, Network $249, before GST). The agency pays for everyone. |
| 7 | Trial | The sign-up form takes the plan, agency, licence and login, then opens Setup. The website template and the web address are chosen later, in Setup. |
| 7b | Thank-you page | None. The trial opens straight into Setup with a short message. |
| 8 | Clarity at sign-up | The form shows the plan's price per month, but not what the trial ends at for their team size, what each plan includes, or their web address. |

## Market check

General practice, not verified against each product's current release:

- **Mantis**: priced per office, and agents list directly; there is no approval step and no preview shared before
  going live.
- **Rex, MRI Vault and Agentbox**: priced per user, with a pre-publish checklist. Their preview is a basic listing
  view; it isn't the agency's own site design.
- **realestate.com.au and Domain**: refuse photos under 800×600 and show photos at 4:3. Floor plans are optional
  but strongly favoured in search.
- **Buymyplace and other private-sale sites**: listings are checked by staff; previews are the plain portal page.
- **Website builders** (Squarespace, Wix, Shopify): sign-up asks for the name and web address first, with a live
  "available" check, then a template with a live preview, then a welcome page with the next steps.

Where they fall short: approvals without a true preview; photo problems found only after upload; no "can't submit
until it's complete" rule matched to the page design; pricing that is all-or-nothing for the team.

## Proposed sub-sprints

**51.1 Approvals with a real preview, and HQ's view of the agencies**
- Each listing waiting in Approvals opens a full preview of the buyer page, on phone or desktop, with Approve and
  Send back right there. The checklist and any problems show beside it.
- Each listing shows who approves it and why. For example: "Northbank approves this: the seller bought a
  Northbank package", or "HQ approves this: bought on soldsolo.com.au".
- HQ's Approvals stays limited to listings bought on soldsolo.com.au (answer 4).

**51.2 Complete before it can be sent**
- Send for approval (seller, agent or agency) is only possible when everything is done. The button shows what is
  left, each item with Fix.
- Required: headline; a description of 80+ characters; address; price guide; bedrooms for homes; at least 4
  photos (the gallery shows 5; answer 2); a landscape cover photo of 1600×1200 or more; a floor plan for homes for
  sale (answer 3). The state's disclosure documents stay a go-live rule, as now.
- Checked when a seller submits, when an agent or the agency sends it, and before a paid listing is queued
  automatically. Built in 51.2; the numbers live in `ListingChecks`.

**51.3 Right photo size, checked before upload**
- The browser checks every photo before it is sent:
  - Under 800×600: refused, with the reason and "use the original from your phone or camera".
  - Not 4:3: the new crop tool opens, framed at 4:3, to crop or keep.
  - Portrait: crop it to landscape, or keep it, but it can't be the cover.
- Photos already uploaded with these problems are marked, with a "Fix" button that opens the crop tool.

**51.4 A professional listing page, and a preview that is exactly it** (answer 2: every section, like the big portals)
- The listing page is rebuilt section by section: photo mosaic (1 large + 4) with "See all photos", floor plan and
  video tabs; price, address and key facts bar (beds, baths, cars, land, building, property type); inspection times
  with add-to-calendar; the full description with "Read more"; features grouped (indoor, outdoor, energy and
  heating); floor plan section; location (map, the suburb's schools and transport where we have them); documents
  and the statement of information; the agent or seller card with call, email and enquiry; price guide and recently
  sold nearby where we have data; similar homes; share, save and report. Every section is hidden cleanly if it has no
  data, with no empty boxes. Our own design, not a copy of any portal's.
- The exact page buyers get (the agency's or HQ's design), with a phone, tablet and desktop switch.
- Shows everything a buyer sees: the gallery as the layout shows it, floor plan, inspections, the agent or seller
  card, map and documents.
- Anything missing shows as a clearly marked empty spot ("Add a floor plan") with Fix, not a grey box. The search
  card and the portal card are shown too.
- Fixes "This property has been draft." and "Contact agent" showing where the price goes.

**51.5 Pricing for the office and each agent** (depends on question 1)
- Recommended: the agency pays the office fee ($50 a month), and each agent is on the plan that suits them
  (Starter, Pro or Network), all on the agency's one bill.
- A principal can move an agent between plans. The agent's tools follow their own plan, and the bill shows each
  agent's line.
- The prices stay editable in Admin › Pricing.

**51.6 A clear sign-up, with web address, template and a welcome page**
1. **Your fees.** Choose a plan, and enter how many agents. The total shows live: "$50 office + 3 × $149 = $497 a
   month + GST, from 20 Jan 2027 when your free trial ends. No card now." A plain list of what is included and what
   isn't (portal fees, SRE packages).
2. **Your web address.** `northbank.soldsolo.com.au` is filled from the agency name and can be edited, with a live
   "available" / "taken, try northbank-geelong" check. It says whether it can be changed later, and that their own
   domain can be added on Pro and Network.
3. **Your website.** Pick a template from the live previews, shown in the agency's colour and name. It can be
   changed any time.
4. **Agency and you.** The current details: ABN, licence and login.
5. **Welcome page.** "You're in", with:
   - the web address (with Open and Copy) and the trial end date
   - what was set up (website, team page, private-sale packages)
   - the three next steps: add your logo, invite your team, add your first listing
   - the confirm-your-email note
   - the support contact.

### 51.10 Fresh start for the demo (owner, 21 Dec 2026: "keep only HQ, reset all other")

The nightly demo rebuild refuses to run once real people have accounts (Sprint 48.6), so testers' sign-ups kept the
demo from resetting. Now, on the server:
- `./demo-fresh-start.sh` lists every account that isn't head office (email, name, sign-up date, agencies) and
  changes nothing.
- `./demo-fresh-start.sh <site address>` backs up the database and files, removes those accounts and everything
  they made, and rebuilds the demo agencies (Northbank on Classic, Geelong on Coastal). Head office keeps its
  sign-ins, passwords and two-step login. Demo mode stays on, so the nightly rebuild works again.
- Behind it: `soldly:demo:reset --list-real`, and `--include-real --confirm=<site address>`.

### 51.9 Listing page extras (owner, 21 Dec 2026: "complete all")

Market check: realestate.com.au and Domain have a map with schools and transport, suburb insights (median price,
days on market, recent sales), add-to-calendar for inspections, a repayments calculator, a contact bar fixed to the
bottom on phones, and the agency's logo on the agent card.

Built:
- Location: the map is on the page (OpenStreetMap), loaded only when the buyer taps "Show the map", so nothing goes
  to the map service until then; "Schools nearby" and "Stations and stops nearby" searches; the state's school-zone
  finder for NSW and VIC. Hidden addresses get no map.
- "<Suburb> at a glance": the median price from published open data (with its period and source), homes for sale
  on the site, the median days to sell (from at least three sales in the last year) and buyers with alerts; the
  three latest sales, with the price only when it was disclosed and the street only when the address was shown.
- Inspections: "Add to calendar" (.ics for any calendar) and Google Calendar for open homes.
- Repayments guide for homes for sale with a price guide: price, deposit, rate and years, a monthly figure, and
  "a guide only, not financial advice".
- On phones a Call / Enquire bar stays at the bottom (not in draft previews).
- The agency's logo on the agent card.
- The demo agencies' websites use a template (Northbank Classic, Geelong Coastal), so their listings show the design.

### 51.3 Built (21 Dec 2026)

- Every photo is checked in the browser before it is sent, by the same rules as the server:
  - under 800 × 600: not added, with "tiny.jpg is too small (640 × 480) … use the original photo from your phone
    or camera" (the other photos still upload);
  - portrait, or not 4:3: the crop tool opens.
- The crop tool: a 4:3 frame over the photo, dragged with the mouse or finger or moved with the arrow keys, a size
  slider (never under 800 pixels wide), and Crop to 4:3, Keep as it is, or Don't add this photo. A portrait photo
  can be kept but can't be the cover (51.2's cover rule).
- Photos already uploaded that are portrait or the wrong shape have "Fix: crop to 4:3", which puts the cropped
  photo in the same place.

### 51.1 Built (21 Dec 2026)

- Each listing waiting in Approvals says who approves it and why: "<Agency> approves this: the seller bought the
  Plus package on <Agency>'s website", "<Agency> approves this: Sam Reid listed it for the agency", or
  "SoldSolo approves this: the seller bought the Plus package on soldsolo.com.au".
- "See the buyer page" opens the listing exactly as buyers will see it (in the agency's design, from 51.4) inside
  the approval, at phone, tablet or desktop size, with "Open full screen". Approve and Send back stay beside it,
  with the automatic checks.
- HQ (SaaS, answer 4): HQ's Approvals and HQ's Listings show only SoldSolo's own private sales. A private seller
  who bought on an agency's website is the agency's to approve, and HQ doesn't see that agency's listings.

### 51.5 Built (21 Dec 2026; owner: "Agency chooses who pays")

- On the agency-fee-plus-price-per-agent plans (the live pricing), each agent has their own plan: Starter, Pro or
  Network. The agent's tools follow their own plan (HQ's tool switches per plan). On flat or per-agent plans every
  agent stays on the agency's plan, as before.
- Team › "Agents' plans and who pays": the principal picks each agent's plan and who pays (the agency or the
  agent). Others see it read-only. Saved straight away, with a note.
- Agency pays: the agent is a line on the agency's bill at their plan's price ("Network agents × 1"), with its
  own Stripe item, pro-rated. Agent pays: the agent is off the agency's bill; Billing says how many pay for
  themselves.
- The agent's "My plan" page: their plan and what it includes, who pays, and when they pay, Add your card
  (Stripe Checkout; billing starts when the agency's trial ends) or Manage card. Webhooks keep it in step.
- During the agency's trial no one pays. After it, an agent who should pay and hasn't keeps logins, contacts and
  listings, but their plan's tools pause with "Your plan is paused until you add your card in My plan."
- Switching an agent back to "the agency pays" ends the agent's own subscription.

### 51.11 Full-page design previews at sign-up (owner, 21 Dec 2026: "should have preview for every template, open url to check preview and choose")

- Each design on the sign-up's "Your website" step has "Preview the full page". It opens
  /agencies/join/designs/<design>?name=<agency name> in a new tab: the whole home page in that design, filled in
  with the agency name typed, sample contact details and SoldSolo's own homes as examples. Not indexed.
- A bar on the preview says what it is, with "Back to sign-up" and "Choose this design". Choosing picks it on the
  sign-up page (which keeps everything typed) and closes the tab; opened on its own, it starts the sign-up with
  that design picked.

### 51.6 Built (21 Dec 2026)

- The sign-up is four steps with a progress bar and a summary beside it: Your fees, Your web address, Your
  website, Agency and you. Back and Next keep everything typed; a server error opens the step with the field.
- Your fees: plan, monthly or yearly, and how many agents. The total is worked out live with each line (agency fee,
  agents × price, GST) and "Free until <date>. Nothing is charged unless you add a card", plus what is and isn't
  included (portal listing fees, paid ads, AI above the plan's credits are not).
- Your web address: filled from the agency name, editable, checked live ("is available", "Another agency has it",
  "kept for SoldSolo", with "Use <suggestion>"). Says how to change it later (support) and that their own domain
  can be added on Pro and Network. The server checks again on submit.
- Your website: the ten designs with their previews, only those on the chosen plan. The picked design is applied
  and published at sign-up, filled with the agency's name, so the address shows a finished site.
- Welcome page ("You're in"): web address with Open and Copy, trial end date, what was set up, three next steps
  (logo, invite the team, first listing), the confirm-your-email note and the support email. It opens before the
  email is confirmed.
- Fixed: /agencies/address was caught by the agency profile route; "join", "abn" and "address" can't be web
  addresses.

### 51.4 Listing page (owner, 21 Dec 2026: "highly professional like the big portals", "no mosaic or placeholders",
"every listing page should match the template design", "each template should have its own variant")

Market check: realestate.com.au and Domain lead with a photo grid, the price and address, key facts, a section
menu, the agent card with call and email, inspections, the floor plan, the map and similar homes. Every listing
looks the same on a portal; agency sites built on Rex, VaultRE or AgentBox show listings in one fixed layout too.

Built:
- The page: one large photo with thumbnails and a full-screen viewer (no mosaic), Floor plan and Video buttons,
  overview, section menu, about, inspections, property details, features grouped (Inside, Outside, Energy and
  comfort, Accessibility, Highlights), floor plan, video and tour, location, documents, track record, the person
  selling it (photo, call, email) and three similar homes. Sections with nothing in them are not shown.
- Each agency template has its own top of the listing page: Classic gallery, Modern split on dark, Coastal
  full-width photo with floating thumbnails, Prestige cinematic photo and centred title, Rural photo with a card
  over it, Rentals first photo beside a rent card, Urban very large address then the photo, Boutique arched photo,
  Family photo with a column of thumbnails, New homes big photo then a facts bar.
- The whole page uses the template's design (heading font, colours, background, corners). The design comes with
  the listing, so the approval preview, the vendor's preview link and agents' sites look the same as the site.
- Drafts in a preview never show empty boxes; Make an offer and enquiry buttons are off until it is live.
- Listing photos are served on every address (back-office previews show them).
- Demo homes get a floor plan drawn to their bedrooms, bathrooms and garage.

### 51.7 Ten agency website templates (owner, 21 Dec 2026: "make it 10/10")

Market check: Rex, VaultRE and AgentBox websites come from a handful of themes that mostly change colours; custom
agency sites (the big franchise groups) stand out through a distinctive home page, the team up front with photos,
and wording written for their market. Before this sprint our six templates shared one top-of-page design and the
same sections in a different order, and the team was only one click away.

Built:
- Ten templates: the six (Classic, Modern, Coastal, Prestige, Rural, Rentals first) plus Urban (inner city),
  Boutique (small family agency), Family (family suburbs) and New homes (house and land, off the plan).
- Each has a top-of-page design of its own, new hero styles in the builder: half text half photo, full-screen
  photo, magazine cover, photo with a card over it, very large words then the photo, photo in an arch, big photo
  then the details (plus the existing photo-behind-text, text-beside-image and dark styles).
- Each new template has its own look (fonts, colours, corners), wording for its market and its own photos
  (26 more free-to-use Unsplash photos; credits in the library's CREDITS.md).
- The team (photos, title, phone, and "See {first}'s profile" to their website) is on every home page.
- Rentals first's search starts on Rent ("The search starts on" setting on the hero).
- A migration refreshes the built-in templates and adds the four new ones; agencies' existing pages and HQ's own
  templates are not touched. Plans with a template list keep their list; plans with no list get all ten.

### 51.8 Agent website templates (owner, 21 Dec 2026: "agent template make it 10/10")

Market check: Rex, VaultRE and AgentBox give agents a profile page inside the agency site (photo, phone, listings).
realestate.com.au and Domain agent profiles add reviews, sales numbers and suburbs, but the agent cannot design them.
None give the agent a choice of modern designs that they then edit themselves.

Built:
- Six agent templates, each with its own design and look: Curve, Split, Editorial, Dark, Minimal and Profile card.
- A new "Agent profile" section, shown first on every template. It has the agent's photo (initials if none), name,
  title and agency, a star rating "from N verified reviews", homes sold this year, median days to sell, homes for
  sale now, areas, and Call / Email / Book a time buttons. "Recently sold" section added.
- Agents choose a design in the website builder (Choose your design), preview it with their own details and use it;
  it arrives as a draft they edit and send for approval as before. The agency's own looks stay the agency's.
- Preview pages show example numbers, marked "Example figures in this preview", until the agent has real ones.
- On the agency's Our team section, each agent with a published website has a "See {first}'s profile" link.
- Demo: the Northbank agents get stock headshots (Unsplash licence, credits in public/images/agents/CREDITS.md) and a
  template each.

## Order and size

51.2 and 51.4 first (they are what testers and sellers feel most), then 51.3, 51.1, 51.6 and 51.5. Each is one
branch and one PR, green in CI before the next. About 2–3 working days in total.

## Questions for the owner

1. Pricing: should each agent have their own plan, and who pays: the agency, or the agent?
2. Photos: the minimum number of photos per listing.
3. Floor plan: required for which listings?
4. Approvals: should HQ only see the agencies' approvals, or also be able to approve them?
