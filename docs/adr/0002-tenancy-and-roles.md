# ADR 0002: Tenancy and roles

Status: accepted (8 December 2026)

## Decision

- One account (`users`) for every person. Selling and buying need no special role.
- Platform staff have `users.platform_role`: `super_admin` or `support`.
- Agency roles live on the membership (`agency_user.role`): `principal`, `admin`, `agent`,
  `assistant`. A person can hold different roles at different agencies.
- `CurrentAgency` holds the agency a request acts for. `SetCurrentAgency` sets it from the
  session choice, falling back to the first active membership, and clears it at the start of
  every request. Suspended agencies are never selected.
- Agency-owned models use the `BelongsToAgency` trait: a global scope on `agency_id` when an
  agency is set, and `agency_id` filled automatically on create. `acrossAgencies()` is the
  explicit escape hatch for system and platform-staff code.
- Route protection: `agency.role:<roles>` for agency areas, `platform[:role]` for the admin area.
  `Gate::before` grants super admins every ability.

## Why

- Roles held per agency match how the industry works (agents move between agencies and some
  belong to more than one) and fix a gap in tools that only know one agency per user.
- A global scope makes the safe path the default: forgetting a `where agency_id` is the most
  common multi-tenant data leak.
- Clearing the context per request protects long-running workers (queues, Octane) from
  carrying one agency's context into another request.

## Consequences

- Code running without an agency context (console, queues, platform staff) sees all agencies
  and must filter explicitly. This is deliberate and documented on the trait.
- Every new agency-owned model must use `BelongsToAgency` and have an `agency_id` column.
