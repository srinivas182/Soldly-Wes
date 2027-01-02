# Sprint 76: Property Card updates from the minutes of 2 January 2027

Source: "Soldly Minutes of Meeting" (2 January 2027), Property Card updates 1 to 3. Srini approved the proposal the same
day, with my recommendations: the photographer gets a link, no account; it works for some days and the owner can send a new
one (which ends the old one) so it is not misused.

## 1. What the market does

| Item | Market | Where it falls short |
| --- | --- | --- |
| Many photos at once | Home-inventory apps (for example Encircle, Sortly) take many photos; listing tools (realestate.com.au, Domain agent tools) take bulk uploads. | Photos land in one pile; sorting into rooms and captioning is by hand. |
| Appliance value | Insurers and inventory apps ask the owner to type a value. | Owners rarely know today's value; nothing explains the number. |
| Photographer delivery | Agents get photos by download link or Dropbox from the photographer, then upload them again. | Extra steps; links never end. |

## 2. Plan

- **76.1** (this PR): "Add all your photos at once" on the card. Photos upload 8 at a time with progress; each batch goes to the
  AI with the card's rooms and the room kinds it can add; it suggests the room (or a new one), a caption (8 words) and a note
  (25 words, only the property: no people, documents, screens or valuables) and whether the photo is an appliance label.
  Photos wait as "unsorted" until the owner confirms: "Check where they go" shows each photo with its suggested room (or
  "Choose a room"), caption and notes to change, "Don't keep this photo", and "Put them in their rooms". New rooms are made
  as needed; a room keeps its 20-photo limit. Captions and notes are encrypted and show on the room page. Without AI the
  photos still wait and the owner picks each room.
- **76.2**: add an appliance, and AI estimates today's value from the photo, condition and purchase year, as a range with its
  reasons, marked as an estimate the owner can change.
- **76.3**: the photographer link: per card (and listing), no account, ends after 7 days (HQ setting), a new link ends the
  old one, can be ended at once, a cap on photos and size, photos wait for the owner to add them, and who sent what is shown.

## 3. Built

- 76.1: migration `2027_06_19_001200_property_card_photo_sorting`, `App\Domain\PropertyCard\PhotoSorter`,
  `CardPhotosController`, `photo-sorter.tsx` on the card page, captions and notes on the room page.
  Tests: `PhotoSortingTest` (3), `photo-sorter.test.tsx` (2).
- 76.2: migration `2027_06_19_001300_property_card_appliance_value`, `App\Domain\PropertyCard\ApplianceValuer` (condition
  from Like new to Not working; the photo, brand, model, year bought and price paid go to the AI with typical useful lives;
  a range rounded to $10, never above the price paid, encrypted, dated), `ThingController::value` (JSON for the appliance
  window), `value-estimate.tsx` in the appliance window. Tests: `ApplianceValueTest` (4), `value-estimate.test.tsx` (2).
- 76.3: the Sprint 72.5 helper link already lets a photographer (no account, 1, 7 or 30 days, ended by the owner) add photos
  room by room. Added: "Send all your photos at once" on the helper's page (8 at a time, AI-sorted, into the owner's
  "Check where they go" list marked "From Sam Lee (photographer)"; up to 80 photos per link; the owner's check makes them
  the owner's); `POST /card-help/{token}/photos/bulk` also works for photography platforms (multipart `photos[]`, JSON
  reply) while the link is live; "Send a new link" ends the old link and makes a new one for the same person and rooms for
  7 days. Tests: `PhotographerLinkTest` (3), `send-all-photos.test.tsx` (2).
- After the live test (2 Jan 2027): captions named furniture ("sofa, armchairs"). The sorter's rules now say to describe the home, never the furniture, decor or belongings, as the listing draft does (Sprint 74.2).
