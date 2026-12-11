# Sprint 20: fixes from the super admin manual

The super admin user manual (v1.0, 11 December 2026) tested every admin screen. This sprint fixes
what it found before the next role's manual. Each sub-sprint is one PR.

| Sub-sprint | Observations fixed |
|---|---|
| 20.1 Settings in every area | O-01 starter-kit Settings layout, O-02 staff deleting their own account |
| 20.2 Privacy requests cover everything | O-03 |
| 20.3 Partner agency, hero button, server settings | O-04, O-07 (settings template), O-08 |

## 20.1 Settings in every area

**Problem.** Settings (profile, password, two-step login, appearance) still used the starter-kit
layout: a "Dashboard" link, "Repository" and "Documentation" links to Laravel's GitHub and docs,
a sidebar over the demo banner, and no way back to the area the person came from. Any staff member,
including the only super admin, could delete their own account.

**Market leaders.** Mantis, Rex and VaultRE keep "My profile" inside the same back office, with the
same menu, so the person never leaves the product. Domain and realestate.com.au account pages sit in
the main site shell. None shows framework links.

**What we built.**
- Settings open inside the area the person last used (admin, agency, agent, seller, buyer or
  designer), with that area's menu, top bar and footer. The area is remembered in the session
  (`settingsArea` shared prop); first visit uses their home area. Settings tabs sit under the title.
- The starter-kit layout and its components (sidebar, header, breadcrumbs, user menu, Repository
  and Documentation links) are removed; nothing used them any more.
- SoldSolo staff cannot delete their own account: the button is replaced by a note, and the server
  refuses with a plain message. Staff access is removed with `soldly:admin --revoke`.
- Plainer copy on the Password, Appearance and Delete account sections.

**Tests.** `SettingsInAreaTest` (home area, remembered area, staff cannot delete);
`layouts/settings/layout.test.tsx` (area menu present, tab marked, no starter-kit links).

## 20.2 Privacy requests cover everything

**Problem.** The privacy tool searched CRM contacts and buyers' enquiries only. A seller with an
account, a listing and a paid order, and a person who used the contact page, both showed "Nothing
found", so access (APP 12) and deletion requests missed most of their data.

**Market leaders.** Domain and realestate.com.au handle access and deletion by email through a
privacy officer; Mantis and Rex leave it to each agency. None gives the platform operator one place
to find, export and delete a person across every agency and private sale, so this stays ahead.

**What we built.**
- Search by email or mobile now also finds the person's SoldSolo account (with their listings as a
  seller and saved searches), their payments, and questions and demo requests sent from SoldSolo's
  own website.
- Export (renamed `soldsolo-privacy-export-…json`) includes the account, listings, payments, saved
  searches and website enquiries.
- Delete also removes the account (with saved searches, alerts and the records it owns) and website
  enquiries. Payments are kept for five years because tax law requires it (APP 11.2), and the page
  and the confirmation say so. Listings stay, without the seller link.
- An account cannot be deleted while it is SoldSolo staff, on an agency team, or has a listing
  waiting for approval, live or under offer. The page says why and what to do first.

**Tests.** `PrivacyCoversEverythingTest` (4): seller found by email and mobile and exported;
website enquirer found, exported and deleted; account deleted with payments kept; blocked cases.
The existing `RetentionAndPrivacyTest` still passes unchanged.
