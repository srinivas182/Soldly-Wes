# Sprint 3: AI Listing Studio I

Status: **approved by the owner, 8 December 2026, with all seven recommendations; hosting on DigitalOcean Sydney.**
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 3. Builds on Sprint 0 (listing model for
every category, media table, outbox), Sprint 1 (seller start from the price estimate) and Sprint 2
(packages, checkout and the approval queue).

## Goal

A private seller turns their draft listing into a complete, portal-ready listing on their phone
in about 15 minutes. They work through one form that adapts to the property, upload photos and
floor plans, and the AI writes the headline and description from facts they have confirmed, so
nothing is invented. A Listing Score shows how good the listing is and what single change would
improve it most. The same studio is used by agency staff editing listings on their storefront and
by approvers in the queue.

## What the requirement needs

From the scope (sections 4 Private seller, 7 Listings, 8 AI features, 16 Security) and the
Sprint 2 hand-over (approval pre-checks expect the seller to be able to fix what they flag):

1. One listing form for every category (residential, land, rural, commercial, business, rentals),
   showing only the fields that apply.
2. Photo, floor plan, document, video and virtual tour upload and management.
3. AI headline and description written from the listing's facts and photos.
4. A Listing Score with plain-language suggestions.
5. Sellers can edit and resubmit listings sent back by the approver; approvers can open the full
   studio, not only the three fields they can edit today.

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | The owner enters the property details, then goes to payment; the agency reviews and edits before approving. The listing system covers residential, rental, commercial, land, management rights and businesses, with unlimited photos, automatic resizing, drag-and-drop ordering and unlimited floor plans. AI suggestions for headings, descriptions and social posts are on the Premium plan only. | AI costs the agency extra and is not described as checking facts; nothing published about photo quality checks, a quality score or help for owners who have never written a listing. |
| **Buymyplace / PropertyNow** | The owner writes their own description, or pays for a professional copywriter, and is reminded of the state rules on displaying price. Features show as icons on realestate.com.au. | Good copy costs extra; no AI help or score; review by staff with no guidance in the form. |
| **Rex, VaultRE (agency CRMs)** | Rex's Smart Ad Content Generation writes ad copy from the listing record (address, features, type, price, views, size). VaultRE's "Magic" tools draft brochure copy and edit photos, including removing clutter. | Built for agents, not owners. Text generators only know what was typed, so copy reads alike across listings (Reapit's own article on "charming, well-appointed" sameness). Photo editing that removes or adds things now carries disclosure risk. |
| **realestate.com.au / Domain** | Consumer-side AI search, including a realestate.com.au app inside ChatGPT. | Listing creation for private sellers is not their product; but it raises the bar: listings need clear, factual, well-structured details to show up well in AI search. |

The legal backdrop matters for an AI studio. NSW will require disclosure of digitally altered or
AI-generated images in rental advertising from 2027, with fines of up to $22,000 for businesses,
and the Australian Consumer Law already forbids misleading listings everywhere. Soldly's AI must
describe, not embellish.

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 3.1 One listing form

- **P** One form for every category and both sale and rent. Choosing the property type sets the
  sections shown: bedrooms and bathrooms for homes; land size and zoning for land; area,
  zoning and lease details for commercial; business type and turnover range for businesses;
  bond and availability for rentals.
- **A** Starts filled in from the price estimate (address, property type, bedrooms, bathrooms,
  car spaces, land size where known), so the seller confirms rather than types.
- **A** Mobile-first steps (Property, Features, Price and sale method, Photos, Words, Review)
  with autosave on every change and a progress bar; the seller can leave and come back.
- **P** Sale method (private treaty, auction, expressions of interest, tender) and price display:
  exact price, range, "offers over" or hidden with a price for search filters.
- **A** State price rules shown next to the price field in plain words (for example, an advertised
  range in Victoria can be no more than 10% wide; each state's rules are checked before launch), and the price guide compared with the estimate.
- **A** Features as a checklist grouped by indoor, outdoor, eco and accessibility, matching the
  portals' feature lists so they appear as icons there.
- **P** Sellers can edit and submit again after "Changes needed"; while waiting for approval
  the listing is read-only. Agency staff and approvers open the same studio.

### 3.2 Photos, floor plans and documents

- **P** Drag-and-drop or camera upload of up to 50 photos (20 MB each), drag to reorder, choose
  the cover photo, add captions; up to 5 floor plans (image or PDF); YouTube or Vimeo video
  link; virtual tour link.
- **P** Automatic resizing into the sizes the storefront and portals use.
- **A** Location data and camera details stripped from every photo before it is stored or shown
  (privacy: a seller's photos must not reveal more than the listing does).
- **A** Instant feedback on each photo: too small for the portals, portrait where landscape is
  expected, very dark or blurry. (Full photo coaching is Sprint 4.)
- **A** "Digitally altered" flag on any photo the seller changed or styled, shown as a label on
  the photo, so listings are ready for the NSW disclosure rules and honest everywhere.
- **A** Documents with a visibility choice: private (approver only) or available on request.
  The state disclosure document (Section 32 in Victoria, contract in NSW, Form 2 in Queensland)
  is asked for by name in those states, which clears that approval pre-check.
- Files are stored privately in Australia (DigitalOcean Spaces, Sydney), served through signed links.

### 3.3 AI headline and description

- **A** Included in every package, Free included (Mantis keeps AI for Premium), with a
  fair-use limit of 30 generations per listing.
- **A** Facts first, never invented: the AI writes only from the confirmed facts in the form.
  It looks at the photos and suggests features it can see ("stone benchtops", "north-facing
  deck"), and the seller ticks the ones that are true before they are used.
- **A** Three headline options and a description structured for buyers and AI search: an
  opening line, the key facts, the home room by room, outdoor and location, and a closing line.
  Lengths fit realestate.com.au and Domain.
- **A** Tone choice (warm, straightforward, premium) and quick changes: shorter, longer, more
  about the location, plainer.
- **A** Wording checks on every draft and on the seller's own text: contact details,
  unverifiable claims ("best in the street"), discriminatory phrasing (for example who a home is
  "perfect for"), and price wording that breaks the state rules. These join the approval
  pre-checks from Sprint 2.
- **A** The seller always edits and approves the final text; nothing AI-written is published
  without their say-so, and the approver sees which parts were AI-written.
- Every generation is logged (inputs, output, model) for audit, without the seller's contact
  details in the prompt.

### 3.4 Listing Score

- **A** A score out of 100 on the studio, the seller's dashboard and the approval queue, made of:
  required details (30), photos (25: number, size, cover photo, variety of rooms), words (20:
  length, structure, wording checks), price guide (10), floor plan (10), features (5).
- **A** One "next best fix" at a time ("Add a floor plan: +10"), not a wall of warnings.
- **A** The score never blocks submission; it guides the seller, and the approver sees it next to
  the pre-checks.

## Data and design

Changes to `listings`: sale method and price display fields already exist; add `zoning`,
`lease` details (JSON), `business` details (JSON), `listing_score`, `ai_assisted` (which fields).
`listing_media`: add `variant_paths` (JSON), `checks` (JSON), `visibility` for documents.
New tables: `listing_ai_generations` (listing, kind, inputs hash, output, model, tokens, user),
`listing_photo_suggestions` (feature, confidence, confirmed).

Code: `app/Domain/Listing/Studio` (form schema per category, autosave, submission),
`app/Domain/Listing/Media` (upload, resizing with GD, metadata stripping, checks),
`app/Domain/Ai` (model client behind an interface so tests never call a real model; prompt
templates; wording checks; usage limits), `app/Domain/Listing/Score`.

Hosting is DigitalOcean in Sydney (SYD1): app servers, managed PostgreSQL and Valkey, and Spaces
for files. Spaces speaks the S3 protocol and Bedrock is reached over HTTPS from DigitalOcean. As in
Sprint 2, Composer packages cannot be installed in the build environment, so the request signing
(AWS Signature V4, used by both Spaces and Bedrock) is written in-house on Laravel's HTTP client,
with tests. The AI client sits behind an interface, so a second provider can be added later
without touching the studio.

Fix carried from Sprint 2: the "required details" pre-check decides whether bedrooms are needed
from the property category, not the property type.

## Decisions needed from the owner

1. **AI model and where it runs.** (a) **Claude on Amazon Bedrock, Australian routing**: requests
   are processed only in the Sydney and Melbourne regions, matching our Australian data rule.
   (b) A model API outside Australia (faster to start, but data leaves the country). (c) OpenAI
   models on Bedrock, which from Australia are offered with global routing only.
   **Recommendation:** (a), with a Haiku-class model for checks and suggestions and a
   Sonnet-class model for writing, to keep cost per listing to cents.
2. **AI for every package, Free included,** with 30 generations per listing.
   **Recommendation:** yes; it is our clearest edge over Mantis's Premium-only AI.
3. **Features seen in photos, confirmed by the seller.** **Recommendation:** yes; it makes the
   copy specific without inventing anything.
4. **No AI photo editing in this sprint** (no virtual staging, no object removal).
   **Recommendation:** agreed; if it is ever added, every edited photo carries the
   "digitally altered" label automatically.
5. **Storage:** a private DigitalOcean Spaces bucket in Sydney with signed links (the Spaces CDN
   can be switched on at launch). **Recommendation:** yes.
6. **Limits:** 50 photos (20 MB each), 5 floor plans, 10 documents per listing.
   **Recommendation:** yes, editable by the super admin.
7. **The Listing Score guides but never blocks submission.** **Recommendation:** yes.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 3.1 | `sprint-3.1-listing-form` | Adaptive form for every category, autosave, price rules, features checklist, editing and resubmitting, studio for agencies and approvers |
| 3.2 | `sprint-3.2-media` | Photo, floor plan, document, video and tour upload; resizing; metadata stripping; photo checks; altered-photo label; Spaces storage in Sydney |
| 3.3 | `sprint-3.3-ai-copy` | Bedrock client, photo feature suggestions, headline and description, tone and quick changes, wording checks, usage limits, audit log |
| 3.4 | `sprint-3.4-listing-score` | Score, next best fix, score in dashboard and approval queue; verification against this spec |

## Out of scope (later sprints)

Photo coaching, brochures, social images and public listing pages (Sprint 4); sending listings to
portals (Sprint 5); inspections and enquiries (Sprint 6); AI photo editing (not planned).

## Acceptance checklist

- [x] Sellers complete a listing for any category on a phone, with autosave
- [x] The form starts from the price estimate and shows only the fields that apply
- [x] Photos, floor plans, documents, video and tour links upload, reorder and display; location
      data is stripped; files stay in Australia
- [x] AI headline and description use only confirmed facts; seller confirms photo features
- [x] Wording checks run on AI and seller text and appear in the approval pre-checks
- [x] Listing Score and next best fix shown to sellers and approvers
- [x] Sent-back listings can be edited and resubmitted; agencies and approvers use the studio
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item (AI and storage faked);
      CI green; each sub-sprint merged before the next starts

## Completion record

Delivered in PRs #37 (3.1 studio form), #38 (3.2 media), #39 (3.3 AI writer) and the 3.4 PR
(Listing Score). The suite has 344 PHP tests and 67 frontend tests, green on SQLite and PostgreSQL.

How each checklist item was verified:

- **Studio form**: `ListingStudioTest` covers autosave, the form changing with the category, price
  modes, state price rules and who may edit. The studio opens from the draft that the price
  estimate created (`SellerStart`).
- **Media**: `ListingMediaTest` covers resizing, upright rotation, metadata removal (photos are
  re-encoded, so GPS data is dropped), photo checks, limits, order, cover, floor plans,
  documents, links, signed links only, and Spaces signing for the Sydney region.
- **AI writer**: `ListingAiTest` covers confirmed facts only, seller-confirmed photo features, the
  30-request limit, no seller details sent to the model, and the AI-written badge for approvers.
- **Wording checks**: run on AI and seller text, and shown as the seventh approval pre-check.
- **Listing Score**: `ListingScoreTest` covers every part, the next best fix, land and businesses,
  rentals, the stored score, seller home and the approval queue.
- **Send-back loop**: `ApprovalQueueTest` sends a listing back, edits it in the studio and resubmits.

Decisions taken during the build:

- Pre-checks and the Listing Score inform the approver and the seller; they never block submission.
- No new packages: AWS Signature V4, the Spaces client and the Bedrock client are written in-house
  and tested against Amazon's published examples.
- With `AI_DRIVER=none` the writer is hidden and sellers write their own text; with
  `SOLDLY_MEDIA_STORE=local` files stay on the server's disk behind signed links.

Waiting on the owner before launch (in addition to the Sprint 2 list):

1. AWS account with Bedrock access in Sydney, model access for Claude Sonnet and Haiku, and keys
   (`AI_DRIVER=bedrock`, `BEDROCK_ACCESS_KEY_ID`, `BEDROCK_SECRET_ACCESS_KEY`). Confirm the model IDs in
   `config/ai.php` against the Bedrock console.
2. A DigitalOcean Spaces bucket in SYD1 and its keys (`SOLDLY_MEDIA_STORE=spaces`, `SPACES_KEY`,
   `SPACES_SECRET`, `SPACES_BUCKET`).
