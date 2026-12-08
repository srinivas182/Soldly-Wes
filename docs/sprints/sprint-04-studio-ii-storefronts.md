# Sprint 4: AI Listing Studio II and storefronts

Status: **approved by the owner, 8 December 2026, with all eight recommendations.**
Backlog entry: `docs/backlog/sprints-01-15.md`, Sprint 4. Builds on Sprint 1 (storefront engine,
host routing, SEO and AEO), Sprint 2 (agency onboarding, brand step, approvals) and Sprint 3
(listing studio, media, AI client, Listing Score).

## Goal

Once a listing is approved, everything needed to market it exists without anyone opening a design
tool: a fast public listing page on the storefront, a print-ready brochure, social images in every
common size and signboard artwork, all in the storefront's own brand and all updated when the
listing changes. Before approval, photo coaching helps the seller get the photos right first time.
Each agency gets a real storefront (home, listings, team, about, contact) that it brands itself in
a few minutes.

## What the requirement needs

From the scope (sections 3 Agency, 4 Private seller, 7 Listings, 8 AI features, 12 Marketing,
15 SEO, 16 Security, 17 Accessibility) and the Sprint 1–3 hand-overs:

1. Photo coaching and quality checks beyond the Sprint 3 basics (size, dark, blurry).
2. Templates v1: listing page, brochure, social image (and, from the Mantis benchmark, sign artwork).
3. Public listing pages, which do not exist yet: approved listings are not visible to buyers.
4. Agency storefront v1 and the storefront branding editor deferred from Sprint 1.
5. Buyers must be able to enquire from a listing page (the full inbox is Sprint 6).

## What the market leaders do and where they fall short

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| **Mantis** | Private-sale package for agencies with a listing system, portal feeds and enquiry import; the higher plan adds automatic sign artwork and Zapier. Agency websites are a separate custom build (from about $3,595 one-off) with dynamic PDF brochures on some sites. | The storefront website is a separate paid project, not part of the subscription; branding needs Mantis's designers; no published photo coaching or social images. |
| **Buymyplace** | Packages include a brochure template, enquiry forwarding with SMS alerts and portal listings; signboards and Facebook marketing are in higher packages. | One generic template; social marketing costs extra; no coaching beyond help articles. |
| **PropertyNow** | Automatically creates a PDF brochure for every listing from the dashboard data (runs to a second page for long text); a social ad set-up is a paid add-on; publishes photo size help (800 × 600 minimum, 2000 × 1500 ideal, 4:3). | Brochure layout cannot be customised; photo guidance is an article, not a check on the seller's photos; social images are not generated. |
| **Rex, VaultRE (agency CRMs)** | Brochure builders with default templates (A3/A4, DL, just listed, just sold) merged from listing data; agencies edit templates to their brand; websites as an add-on. | Built for marketing staff: templates need set-up and print add-ons carry setup and monthly fees; nothing for owners. |
| **realestate.com.au / Domain** | Rich listing pages (gallery, floor plan, map, inspection times, enquiry form); guidance for agents to lead with the best photo, then living, kitchen, bathroom, bedroom and outdoor, at 4:3 and at least 1600 × 1200. | The page belongs to the portal, not the seller or agency; the agency's brand is a small logo strip. |
| **Canva, Designly** | Thousands of real estate templates (social tiles, flyers) used by franchise groups. | Manual: every listing is designed by hand, and nothing updates when the price or status changes. |

## What Soldly builds: parity plus additions

Parity items are marked **P**; items that fix a leader's weakness are marked **A**.

### 4.1 Photo coaching

- **A** Every photo is labelled by room or view (living, kitchen, bathroom, bedroom, exterior
  front, outdoor, view, other) by the checker model, shown as an editable tag.
- **A** A shot list for the property type ("You have no bathroom photo; buyers expect one"), and a
  one-tap "Use the recommended order": best photo first, then living, kitchen, bathroom,
  bedrooms, outdoor, following the portals' own guidance.
- **A** Cover photo suggestion: the strongest landscape exterior or living photo.
- **P** Portal-ready checks against the realestate.com.au and Domain specifications: below
  800 × 600 is refused by the portals (shown as a problem), below 1600 × 1200 is a warning, and
  photos far from 4:3 are flagged with how they will be cropped.
