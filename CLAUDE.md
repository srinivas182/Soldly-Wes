# Soldly: working rules

Soldly is a private-sale (FSBO) property platform for Australia, built by Mayura Consultancy
Services (MCS) for the client Wes. The market leader we benchmark against is Mantis
(mantisproperty.com.au). Scope: "Soldly Project Requirements Scope" v1.0 (21 sections).

## Every sprint and sub-sprint

1. Write the specification first in `docs/sprints/` covering everything the requirement needs,
   including anything the high-level plan missed.
2. For each feature, state what the market leaders do (Mantis first; also Rex, VaultRE,
   AgentBox, Buymyplace, realestate.com.au, Domain) and where each falls short.
3. Propose parity plus additions that fix those weaknesses; get the owner's approval.
4. Build every agreed item fully, then verify each item against code and tests before calling
   the sprint complete.
5. Keep the website current (Sprint 36.2): add what the sprint built to
   `app/Domain/Marketing/Showcase/FeatureCatalogue.php` (home page, /features, /agencies, /agents),
   or list the sprint in `NOTHING_TO_SHOW` with the reason. `FeatureCatalogueTest` fails otherwise.
   Every line must be true of the code; prices come from Admin → Pricing.

## Delivery

- Small sub-sprints, one branch and one PR each: `sprint-<n>.<m>-<slug>`.
- Run local checks before pushing (Pint, PHPStan, affected tests, ESLint, Prettier, tsc).
- Open PRs as draft (quick checks only); mark ready for the single full CI run.
- A sprint must be green in CI and merged before the next sprint starts.
- Never break existing behaviour; add tests with every change.

## Architecture

- Laravel modular monolith. Domain code lives in `app/Domain/<Module>` (from sprint 0.2).
- Controllers stay thin; business logic in services/actions; events for side effects.
- Agencies are tenants: agency-owned data is always scoped by `agency_id`.
- Every listing change is written to the outbox; syndication, Feed API, matching and
  notifications consume it (sprint 0.5).
- Australian data residency (Sydney: DigitalOcean SYD1). AI: the Claude API directly (owner decision,
  13 Dec 2026); Bedrock is optional and only with Australian routing. Security and accessibility (WCAG 2.2 AA) are
  required, not optional.
- Frontend: Inertia + React + TypeScript + Tailwind. Mobile-first. Plain, clear UI copy.
