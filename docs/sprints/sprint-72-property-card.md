# Sprint 72: Property Card

Status: **approved by Srini on 1 January 2027, with five corrections (below, section 0)**. Built in order 72.1 to 72.9;
Srini's yes is needed again before 72.8 and before 72.9. After each sub-sprint: preview picture, what the leaders do,
their gaps and the rating, and tested on the live site before it is called done.

Wes asked for a Property Card: the owner's own record of their home, room by room, in photos. It is built and tested in
Social Real Estate (SRE, stage, 1 Jan 2027). Soldly builds its own, in its own code and look. Private sellers first;
agents starting a card at an appraisal comes after. Sending a card to SRE is the last sub-sprint, behind a switch that
is off. Soldly works fully without SRE. The Property assessment for buyers stays in SRE and is not built here.

Source: "Soldly Property Card" pack from Srini (message for the Soldly chat, SRE test report of 1 Jan 2027, two picture
sheets). Decisions already made by Srini on 1 Jan 2027: free for everyone; AI reads brand and model from a label photo
only when the owner presses the button and only after the serial number is covered; the agent who starts a card shows
as "your agent" and the owner can change it; modern, photos first, small forms; SRE and Soldly each work when the other
is down.

## 0. Srini's corrections (1 January 2027)

1. **The serial-number promise** is "AI never sees your serial number." An owner may type the serial into the card or
   keep the label photo, so "never leaves the phone" is not always true and is not used anywhere.
