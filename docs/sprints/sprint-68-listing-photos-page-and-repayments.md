# Sprint 68.1: full-size photos page and the repayments guide switch

Owner feedback from Wes (28 Dec 2026 meeting), items 1 and 2.

## 1. Turn the repayments guide on or off

**Requirement.** An agent or agency can choose, per listing, whether the repayments guide shows on the listing page.

**Market check.**
- Mantis: listing pages carry a lender calculator chosen at account level; the agent can't switch it off for one listing.
- realestate.com.au and Domain: a home loan calculator sits on every sale listing, sponsored by their lending arms. Agents can't remove it.
- Rex, VaultRE and AgentBox: the agency website template decides; there is no per-listing switch.
- Buymyplace: no repayments guide.

Where they fall short: the agent has no say on a listing where a repayments figure is unhelpful (prestige homes, development sites, off-the-plan, or where the price guide is a wide range).

**Built.**
- New `listings.show_repayments` column (default on, so every existing listing is unchanged).
- Listing Studio → Price and sale method: "Show the repayments guide on the listing page" checkbox, saved with the rest of the listing.
- The listing page and its "On this page" menu leave the guide out when it's off.

## 2. All photos and the floor plan open in a new tab, full view

**Requirement.** "All photos" opens every current photo in a new tab at full size; "Floor plan" opens the same way.

**Market check.**
- Mantis: a lightbox on the same page, one photo at a time.
- realestate.com.au and Domain: an overlay gallery with a grid. Neither can be opened in its own tab or shared as a link.
- Rex, VaultRE and AgentBox websites: lightbox only.

Where they fall short: buyers can't keep the photos open beside the listing, compare homes side by side, or scroll the whole set at full size.

**Built.**
- New page `/property/{slug}/photos` (search engines told not to index it; the listing page stays the one they see).
- It shows every photo at full width in the agent's order, with "Photo n of N" and the digitally altered label.
- Then the floor plans: images in full, and PDFs shown on the page with an open link.
- "Back to the listing" link, plus jump links to the photos and the floor plans.
- On the listing page, "All N photos" and "Floor plan" open this page in a new tab. "Floor plan" goes straight to the plans (`#floor-plans`). Screen readers hear "opens in a new tab".
- The floor plan images and PDFs in the listing's Floor plan section also open in a new tab.
- Clicking the main photo still opens the full-screen viewer on the page.
- A buyer-view preview of a draft keeps the on-page viewer, because a draft has no public photos page.
- Only listings the public can see (for sale, under offer, sold or leased, as for the listing page) have a photos page; anything else returns not found.

## Not in this sub-sprint

- 3 (How it works wording): waiting for the owner's text.
- 4 (photo upload refused at 1600×1200): waiting for the exact message and the listing to find the check that refused it. The file size and the size of the photo are within the limits (20 MB; 1600×1200 is the portals' recommended size).
- 5 (agents building their own CRM): waiting for the owner's points.

## Tests

- `PublicListingTest`: the photos page data, noindex, not found for a draft; `show_repayments` on by default and off when saved; the field is in the Studio schema.
- `listing-top.test.tsx`: new-tab links with `#floor-plans`; the on-page viewer when there is no photos page.
- `property-photos.test.tsx`: photos, captions, floor plans (image and PDF), the way back, the empty state.
- `property.test.tsx`: the guide hides when off; "All photos" links to the photos page.
