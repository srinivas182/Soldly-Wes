# Sprint 0.4: Design system and back-office shells

Part of Sprint 0 (approved 8 December 2026).

## Requirement

Turn the approved mockups into a reusable design system and give every role its own back
office shell: private seller, buyer, agent, agency and super admin, plus the public layout.
Every later screen is built from these pieces, so they must be accessible, mobile-first and
consistent.

## Market leaders

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| Mantis | One admin layout for everyone, long left menu, settings in 15+ pages, banners for setup | Desktop-first; the same dense menu for every role; dashboard shows text and empty widgets instead of actions |
| Rex / VaultRE | Modern agency apps with role permissions | Built for agency staff only; no seller or buyer experience in the same product |
| Buymyplace | Simple seller account area | Minimal tools; no consistent design across seller, agent and admin |

## What Soldly adopts and improves

- **A home for each role.** Sellers, buyers, agents, agencies and platform staff each get a
  shell with only the menu items they need (no more than about 10), in plain words.
- **Role-aware sign-in.** After signing in, people land in the area that fits them (staff →
  admin, principals → agency, agents → agent, sellers → their sale, everyone else → buyer),
  and can switch between areas they belong to.
- **Mobile-first.** The sidebar becomes a slide-out menu on phones; tables scroll inside cards.
- **Accessible by default (WCAG 2.2 AA).** Skip link, landmarks, visible focus, current-page
  marking on menus, text contrast of at least 4.5:1, touch targets of at least 44 px.
- **Honest menus.** Items for features arriving in later sprints show "Soon" instead of
  leading to broken pages.

## Deliverables

- Brand tokens (ink, green, orange, cream, mint and status tones) and Inter typography.
- Components: logo, status badge (listing and portal statuses), KPI tile, section card,
  page header, empty state, progress bar, action item, initials avatar.
- `BackOfficeShell` with per-role navigation, area switcher, mobile drawer and user footer.
- Shell home pages for seller, buyer, agent, agency and admin using real demo data.
- Public layout used by the home page.
- Component gallery for platform staff at `/admin/design-system`.

## Acceptance checklist

- [x] Brand tokens and fonts applied app-wide
- [x] Component set with unit tests
- [x] Five role shells with correct access rules and tests
- [x] Role-aware `/dashboard` redirect and area switcher
- [x] Mobile drawer navigation
- [x] Skip link, landmarks, `aria-current`, focus styles
- [x] Component gallery page
