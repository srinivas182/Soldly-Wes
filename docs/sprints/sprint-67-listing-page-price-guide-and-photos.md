# Sprint 67: Listing page price guide and photo strip (Wes, 28 December 2026)

From Wes's marked-up screenshot of 9 Beaumont Avenue, Charlemont VIC (Coastal design).

## 67.1 What changes

- **Agent price guide.** A new document type in Listing Studio → Photos and documents: "Agent price guide". It must be
  a PDF. On the listing page a link "Agent price guide (PDF)" sits beside the price. Clicking it opens the PDF in a
  viewer on the page, with Download and Close buttons; Download saves it with a readable file name. The guide is
  public (it is shown to anyone viewing the listing, which Victoria requires of the Statement of Information) and is
  served only while the listing is public. Other documents stay private or on request, as before.
- **Photo strip.** The white surround on the Coastal design now follows the thumbnails' rounded corners instead of a
  pill, so both ends match. The row scrolls smoothly and snaps to each photo, the scroll bar is hidden, arrows appear at
  either end only when there are more photos than fit, and choosing a photo glides it into view. This applies to the
  photo strip in every design.

Market check: Victorian listings must make the Statement of Information available, and portals usually offer it as a
download. Opening it on the page, with a download button, saves buyers a step.

Tests: `PublicListingTest` (public guide, inline and download, other documents private, hidden when the listing isn't
public), `ListingMediaTest` (PDF only), `price-guide.test.tsx`, `listing-top.test.tsx`.
