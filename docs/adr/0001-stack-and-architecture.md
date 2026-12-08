# ADR 0001: Stack and architecture

Status: accepted (8 December 2026)

## Decision

- **Backend:** Laravel 12 on PHP 8.3 as a modular monolith (`app/Domain/<Module>`).
- **Frontend:** Inertia + React + TypeScript + Tailwind CSS, with server-side rendering for
  public pages. Replaces the Next.js option in the scope document.
- **Data:** PostgreSQL 16 with PostGIS (suburbs, maps, radius search) and pgvector (matching).
  Redis for cache, queues and locks. Meilisearch for listing search (OpenSearch later if needed).
- **Files:** S3-compatible storage (MinIO locally, S3 in AWS Sydney) behind a CDN.
- **Quality:** Pest, PHPStan via Larastan at level 8, Pint, ESLint, Prettier, Vitest.
- **CI:** GitHub Actions with draft-only lint, one full run when ready, path filters,
  cancellation of superseded runs and a 12-minute cap per job.
- **Hosting:** AWS ap-southeast-2 (Sydney) for Australian data residency.

## Why

- One codebase and one language pair (PHP + TypeScript) is faster to build and maintain than a
  separate Next.js frontend, and matches the team's standard Laravel + React stack.
- Inertia SSR keeps public listing and storefront pages fully crawlable for SEO and AI answer
  engines, which was the reason Next.js was first proposed.
- A modular monolith gives clear module boundaries without the operational cost of
  microservices; modules can be split out later if scale requires it.

## Tenancy

Soldly is a marketplace: sellers, buyers and matching must share one database. Agencies are
tenants inside it, with every agency-owned row scoped by `agency_id` and enforced by a global
scope plus authorisation policies. Dedicated deployments remain an option for white-label
operators who need isolation.

## Alternatives considered

- **Next.js + Laravel API:** two codebases and deployments; rejected for cost and speed.
- **Database per agency:** breaks cross-agency matching, buyer accounts and the marketplace;
  rejected for the core product.
