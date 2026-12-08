# Sprint 0: Foundations

Duration: 3 weeks · Approved by the owner on 8 December 2026

## Requirement

A production-grade base for every later sprint: architecture, data model, design system, CI,
the five back-office shells, an event backbone for portal sync, and the plan for the
"switch to Soldly" import tool.

## Market leaders

| Leader | What they do well | Where they fall short |
| --- | --- | --- |
| Mantis (market leader) | One system for listings, members, portal feeds, SMS, brochures | Desktop-first screens; a separate menu per listing type (7) and 15+ settings pages; red warning banners instead of guided setup; SMS credits bought separately |
| Rex, VaultRE, AgentBox | Strong portal feeds and agency workflows | Agent-only, no private-seller side; complex to learn |
| Buymyplace and similar | Simple seller checkout | Thin back office, no agency tools, no API |

## What Soldly adopts and improves

- One listing model for every property type (not one menu per type).
- A setup checklist engine instead of warning banners.
- Mobile-first, accessible (WCAG 2.2 AA) shells for every role.
- An event outbox so every listing change reaches every portal reliably, once.

## Sub-sprints

| # | Sub-sprint | Deliverables |
| --- | --- | --- |
| 0.1 | Repo and CI | Laravel 12 + Inertia React TS + Tailwind; Pint, PHPStan L8, Pest, ESLint, Prettier, Vitest; CI per agreed rules; docker-compose local stack; README, CLAUDE.md, ADR 0001 |
| 0.2 | Architecture skeleton | `app/Domain` modules; agency tenancy scoping; roles and permissions (seller, buyer, agent, agency admin, super admin); 2FA login; audit log; feature flags per agency; health checks; ADRs |
| 0.3 | Core data model | Users, agencies, offices, agents, unified listing, media, inspections, enquiries, portals and feed tables; AU suburbs and postcodes; REAXML field mapping |
| 0.4 | Design system and shells | Tokens and components from the approved mockups; shells for seller, buyer, agent, agency and super admin; public layout |
| 0.5 | Event and sync backbone | Transactional outbox for listing changes; consumers for syndication, Feed API, matching and notifications; retries and idempotency |
| 0.6 | Import plan and backlog | Design of the REAXML/CSV import tool for agencies switching from Mantis and other systems; backlog for sprints 1–15 |

## Approved additions

1. Demo data: the sample Northbank agency and listings from the mockups.
2. Feature flags per agency for staged roll-outs.
3. Setup checklist engine in the core (agency, seller and super-admin onboarding).
4. Australian data residency (hosting and backups in Sydney).

## Inputs needed from Wes

- A sample export from a Mantis account (listings XML, members/agents CSV) to test the importer.
- Staging hosting: Wes's AWS account in Sydney, or an MCS staging server for now.
- Soldly logo and brand guidelines.

## 0.1 acceptance checklist

- [ ] Laravel 12 app named Soldly boots; `/up` and home page return 200
- [ ] Pint, PHPStan level 8, ESLint, Prettier and TypeScript checks pass
- [ ] Pest and Vitest suites pass; production and SSR builds succeed
- [ ] CI: drafts run lint only; ready PRs run full suite; path filters; cancellation; 12-minute cap
- [ ] docker-compose provides PostgreSQL + PostGIS, Redis, Meilisearch, Mailpit, MinIO
- [ ] README, CLAUDE.md and ADR 0001 committed