- **A** Duplicate and near-duplicate detection (perceptual hash), so the same shot is not uploaded twice.
- **A** Privacy checks the leaders don't do: people's faces, car number plates, a visible house
  number when the seller has hidden the street address, and personal items such as family photos,
  mail or documents. Each is a warning with a plain tip, never a block.
- **A** Coaching results feed the Listing Score's photo part ("Add a bathroom photo: +3").
- Coaching runs once per photo, automatically, and does not use the seller's 30 AI requests.
  No photo is altered (Sprint 3 decision 4).

### 4.2 Public listing pages

- **P** A page for every active, under-offer and sold listing on the storefront that owns it, at
  `/property/<suburb>-<state>-<postcode>-<id>` (readable, stable, unique).
- **P** Gallery (keyboard and swipe, full screen), key facts, price shown by the Sprint 3 price
  rules, sale method and auction date, description, features as icons, floor plans, video and
  virtual tour, map (suburb area only when the street address is hidden), documents marked
  "available on request".
- **A** "Digitally altered" label on any photo flagged in Sprint 3, so pages are ready for the
  NSW rules.
- **P** Enquiry form (name, email, phone, message, "send me the contract / Section 32"). Stored
  in `enquiries`, emailed to the seller or the agency, spam-protected (honeypot, rate limit) and
  shown on the seller's dashboard. The seller's own email and phone are never shown on the page
  unless the seller chooses to show their phone.
- **A** Buyers can save the page to a buyer alert for the suburb in one tap (Sprint 1 alerts).
- **P** Status shown honestly: "Under offer" and "Sold" ribbons; the sold price only when the
  seller agrees to disclose it. Sellers and agencies can mark a listing under offer, sold or
  withdrawn from their dashboards.
- **A** Search and AI-answer ready: `RealEstateListing` structured data with the offer, address
  (as displayed), floor size and rooms; canonical URL; the page in the sitemap while active;
  `noindex` once withdrawn; the social image as the share image.
- **P** A listings page on each storefront (`/properties`): buy or rent, suburb, price, bedrooms,
  property type, newest first; sold listings in their own tab.
- Pages are server-rendered, images use the Sprint 3 sizes with `srcset`, and the page meets the
  Sprint 1 performance budget on a mid-range phone.

### 4.3 Templates v1: brochure, social images and sign artwork

- **P** A4 brochure as a PDF: cover photo, headline, key facts, price, description, up to six
  photos, floor plan, features, QR code to the listing page, and the storefront's logo, colour
  and contact details. Runs to a second page when the text is long (PropertyNow parity).
- **A** Three brochure layouts per storefront (Classic, Photo-led, Compact); the agency chooses
  its default and the seller can switch.
- **A** Social images generated automatically in four sizes: square 1080 × 1080, portrait
  1080 × 1350, story 1080 × 1920 and link preview 1200 × 630, in four moments: Just listed,
  Price update, Under offer and Sold. Leaders sell this as a paid add-on or leave it to Canva.
- **P/A** Signboard artwork (Mantis higher-plan parity) as print-ready PDFs in the two common
  Australian sizes, 1200 × 900 and 600 × 900 mm, with bleed and a QR code. Printing and
  installing boards is not part of this sprint (Get Help marketplace, Sprint 10).
- **A** Always up to date: a change to the price, status, photos or text regenerates the
  pieces in the background through the outbox (Sprint 0.5), and old versions are replaced.
- **A** Agency brand everywhere: logo, colour, licensee name and licence number on every
  agency piece; Soldly's own storefront uses the consumer brand.
- Download buttons on the seller's dashboard and the agency's listing view; sharing links go to the
  listing page.

### 4.4 Agency storefront v1 and the branding editor

- **A** Storefront home in the agency's brand: hero photo, tagline, the seller start (price
  estimate), current listings, recently sold, team, packages, FAQs and contact, all included in
  the subscription (Mantis sells the website as a separate build).
- **P** Pages: home, properties, property, team (each agent with photo, title, phone, licence
  number), about, contact (enquiry form to the agency), plus the Sprint 1 legal pages.
- **A** Branding editor in the agency back office: logo, colour, hero photo, tagline, about
  text, office address, phone, email, opening hours and social links, with a live preview on
  phone and desktop before saving.
- **A** The colour is checked for contrast and, if too light for text, a darker shade is used for
  text and buttons automatically, so every storefront stays WCAG 2.2 AA.
