# Sprint 0.2: Architecture skeleton

Part of Sprint 0 (approved 8 December 2026).

## Requirement

The cross-cutting base every module relies on: module layout, agency tenancy, roles and
permissions, secure login with two-step verification, an audit trail, feature flags per agency,
and health checks.

## Market leaders

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| Mantis | Master user plus extra users; "User Accounts" settings page; agency-level setup | Flat user list with limited roles; no visible two-step login; no activity history an agency can review |
| Rex, VaultRE, AgentBox | Agency roles and permission groups for staff | Roles are agency-only; there is no seller or buyer identity in the same system |
| Buymyplace | Simple seller accounts | No agency roles, no team management, no audit trail |

## What Soldly adopts and improves

- **One identity for everyone.** The same account can sell, buy and belong to agencies, so a
  private seller who later buys or joins an agency keeps one login.
- **Roles per agency.** A person can be principal at one agency and agent at another; every
  agency-owned record is scoped by `agency_id` so agencies never see each other's data.
- **Two-step login built in** (authenticator app + recovery codes), required for platform
  staff and available to everyone.
- **Audit trail from day one**: sign-ins, failed sign-ins, security changes and record changes,
  with who, when, where from, and before/after values.
- **Feature flags per agency** so new features can be released to selected agencies first.

## Design

### Modules (`app/Domain`)

`Shared` (tenancy, audit, feature flags, health), `Identity` (roles, two-step login),
`Agency` (agencies and memberships). Later sprints add `Listing`, `Syndication`, `Seller`,
`Buyer`, `Offer`, `Messaging`, `Billing`, `Matching`, `AI`, `Template`, `Admin`.

### Roles

| Level | Role | Can |
| --- | --- | --- |
| Platform | Super admin | Everything, across all agencies; two-step login required |
| Platform | Support | Read-only access across agencies for helping customers |
| Agency | Principal | Manage agency, team, billing and all agency records |
| Agency | Admin | Manage agency records and team (not billing or ownership) |
| Agency | Agent | Work on assigned listings, enquiries and jobs |
| Agency | Assistant | Help agents; no team or settings access |
| Anyone | Seller / buyer | Implicit: any signed-in user can sell or buy |

### Tenancy

- `agency_user` membership table (role, status).
- The current agency is chosen per session from the user's active memberships.
- `BelongsToAgency` trait adds a global scope on `agency_id` and fills it on create.
- Platform staff bypass the scope deliberately and are audited.

### Two-step login

- TOTP (RFC 6238, 30-second steps, 6 digits, ±1 step tolerance), secret encrypted at rest.
- Set up from Settings → Two-step login: scan a QR code, confirm a code, save 8 recovery codes.
- On sign-in, users with two-step login confirmed must enter a code or a recovery code.
- Super admins without two-step login are sent to set it up before reaching the admin area.

### Audit trail

`audit_logs`: user, agency, event, subject, old and new values, IP, user agent, time.
`Auditable` trait records created / updated / deleted; listeners record sign-in, sign-out,
failed sign-in, password reset and two-step login changes. Secrets are never logged.

### Feature flags

`features` (key, description, default) and `feature_overrides` (feature, agency, on/off).
`Features::enabled($key, $agency)` with caching; current flags are shared with the frontend.

### Health checks

`/up` (framework) and `/health` (JSON: database, cache, storage), returning 503 when a check fails.

## Acceptance checklist

- [x] Agency, membership and role model with per-agency roles
- [x] Agency data isolation proven by tests
- [x] Middleware: current agency, agency role, super admin
- [x] Two-step login: set up, confirm, challenge on sign-in, recovery codes, disable
- [x] Super admins forced to set up two-step login
- [x] Audit trail for model changes and security events
- [x] Feature flags with per-agency overrides
- [x] `/health` endpoint
- [x] ADR 0002 (tenancy and roles) and ADR 0003 (in-house security components)
