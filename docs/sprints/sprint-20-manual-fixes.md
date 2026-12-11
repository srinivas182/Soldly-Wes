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
