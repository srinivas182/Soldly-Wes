# Sprint 21: the last "Soon" menu items

## 21.1 Listing Studio for sellers, and Listings for SoldSolo staff

**Problem.** Two menu items still said "Soon": Listing Studio in the seller area, and Listings in the
admin area. (The other deferred items, signboard installation through Get Help and portal views in
seller reports, were built in Sprint 10: `HelpWork` signboard jobs and `SellerReports` portal views.)

**Market leaders.** Mantis gives each private seller one "My listing" editor; Buymyplace lists the
seller's listings with an edit link. Rex and VaultRE give head office a searchable list of every
listing with filters for status, office and state. Mantis's admin has no cross-agency listing list.

**What we built.**
- `/seller/studio`: one listing being worked on (draft, waiting, live or under offer) opens straight
  in Listing Studio; several show a list with each listing's score and status; finished listings are
  shown but cannot be edited; with nothing open, a link to the free price estimate on the seller's
  storefront starts a new listing. `?all=1` always shows the list.
- `/admin/listings`: every listing from agencies and private sellers, newest first, 25 a page.
  Search by address, suburb, postcode, headline or listing code; filter by status (including "Live
  or under offer"), listed by (agencies or private sellers) and state. Each row shows the owner,
  status, listed date, a link to the public page when live or sold, and Listing Studio for private
  sellers' listings. Read-only: decisions stay in Approvals and Trust & safety.
- No menu items are marked "Soon" any more.

**Tests.** `ListingStudioEntryAndAdminListingsTest` (3); `studio.test.tsx` (2), `listings.test.tsx`
(1); `back-office-shell.test.tsx` updated (Listings is a link, no Soon items).
