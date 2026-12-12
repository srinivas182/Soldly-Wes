# Sprint 26: fixes from the private seller manual

The private seller manual (v1.0) follows a new seller, Olivia Grant, from a free estimate on SoldSolo's
own storefront to a signed contract, and Kate Wilson, a seller on Northbank's storefront. Each
sub-sprint is one PR.

## 26.1 A seller can always give their street address

**Problems.**
- S-03 (high): the address lookup SoldSolo runs by default (suburbs only) found nothing for "14 Gull
  Street, Seaview"; the seller had to choose "Seaview (whole suburb)".
- S-06 (high): the street address only ever came from the estimate, and Listing Studio had no field
  for it. A seller who started from a suburb could never go live ("Add the full address").
- S-07: someone already signed in couldn't start a listing from an estimate ("Start my free draft
  listing" went to sign-up, which sent them away), and the seller checklist's "Create your listing"
  and Get Help's "start a listing" pointed nowhere (/start did not exist).

**Market leaders.** Mantis, Buymyplace and realestate.com.au's listing forms all take the address as
typed and check it, with Google or G-NAF suggestions when available. Every one lets the address be
corrected before publishing.

**What we build.**
- The suburb lookup understands "14 Gull Street, Seaview" and "2/14 Gull St Seaview": it keeps the
  street as typed (tidied) and matches the suburb.
- Listing Studio's Property step has Unit, Street number and Street name; street number and name are
  needed before going live.
- Signed-in people start a listing straight from an estimate (`/estimate/{id}/start`). "Create your
  listing" and "start a listing" go to the free estimate.

**Tests.** `SellerAddressTest`, `SellerStartTest`.