2. **72.1** deletes every file when the owner removes the home, as well as when the account is closed.
3. **No "no leader has"** in any text or page until Rex, VaultRE and AgentBox are checked (72.1).
4. **72.9 what SRE takes** (changed by Srini, 1 Jan 2027, 14:23). Homes with these types: House, Unit, Apartment,
   Townhouse, Villa, Duplex, Terrace, Studio, Flat, Acreage, Block of units, Retirement, Serviced apartment, Warehouse
   conversion, Other. Commercial places with these types: Offices, Retail, Industrial / Warehouse, Showrooms / Bulky
   goods, Hotel / Leisure, Medical / Consulting (the card's commercial types are exactly these). A room's own lines go
   as `"extras": [{"name": "Skirting", "value": "Oak, 120 mm"}]`, 20 at most. Receipts and label photos are still not
   sent; the seller is told before saying yes.
5. **72.9 order:** send every photo first; show the link to the seller only after that.

Handing the card to the buyer at settlement stays for later: Wes decides.

## 1. What Soldly has already, and what is missing

| Need | Soldly today | Reuse or build |
|---|---|---|
| Owner's home, address, beds, baths, land | Seller listing and price estimate (address, rooms, land) | Reuse: a card starts from the seller's listing or estimate, nothing typed twice |
| Photos with the place taken out | `Listing\Media\ImageProcessor` re-encodes every photo, which drops EXIF (location, camera); sizes and quality checks | Reuse as is |
| Encrypted files, never on a public address | `Vault\Vault`: files encrypted with `Crypt` on the private disk in Sydney, virus scan, read through the app | Reuse the pattern (card files on the same private disk, encrypted) |
| Encrypted fields (price, serial) | Laravel `encrypted` casts used across the app | Reuse |
| AI that reads a picture | `Ai\AiClient` takes base64 images; Claude API direct (owner decision 13 Dec 2026), Australian routing rules | Reuse; new prompt for labels |
| A switch, off at first | `Shared\Features\FeatureManager` (HQ turns features on and off) | New key `property_card`, and `property_card_sre` for 72.9 |
| PDF with photos | `Marketing\Templates\PdfDocument` (own PDF writer: text, JPEG photos, links) | Reuse |
| Links for people without an account | 40-character tokens already used (contracts, conveyancers) | Reuse the pattern; new helper link table |
| Keep search engines out | `X-Robots-Tag: noindex` header used on demo pages | Reuse on helper pages |
| Yearly reminder | Scheduled jobs (buyer alerts' yearly "still looking?") | Reuse the pattern |
| Feeding the listing | Listing Studio (features, photos, description), drafts | Reuse: "Use it in my listing" fills a draft |
| Agent at an appraisal | `Leads\Models\Appraisal` (agent, pipeline deal, checklist) | Reuse: start a card from an appraisal |
| Signed messages to SRE | Webhooks signed `Soldly-Signature: t=…,v1=…` (HMAC SHA-256 of `t.body`) with SRE's partner-app secret | Reuse the same signer and secret |
| Account closed, home removed | Account delete in Settings | Add: delete every card file when the account is closed and when the owner removes the home |

**Missing, to build:** the card itself (rooms, surfaces, sizes, appliances, plan), the room drawing, material pictures,
the label reader with the black bar, helper links, the insurer PDF, "use it in my listing", the yearly check, the agent
hand-over, the SRE send. Also five commercial features the listing lacks: CBD access, Fit-out funding, Freeway access,
Lease incentives, Outdoor space (Boardroom, Shower facilities, Loading docks and Signage options exist).

## 2. What the leaders do (checked 1 Jan 2027), where they fall short, and how we do better

| Who | What they offer owners for this job | Where it falls short |
|---|---|---|
| **Mantis** | Public feature list covers listings, 60+ portal uploader, proposals, vendor reports, offers, trust accounting, property management. Condition reports exist, but for tenancies. | No owner's record of their own home. |
| **Buymyplace** | Up to 35 photos, 2 floor plans and video on the listing; photography and floor-plan redraw to buy. | Everything is for the ad; nothing the owner keeps before or after selling. |
| **realestate.com.au** | Property Owner Dashboard: realEstimate value, market trends, AI assistant on value; owners can ask to update beds, baths, cars, floor and land area, type and year built. | Value tracking, not a record of the home: no rooms, surfaces, appliances, warranties or insurer file. |
| **Domain** | Domain for Owners / My Properties: estimated value, demand, local activity; owners can update property attributes, which do not flow to the public profile. | Same gap as REA. |
| **HomeZada** (US) | Room-by-room home inventory with templates, AI photo recognition, PDF for insurers, value by room. | US product, subscription, not tied to selling in Australia; no helper links; no serial protection. |
| **Centriq** (US) | Photo of an appliance label brings make, model, manuals, recalls; warranty and cost notes; transfer on sale. | Appliances only: no rooms, sizes or surfaces; label photos are sent whole, serial included. |
| **SRE Property Card** | The benchmark: everything in section 3, rated 9.3 by SRE's own team. | Separate from selling in Soldly; label covered in the page, then the covered picture is sent; helper additions land straight in the card. |
| **Rex** (checked 1 Jan 2027) | Rex Hub: a vendor portal opened by a secure link, showing the campaign's progress and vendor reports; appraisal pipeline for agents. | For the agency's campaign; not a record the owner keeps of rooms, surfaces or appliances. |
| **VaultRE** (checked 1 Jan 2027) | Agent app adds an appraisal with type, status, class, location, particulars, appraisal details, owners and photos. | Agent-side property file; the owner does not keep or control it. |
| **AgentBox** (checked 1 Jan 2027) | Vendor management from appraisal to sale; digital proposals. | Same: the agency's view of the vendor, not the owner's record. |

**How Soldly does better** (each point is a build item below):
1. **Nothing typed twice.** The card starts from the seller's listing or price estimate; the card's sizes, surfaces and
   "stays with the home" go back into the listing draft. (On the public pages of all nine leaders checked on 1 Jan 2027, we found no owner-kept
   record of the home that feeds the seller's listing. Pages and help text still avoid saying "no leader has".)
2. **AI never sees your serial number.** The black bar is burned into the picture in the browser; only that covered
   picture is sent to AI and it is not kept. An answer that looks like a serial (nine or more digits) is dropped.
3. **Helpers can't change your card behind your back.** What a helper adds shows "Added by Tom", and the owner keeps or
   removes it with one tap.
4. **Warranties remembered.** A note 30 days before a warranty ends, plus the yearly "Is your Property Card still right?".
5. **Honest PDF.** "It can help with your insurer", never "accepted" or "valuation"; with or without prices and serials.
6. **Free, private by default, WCAG 2.2 AA:** material pictures always carry a word, every step works by keyboard.

**Our rating (our own, like SRE's): 9.4 of 10.** Parity with SRE (9.3) on rooms, surfaces, appliances, labels,
helpers, PDF and agent hand-over; plus the listing tie-in, AI never seeing the serial number, reviewable helper
additions and warranty reminders. What keeps it from 10: no replacement-price source yet (needs a data source), and
no insurer offers (needs a lawyer first), the same gaps SRE lists.

## 3. Recommendation, and what we do differently from SRE

Build it, in nine small sub-sprints, private sellers first, all behind `property_card` (off). Differences from SRE:

| SRE | Soldly | Why |
|---|---|---|
| Card starts from an address | Starts from the seller's listing or estimate; a new address is still possible | Sellers already gave us the home; asking again is the friction Wes wants gone |
| Covered label picture is made in the page, then sent | The bar is burned in on the device; the original label photo is uploaded only if the owner keeps it (then encrypted) | We can say plainly: "AI never sees your serial number" |
| Helper additions go straight in | Marked "Added by …", one tap to keep or remove | The owner stays in charge of their record |
| "Sell this home: nothing to type again" | "Use it in my listing": chosen photos, features, room sizes and what stays go into a **draft**; prices, serials and notes never | Soldly has the Studio; live listings change only through a draft and HQ's check |
| Yearly check | Yearly check plus 30-day warranty notes | Gives a reason to come back |
| Room drawn in its real shape | Rectangle drawn to scale from long × wide; other shapes give the area only | Honest and simple on a phone; the area is what insurers and buyers use |

Later, not in this sprint (ask Wes): hand the card to the buyer at settlement (appliances, manuals, warranties, no
prices); replacement prices; insurer offers.

## 4. Sub-sprints (one branch and one PR each)

All behind the HQ switch `property_card`, off. Every one adds tests; the seven tests Srini listed are covered by 72.1,
72.4, 72.5, 72.6, 72.7 and 72.9.

### 72.1 The card and its rooms (foundation)
- Tables: `property_cards` (owner, optional listing, address, category, type, beds, baths, cars, land and house m²,
  front photo), `property_card_rooms` (kind, own name, order, sizes, surfaces), `property_card_files` (encrypted,
  private disk). Appliances (72.3), helper links (72.5) and the rest of the fields come with their sub-sprints.
- Switch `property_card`: off on the real site (`FEATURE_PROPERTY_CARD`), on in the demo so the team can test.
- Only the owner opens a card or a file: everyone else, staff and HQ included, gets 404 (policy + test).
- New card from the seller's listing or estimate, or an address; rooms made at once from beds and baths
  (Entrance, Living, Kitchen, Primary bedroom, Bedroom × n−1, Bathroom × n, Laundry).
- The card page: large front photo, ring with how much is done, one "Next" line, room tiles; saves by itself.
- "Property Card" in the seller menu. Delete every file (photos, receipts, label photos) when the owner removes the
  home from the card, and when the account is closed.
- Rex, VaultRE and AgentBox checked on 1 Jan 2027 and added to section 2.

### 72.2 A room
- Photos (metadata dropped), long × wide × ceiling in metres with a to-scale drawing and the area in it, or the area only.
- Floor, walls, benchtop (kitchen, bathrooms, laundry) from material pictures, each with a word; "Something else" takes
  own words. Lists as in the pack (section 4 of Srini's message).
- "More about this room", closed at first: heating and cooling, windows (type, covering, size, locks), ceiling, storage,
  own lines (a name and a value, such as "Skirting" and "Oak, 120 mm", 20 at most), notes. Copy a room (size and surfaces, not photos or notes). Add, rename, reorder, remove rooms.

### 72.3 Appliances and the home
- A thing: name, brand, model, runs on, price (encrypted), month bought, warranty until, serial (encrypted), receipt
  (encrypted file), stays with the home. A pin on the room photo.
- The home: size, features (commercial features only for commercial), hot water and power, plan.

### 72.4 Read the label
- Photo of the label, drag the black bar over the serial (bigger, smaller), "It is covered. Read the label".
- The bar is burned in on the device; only the covered picture goes to the Claude API; not kept; nine-plus digits in a
  row in the answer are thrown away. Free (no AI credits); rate-limited. "I'll type it" always there.
- Tests: the picture sent has the bar; a serial-like answer is dropped; nothing is stored.

### 72.5 Get help by link
- Who helps, what they are (photographer, trade, family, other), which rooms, 1, 7 or 30 days. Token of 40 random
  characters; ends by itself; "End it" now; `noindex`; no account.
- The helper sees the address and, for the chosen rooms only, sizes, surfaces and what they added. Never the owner's
  photos, prices, serials, notes or other rooms.
- What they add is marked "Added by …"; keep or remove. Tests: other rooms 404; nothing after the end.

### 72.6 A PDF for the insurer
- Every room with photos, sizes and surfaces, and every appliance; switch "Prices and serial numbers".
- Footer: "Your own record. It can help when you talk to your insurer. It is not a valuation." Test: without prices,
  no price and no serial anywhere in the file.

### 72.7 Into my listing, and once a year
- Choose photos, features, room sizes and what stays; goes only into a draft (new or existing); prices, serials and
  notes never. Test: nothing private in the listing.
- Yearly "Is your Property Card still right?", and 30 days before a warranty ends.
- The five missing commercial features in the listing's feature list.

**Built (72.7).** "Use it in my listing" on the card: the owner picks photos and ticks features,
room sizes and what stays; it goes into one of their own draft listings only (404 for a live
listing or someone else's). Photos are copied through the listing media library (the same checks
and no repeats). Features are merged, only from the listing's own list. Room sizes and "Included
with the home" are one paragraph each in the description, replaced on the next send, never added
twice. Prices, serial numbers, notes and things that do not stay never go (test). Commercial
features (boardroom, loading docks and seven more) are now their own group, shown only on a
commercial listing. Once a year: an email when a card has not changed in a year, with warranties
ending in the next 60 days; a warranty email 30 days before it ends, once. Both stop when the
switch is off. Tests: ListingAndRemindersTest (5), listing-dialog.test.tsx (2).

### 72.8 An agent starts a card at an appraisal (agencies)
- From an appraisal: owner's name and email, address; tick "The owner said yes"; walk through; "Send it to the owner".
- The owner signs in with the same email: "Yes, this is my home" makes it theirs and the agent can no longer open it;
  "No" deletes it; no answer deletes it after 60 days. The agent shows as "Your agent"; the owner can change or remove
  it, and the agent is not told.

**Built (72.8).** On a seller prospect, "Property Card" > "Start a Property Card": the owner's name and email, the
address (filled in from the prospect), home or commercial and the type, and "The owner said yes" (required). The card
opens in the agent's own back office with "You're filling this in for …"; the agent adds rooms, photos, sizes and
appliances with the owner. Never for the agent: helpers, the PDF, a listing. "Send it to the owner" emails the owner
(again after "Change the email"). The owner signs in with that email, once confirmed, and sees "Is … your home?":
"Yes, this is my home" makes it theirs and the agent gets 404 from then on; "No" deletes it with every file; with no
answer it is deleted 60 days after it was sent (daily job). The owner sees "Your agent: …" and can change it (by an
agent's email) or remove it; the agent is not told and never opens the card. Another agent in the same agency and HQ
get 404. An owner with a card, or one waiting for them, gets the seller area. Tests: AgentCardTest (5),
agent-start.test.tsx (3).

### 72.9 Keep my card on SRE too (switch `property_card_sre`, off)
- The button shows for homes and commercial places of the types in section 0, correction 4.
- A room's own lines are sent as `extras` (name and value, 20 at most).
- Before the yes the seller reads what is not sent: receipts and label photos.
- Button "Keep my card on SRE too", with the yes in these words: "Send my Property Card, with photos and prices, to
  Social Real Estate. I open it there with my own sign-in." Time of the yes kept.
- `POST /soldly/cards` and `POST /soldly/cards/{id}/photos` (one photo each, 60 at most), signed with the existing
  `Soldly-Signature` and SRE's partner-app secret. Every photo is sent first; the link is shown to the seller only
  after the last photo is in. The same `id` again gives a new link.
- SRE off or down: "Social Real Estate isn't taking cards right now. Your card here is safe." Test with SRE failing.

**Built (72.9), switch `property_card_sre` off everywhere (the demo too).** With the switch on, the owner (never an
agent holding a card) sees "Keep my card on SRE too". The dialog lists what goes (the home, every room with sizes,
surfaces, own lines as `extras` (20 at most) and notes, up to 60 photos, appliances with prices and serial numbers) and
what is not sent (receipts, label photos, and what a helper added that the owner has not kept), then the yes in the
agreed words; its time is kept. In the background: `POST /soldly/cards`, then each photo (`POST
/soldly/cards/{id}/photos`, the front with `room: null`, then the rooms'), all signed with `Soldly-Signature` and SRE's
partner-app secret. The link shows only after the last photo is in, until `ends_at`. Sending again makes a new link.
SRE off (404), a wrong signature (401), down (5xx, no answer) or a photo that fails: "Social Real Estate isn't taking
cards right now. Your card here is safe." A 422: "couldn't take your card as it is". The card in Soldly is never
changed. Privacy page updated. Tests: SreCardTest (5), sre-dialog.test.tsx (2). To ask SRE: confirm the front photo
with `room: null`, and `heating` sent as one line (e.g. "Reverse cycle, Ceiling fan").

## 5. Previews

`docs/sprints/previews/property-card-phone.png` and `property-card-computer.png` (Soldly look: cream, green, gold ring;
real photos from Unsplash, free under the Unsplash License).

## Built

**72.1 (#438, #439), 1 Jan 2027.** Card from the seller's listing or an address; first rooms from bedrooms and
bathrooms; gold ring and one Next line; front photo re-encoded, encrypted, served only to the owner and never kept by the
browser (found in the live test: `no-store`). One card's pages sit outside the seller gate, so another seller, an agent,
HQ support and a super admin get 404. Removing the home or closing the account deletes every file. Tests:
PropertyCardTest (11), property-card.test.tsx.

**72.2, 1 Jan 2027.** A room: up to 20 photos; long × wide × ceiling with the room drawn to scale, or the area only;
floor, walls and benchtop (kitchen, pantry, bathrooms, laundry) from pictures or own words; More about this room
(heating and cooling, window frames, covering, size and locks, ceiling, storage, own lines as name and value up to 20,
notes encrypted in the database); copy a room (size and surfaces, not photos or notes); room before and next room;
saves by itself. Tests: RoomTest (6), room.test.tsx.

**72.3, 1 Jan 2027.** Appliances: name (suggestions as you type), brand, model, runs on, price and serial number
(encrypted in the database), month bought (not in the future), warranty until, receipt (PDF kept as it is, a photo
re-encoded; both encrypted), stays with the home; a numbered pin on the room's photo (only a photo of the same card;
the pin goes when the photo goes). Removing a room keeps its appliances. The home: features in the listing's own groups
and keys (commercial features only for a commercial place), hot water, power (solar panels, home battery, mains or
bottled gas, car charger) and plan (keep, sell, lease). Tests: ThingTest (7), room.test.tsx.

**72.4, 1 Jan 2027.** Read a label: a photo of the label, a black bar dragged (or moved with the arrow keys) over the
serial number and burned into the picture on the owner's device, one press. The server checks a solid black bar is in
the picture and refuses it otherwise, re-encodes it (no place or camera), sends only that picture to the Claude API
(checker model), keeps nothing, and throws away any answer with nine or more digits in a row. Free; 10 a minute, 40 a
day per owner; "I'll type it" always there; a kind message when AI is off. The result opens the appliance form with
"Check the words, then add the price". Privacy page updated. Tests: LabelTest (5), label-reader.test.tsx.

**72.5, 1 Jan 2027.** Get help: the owner names the helper, says who they are (photographer, trade, family, someone
else), chooses rooms and 1, 7 or 30 days, and gets a link of 40 random characters (stored as a hash for lookup and
encrypted so the owner can copy it again; ten open at most). The helper's page needs no account, sends `noindex` and
no referrer, and shows the address and, for the chosen rooms only, sizes, surfaces and what the helper added: never the
owner's photos, prices, serial numbers, notes or other rooms. A helper adds photos and appliances and fills in sizes and
surfaces that are still empty (the owner's own words stay). Everything they add is marked "Added by …"; the owner keeps
or removes it. "End it" ends a link at once; it also ends by itself. Taking the home away deletes its links. Tests:
HelperTest (7), help.test.tsx.

**72.6, 1 Jan 2027.** Take it as a PDF: the front photo, the home's facts, hot water, power and features, then each
room with up to three photos, size, surfaces, more and own lines, and each appliance (rooms not filled in yet take one
line). One switch, "Prices and serial numbers" (on by default; an insurer asks for them, a trade does not): off, no price
and no serial number is anywhere in the file. Notes never go in it. Every page says: "Your own record of your home. It
can help when you talk to your insurer. It is not a valuation, and each insurer decides for itself." With prices, it
totals what was paid, saying it is not what it costs to buy them again. Made on request, never stored; owner only.
Tests: PdfTest (4), property-card.test.tsx.