- **P** Soldly's own storefront uses the same editor from the super admin area.
- Storefronts run on `<slug>.<storefront base domain>`; an agency's own domain already routes
  (Sprint 1), and automatic certificates for own domains stay in Sprint 12.

## Data and design

New tables:
- `listing_marketing_assets`: listing, kind (brochure, social, sign), variant (layout, size,
  moment), path, listing version hash, generated at. Unique on listing, kind and variant.
- `storefront_team_members` is not needed: team members are `agency_user` rows; add `title`,
  `phone_public`, `photo_path`, `licence_number_public` and `show_on_storefront` to the pivot.

Changes:
- `listing_media`: `room` (label), `room_confidence`, `phash`, coaching `checks` keys extended.
- `listings`: `slug` (generated, unique per storefront), `show_seller_phone`.
- `storefronts`: `hero_path`, `about`, `contact` (JSON: address, phone, email, hours),
  `social_links` (JSON), `brochure_layout`, `text_color` (computed accessible shade).

Code:
- `app/Domain/Listing/Media/PhotoCoach.php` (room labels via the checker model, shot list, order,
  cover suggestion, privacy flags) and `PerceptualHash.php`.
- `app/Domain/Listing/Public/` (page presenter, search query, structured data, slug).
- `app/Domain/Marketing/Templates/`: `PdfDocument` (in-house PDF writer: standard fonts, JPEG
  images, vector shapes), `BrochureRenderer`, `SignRenderer`, `SocialImageRenderer` (GD with the
  bundled Inter font, OFL licence), `QrCode` (PHP port of `resources/js/lib/qr.ts`, tested to give
  the same modules), and a queued `RegenerateMarketingAssets` listener on listing outbox events.
- `app/Domain/Storefront/Branding/` (editor, contrast check).

As in Sprints 2 and 3, Composer packages cannot be installed in the build environment, so the
PDF writer and QR encoder are written in-house with tests (PDF structure validated with `qpdf
--check` in CI-equivalent local checks; QR codes decoded with OpenCV as in Sprint 2.3).

## Decisions needed from the owner

1. **Brochure and sign artwork as real PDFs**, made on the server by an in-house PDF writer
   (no new packages). The alternative is a print-friendly web page the user saves as PDF from the
   browser, which looks different in every browser. **Recommendation:** real PDFs.
2. **Photo coaching runs automatically and does not use the seller's 30 AI requests**
   (it uses the low-cost checker model, a fraction of a cent per photo, capped at the 50-photo
   limit). **Recommendation:** yes.
3. **Privacy checks on photos** (faces, number plates, visible house number when the address is
   hidden, personal items) as warnings, never blocks. **Recommendation:** yes.
4. **Enquiry form on listing pages now**, stored and emailed, with the full inbox in Sprint 6.
   Sellers' email and phone stay hidden unless they choose to show their phone.
   **Recommendation:** yes; a public listing page without a way to enquire loses buyers.
5. **Sign artwork included** in every package as a downloadable PDF; printing and installing
   boards comes with the Get Help marketplace. **Recommendation:** yes (Mantis keeps sign
   artwork for its higher plan).
6. **Template set v1:** three brochure layouts, four social sizes in four moments, two sign
   sizes. Agencies choose defaults; a template editor and template marketplace stay in Sprint 12.
   **Recommendation:** yes.
7. **Listing page address:** `/property/<suburb>-<state>-<postcode>-<id>`, without the street
   number, so the URL never reveals an address the seller has hidden. **Recommendation:** yes.
8. **Storefronts on `<slug>.<storefront base domain>`** until automatic certificates for own
   domains in Sprint 12. **Recommendation:** yes.

## Sub-sprints and branches

| Sub-sprint | Branch | Delivers |
| --- | --- | --- |
| 4.1 | `sprint-4.1-photo-coaching` | Room labels, shot list, recommended order, cover suggestion, portal-size checks, duplicates, privacy flags, score link |
| 4.2 | `sprint-4.2-listing-pages` | Public listing page, listings search page, enquiry form and emails, status changes (under offer, sold, withdrawn), structured data, sitemap |
| 4.3 | `sprint-4.3-marketing-templates` | PDF writer, QR port, brochures (3 layouts), social images (4 sizes × 4 moments), sign artwork (2 sizes), auto-regeneration, downloads |
| 4.4 | `sprint-4.4-agency-storefront` | Storefront home, team, about and contact pages, branding editor with preview and contrast check, house storefront editor; verification against this spec |

