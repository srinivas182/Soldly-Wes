# ADR 0003: In-house two-step login, audit trail and feature flags

Status: accepted (8 December 2026)

## Decision

Build three small components in the codebase instead of adding packages:

| Component | Instead of | What we built |
| --- | --- | --- |
| Two-step login | Laravel Fortify | RFC 6238 TOTP (`Totp`), `TwoFactorService`, settings page, sign-in challenge, recovery codes |
| Roles and permissions | spatie/laravel-permission | Role enums, per-agency memberships, middleware and gates (ADR 0002) |
| Feature flags | Laravel Pennant | `features` + `feature_overrides` tables and `FeatureManager` |
| Audit trail | owen-it/laravel-auditing | `audit_logs`, `Auditable` trait, `AuditLogger`, auth event listeners |

## Why

- **Fit.** Roles must be per agency with fixed meanings; flags must be per agency; the audit
  trail must carry the agency for agency-facing history. Generic packages need adapting to do
  this and add concepts we would not use.
- **Control.** The starter kit already has its own auth controllers; Fortify would register a
  second set of routes. Our TOTP adds replay protection (a code cannot be used twice) and
  encrypted secrets, and is covered by the RFC 6238 test vectors.
- **Fewer dependencies** to keep updated and audit, which matters for a platform holding
  property, identity and payment data.

## Consequences

- We own the security code, so it is fully tested (RFC vectors, sign-in flow, replay,
  recovery codes, encryption at rest, staff enforcement).
- Passkeys (WebAuthn) are a future addition; the challenge flow is designed to accept another
  second-factor type.
