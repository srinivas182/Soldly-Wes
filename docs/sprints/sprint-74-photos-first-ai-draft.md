# Sprint 74: the listing drafted from the photos

Requested by Wes (2 January 2027) through Srini: "people add photos, based on that a compelling headline, description and
other details should be filled by AI ... two options, draft with AI or write it myself ... very easy, smooth, 100% intuitive".
Srini approved the journey in the Wes update of 2 January and asked for it to be built in full ("no short cut").

## 1. What the market does

| Who | What it does | Where it falls short |
| --- | --- | --- |
| Mantis (private sales) | Owners list their property with photos and their own words. | No AI drafting found on its private-sales page. |
| Rex (agents) | AI ad copy in one click from the listing's data. | Works from typed data, not the photos; agents only. |
| Restb.ai (US, through MLS vendors) | Reads listing photos for 300+ features and writes a description. | US, sold to MLSs and vendors, not private sellers. |
| Cloze (US CRM) | Description wizard from uploaded photos. | A step inside a CRM; description only. |
| realestate.com.au, Domain | Listings come from agents' CRMs. | No private seller writer. |

## 2. What we built (74.1)

1. **Photos first.** A new private seller listing (no photos, headline or description yet) opens on "Photos and documents".
   The step order is kept (Srini, Sprint 71.9: photos just above the headline and description), so returning sellers and
   agents are not moved.
2. **One big button: "Draft my listing with AI"**, with "I'll write it myself" beside it. It needs at least one photo.
3. **What it is doing, as it does it:** looking at the photos, naming the rooms, spotting features, choosing the cover,
   writing three headlines, writing the description, checking the wording (a live list; no motion if reduced motion is set).
4. **Everything filled in and saved** in one request (`ListingWriter::draftListing`): three headlines (the first is used),
   the description room by room in photo order, features from the allowed list, finish highlights, each unnamed photo's
   room, the cover photo moved to the front, and bedrooms, bathrooms and car spaces only when the seller has not entered them.
5. **Nothing made up.** The same writing rules as the AI writer; anything taken from the photos that the facts don't show,
   and every count from photos, is listed under "Check this". Keep ticks it off; Remove clears a count, or takes a finish
   out of the highlights and rewrites the headline and description without it (`checkDraft`).
6. **Pick a headline** from the three; **ask for changes** with quick choices (Warmer, Shorter, More about the kitchen,
   More about the outdoor area) or in their own words (`revise`). Each rewrite is saved and marked as AI-written for the approver.
7. **Draft it again** and **See and edit the headline and description**. Every request counts toward the per-listing AI
   allowance (HQ setting); the wording checks and HQ approval are unchanged.

Routes: `POST {area}/listings/{id}/ai/draft`, `ai/draft/check`, `ai/draft/change` for the seller and admin studios.

## 3. Tests

- `tests/Feature/Listing/ListingAiTest.php`: drafting fills and saves everything, never replaces the seller's counts,
  names rooms, moves the cover; needs photos; keep and remove in one tap; asking for a change.
- `resources/js/components/soldly/ai-draft.test.tsx`: needs a photo, progress while working, pick a headline,
  remove, ask for a change, errors shown.

## 4. 74.2: from the live test and Srini's review (2 January)

Srini rated 74.1 and asked for it to be "wow: no leader has this". From the live run:

1. **The home, not the furniture.** The live draft described a sofa, cushions and artwork. The writing rules now say to
   describe the property itself (rooms, light, layout, finishes, fixtures, outdoor areas) and never furniture, decor or
   belongings, for every AI draft (the AI writer too).
2. **At most five things to check**, counts first, about the home itself, never notes about the photos (the live list had 8).
3. **Offered the moment the photos are in.** A bar at the bottom of the screen: "Your 5 photos are in. Want AI to write your
   listing from them?" with "Draft my listing now" and "Not now". It scrolls to the card as it starts.
4. **As buyers will see it, then "Looks good".** Straight after a draft the real buyer page (the preview) shows inside the
   card, refreshed after each change, with "Looks good", which goes on to the review. It can be hidden.
5. The progress list reads down each column.

Tests: `ListingAiTest` (five to check, furniture rule), `ai-draft.test.tsx` (the bar, the preview and Looks good).

## 5. 74.3: the phone preview

On a phone the card is narrower than any phone screen, so the buyer preview was squeezed and its top bar crowded. It is now
drawn at phone width (390 px) and scaled to fit the card. Test: `ai-draft.test.tsx`.

## 6. After QA (2 January 2027)

QA found that opening a new listing on Photos felt like skipping ahead. Srini agreed (my advice): every listing opens on page 1
(Property), and a new seller listing (no photos, headline or description) shows "Let AI write your listing" at the top of it,
with "Add photos" (to the Photos step) and "Skip this, I'll fill it in myself" (remembered for that listing on that browser).
The bar when photos are in, the draft, "Check this", the preview and "Looks good" are unchanged. Test: `studio.test.tsx`.