## Out of scope (later sprints)

Sending listings to portals (Sprint 5); inspection times on listing pages, the unified inbox and the
AI buyer assistant (Sprint 6); offers (Sprint 7); template editor, template marketplace,
just-listed campaigns and own-domain certificates (Sprint 12); printing and installing signboards (Sprint 10).

## Acceptance checklist

- [x] Photos are labelled by room, coached against a shot list, ordered in one tap, checked for
      portal size, duplicates and privacy; coaching feeds the Listing Score
- [x] Approved listings have fast, accessible public pages with structured data, and a listings
      search page on every storefront
- [x] Buyers can enquire from a listing page; the seller or agency is emailed and sees it
- [x] Sellers and agencies can mark listings under offer, sold or withdrawn, and pages follow
- [x] Brochures, social images and sign artwork are generated in the storefront's brand and
      regenerate when the listing changes
- [x] Agencies brand their storefront with a live preview; colours stay WCAG 2.2 AA
- [x] Accessible (WCAG 2.2 AA) and mobile-first; tests for every item (AI faked); CI green;
      each sub-sprint merged before the next starts

## Completion record

Delivered in PRs #41 (4.1 photo coaching), #42 (4.2 listing pages), #43 (4.3 marketing templates)
and the 4.4 PR (agency storefront and branding editor). The suite has 371 PHP tests and 75
frontend tests, green on SQLite and PostgreSQL.

How each checklist item was verified:

- **Photo coaching**: `PhotoCoachTest` covers room labels from the checker model (and rooms set
  by a person, never overwritten), privacy warnings (a house number only when the address is
  hidden), portal sizes and 4:3, duplicates by perceptual hash, the shot list, the recommended
  order and cover, coaching outside the 30 AI requests, and the Listing Score tip.
- **Listing pages and search**: `PublicListingTest` covers the page and its address (no street
  number; old addresses redirect), hidden addresses, structured data, share image, sitemap,
  410 for withdrawn listings, only the owning storefront showing a listing, and search filters.
- **Enquiries**: stored, emailed to the seller, listing agent or principals (reply goes to the
  buyer), honeypot and rate limit, and shown on the seller's dashboard.
- **Status changes**: under offer, back on the market, sold with an optional disclosed price,
  leased for rentals, withdrawn; sold is final from the dashboard.
- **Marketing pieces**: `MarketingTemplatesTest` covers the QR encoder matching the browser one,
  a valid PDF (cross-references, text, links, JPEG), brochures in three layouts, signboard size
  with bleed, social image sizes, no seller contact details, remaking only on change, moments
  following the status, the outbox consumer, the share image and downloads.
- **Storefront and editor**: `StorefrontEditorTest` covers branding with a hero photo, checks on
  links, photo size, layout, colour and SVG logos, remaking live listings' pieces after a brand
  change, the team page, about and contact pages, Soldly's own storefront, and the home page's
  listings and sold homes. The live preview and the colour note have frontend tests; the PHP and
  browser colour darkening give the same shades.

Decisions taken during the build:

- Listing page addresses are worked out from the suburb, state, postcode and listing id rather
  than stored, so a changed suburb simply redirects.
- Team details use the existing agent profiles (`agent_profiles`) rather than new columns on the
  membership table.
- Storefront pages are `/our-team`, `/about-us` and `/contact-us`, because `/about` and
  `/contact` belong to the agency site on soldly.com.au.
- Public listing photos are served by the app at stable, cacheable addresses. At launch, put the
  Spaces CDN (or Cloudflare) in front of `/listing-photos` and `/listing-share`.
- The marketing panel in the studio loads only when opened, so editing never waits on it.
- Signboard photos come from the 2400-pixel originals. That is fine for boards seen from the
  street, but sellers ordering a large board should use professional photos.

Still to come in later sprints:

- The agency's enquiries inbox (Sprint 6). Until then agencies get each enquiry by email.
- Inspection times on listing pages (Sprint 6). The listing-page performance budget will be
  measured again in the release hardening week.
- Marketing downloads for agents who are not principals or admins come with the agent area
  (Sprint 11).
