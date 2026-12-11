# Sprint 19: super admin access and a modern look

Status: 19.1 built (11 December 2026); 19.2 to 19.5 to be specified in this file before each starts.

The owner asked (11 December 2026): how the super admin signs in, and for every page to look
modern and professional like the market leaders, with a proper footer; the sign-in page looked
basic. Owner decisions: the super admin is private (no demo button), `admin@soldsolo.com.au`;
the redesign covers sign-in and sign-up, a full footer everywhere, the public marketing pages
and the back offices.

| Sub-sprint | Scope |
| --- | --- |
| 19.1 | Super admin access: set-up command, no printed passwords, staff kept through demo rebuilds |
| 19.2 | Sign-in, sign-up, password reset, two-step login and invitation pages |
| 19.3 | Full footer on the platform site, storefronts and the house site; slim footer in back offices |
| 19.4 | Public marketing pages: home, pricing, about, help, contact, developers |
| 19.5 | Back offices: header, navigation, dashboard cards for every role |

## 19.1 Super admin access

Found while checking: the seeder printed the generated super admin password, and seeding runs
inside the GitHub deploy, so the password appeared in public Actions logs. The account was
given a new random password on the server, and the owner deletes those logs.

- `php artisan soldly:admin <email>` creates or promotes a super admin (`--support` for
  read-only support staff), marks the email verified and prints a one-time set-password link
  (valid 60 minutes). Two-step login is then required at first sign-in, as before.
  `--reset-two-factor` for a lost phone; `--revoke` removes staff access and the password.
- The seeder never prints a password; it prints the command to run instead.
- The nightly demo rebuild keeps staff accounts' password and two-step login
  (`PlatformStaffSnapshot`), so the admin isn't locked out every morning.
- `SOLDLY_ADMIN_EMAIL` in the production `.env` template (`admin@<domain>`).

Checks: `PlatformAdminCommandTest` (create and link works, promote, support, two-step reset,
revoke, bad email, seeder output has no password, staff survive a rebuild).

### 19.1 addition: test sign-in code (owner's request, 11 December 2026)

The owner asked that, while testing, staff sign in with email, password and the code 123456
instead of setting up an authenticator app.

- `SOLDLY_TEST_TWO_FACTOR_CODE` (six digits) works only when demo mode is on. Staff are then
  asked for a code after their password and the fixed code is accepted; no authenticator set-up
  is forced (admin area, developer portal). Real authenticator codes still work.
- With demo mode off it is ignored, and real two-step login is required as before.
- Must be removed, with demo mode, before real customers use the site.

Checks: `TestTwoFactorCodeTest` (6 tests, including that the code does nothing on the live site).
