# Sprint 22: hardening and the beta launch

| Sub-sprint | What |
|---|---|
| 22.1 Security review | Dependencies, headers, access to every route, rate limits, proxy headers |
| 22.2 Performance | Load test of the busy pages, indexes, caching |
| 22.3 Operations | Backups with a tested restore, monitoring and error alerts |
| 22.4 Beta launch | Runbook, feedback button, switching off demo mode |

## 22.1 Security review

**Market leaders.** Mantis, Rex and VaultRE publish little beyond "bank-grade security"; realestate.com.au
and Domain run bug bounties. For a platform holding sellers' and buyers' personal information under
the Privacy Act, we check and record each item below and keep tests that fail if it regresses.

**Findings and fixes.**

| Area | Finding | Fix | Guarded by |
|---|---|---|---|
| PHP packages | Laravel 12.75 had six medium advisories, two about `X-Forwarded-Prefix` changing generated links (password reset links) behind a trusted proxy, plus an open redirect and an operator-injection issue. | Laravel 12.77.0 and Symfony 7.4.26 (patch updates). | `composer audit` clean |
| Proxy headers | `TRUSTED_PROXIES=*` trusted every forwarded header, including `X-Forwarded-Prefix`, which Caddy passes on from visitors. | Only `For`, `Host`, `Port` and `Proto` are trusted; the edge strips `X-Forwarded-Prefix`. | `TrustedProxiesTest` |
| JavaScript packages | 13 advisories (2 critical) in packages shipped to browsers, all indirect. | `npm audit fix`: none left in production packages. 8 moderate remain in lint tooling only (not shipped). | `npm audit --omit=dev` clean |
| Clickjacking | No frame protection: another site could frame SoldSolo sign-in or admin pages. | `X-Frame-Options: SAMEORIGIN` and `frame-ancestors 'self'`; also `object-src 'none'`, `base-uri 'self'`. | `SecurityHeadersTest` |
| Browser features | No permissions policy. | Camera off, microphone only for SoldSolo (Copilot voice), location for "near me", others off. | `SecurityHeadersTest` |
| Access control | Checked every route in the admin, agency, agent and designer areas (over 150). | None found open: all refuse buyers, agency principals (admin routes) and visitors. `designer/apply` is open to signed-in people by design. | `RouteAccessSweepTest` (fails for any new unprotected route) |
| Brute force | Sign-in, two-step codes and sign-in codes were limited; forgot-password and reset-password were not. | Forgot-password uses the public-forms limit (5 a minute, 50 a day per address); reset-password 10 a minute. | `SecurityHeadersTest` |
| Sessions | Secure, HTTP-only, SameSite=Lax cookies in production; debug off; Redis sessions. | No change. | Server template |
| Raw HTML | Seven places insert HTML. | All are server-generated (pagination, QR codes) or escaped (`AgentBranding::signature`); text emails are plain text. No change. | Review |

**Still to do before go-live (not code):** turn off demo mode and the test two-step code; set the
legal entity, ABN and partner agency (see sprint 20.3); rotate the Stripe, portal and mail keys into
the server only.
