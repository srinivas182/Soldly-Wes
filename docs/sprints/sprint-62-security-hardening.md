# Sprint 62: Security hardening

Owner request (24 Dec 2026): make the platform as safe as it can be while it runs on the test domain.
Cloudflare (firewall, bot blocking), alert routing and removing the demo two-step code happen at go-live
on the server and are not part of this sprint, but the launch check now reports each of them.

## Market check

| Product | What they do | Where they fall short |
|---|---|---|
| Mantis | Password sign-in for agents and sellers. | No published two-step login, device list or new-device alerts. |
| Rex | Multi-factor sign-in (2023); admins can make it compulsory (2025); hourly backups. | No self-service list of signed-in devices; no "this wasn't me" link in emails. |
| VaultRE, AgentBox (Reapit Sales) | Password plus optional two-step login; security run by the vendor. | Nothing visible to the agency about where its people are signed in. |
| Buymyplace, realestate.com.au, Domain | Consumer accounts with email codes; new-device emails on the big portals. | Built for consumers, not for an agency's staff and shared data. |

Parity: two-step login (already built), signed backups (go-live item), dependency patching.
Additions that fix the gaps: every user sees and controls their own signed-in devices, gets an email for
each new device with a one-click "This wasn't me" link, and HQ is told about attacks as they happen.

## 62.1 Dependencies, uploads, sessions, launch check

1. **Known vulnerabilities in packages**
   - Upgrade the PHP packages flagged by `composer audit` (33 advisories in 9 packages on 24 Dec):
     Laravel 12.78, Symfony 7.4.27, Guzzle 7.19.1, CommonMark 2.11.3 and their dependencies.
   - Update npm `semver` (moderate ReDoS advisory).
   - CI gains a **Security audit** job: `composer audit --locked` and `npm audit --omit=dev --audit-level=high`.
     A new advisory fails the build.
   - `.github/dependabot.yml`: weekly pull requests for Composer, npm and GitHub Actions, minor and patch
     updates grouped, security updates raised straight away.
2. **Upload scanning** on every request that carries a file (web and API), in one middleware, so no
   upload route can be missed.
   - Built-in checks, always on: the file's real content must match its type (images, PDF, Office,
     CSV, audio, video, fonts); programs (Windows, Linux, Mac), scripts with `#!`, PHP code, HTML or SVG
     with scripts or event handlers, and double extensions such as `photo.php.jpg` are blocked.
   - Virus scanning with ClamAV when `CLAMD_SOCKET` is set (the same setting the document vault already
     uses): the file is streamed from disk to the `clamav` container (compose profile `antivirus`). If the scanner can't be reached the upload is refused, unless
     `SOLDLY_VIRUS_SCAN_FAIL_OPEN=true`. Files above clamd's 25 MB stream limit (mostly video) get the
     built-in checks only.
   - A blocked file gets a plain error on the form ("This file was blocked because it isn't safe to
     store.") and an audit entry `security.upload_blocked`.
3. **Sessions encrypted at rest** by default (`SESSION_ENCRYPT=true`); secure cookies in production.
4. **Launch check security rows**: sessions encrypted, secure cookies, no `.env.bak*` or `.env.*` copies
   next to the app, upload virus scanner on and reachable, Cloudflare in front (go-live), the demo
   two-step code removed (already there).

## 62.2 Sign-in security

1. **Devices**: each browser gets a private device cookie. Settings → Security lists the devices signed in
   to the account (browser, system, last used, last IP, "This device").
   - "Sign out" on any other device; "Sign out everywhere else" (asks for the password).
   - Works with any session store (Redis in production): a revoked device or an older sign-in is signed
     out on its next request. Remember-me cookies are cancelled too.
   - Changing the password signs out every other device.
2. **New-device email**: when an account signs in on a device it hasn't used before (and it has signed in
   somewhere before), the person gets "New sign-in to your account" with the time, browser, system and IP,
   and a **This wasn't me – secure my account** button.
   - The button opens a signed link (valid 7 days) with a confirm button (so mail scanners can't trigger it).
   - Confirming signs out every device, stops trusting all devices, emails a set-new-password link and tells HQ.
3. **Trusted devices**: on the two-step code page, "Trust this device for 30 days" skips the code on that
   device only. Never for HQ staff. "Stop trusting" in Settings → Security; turning two-step login off or
   securing the account clears trust.
4. **Security alerts to HQ** (email to super admins, at most once an hour per alert, plus the audit log):
   - 10 failed sign-ins to one account in 15 minutes, or 25 from one IP address;
   - an account locked after too many attempts;
   - a blocked upload;
   - an account secured with "This wasn't me";
   - an HQ staff account signing in on a new device.
5. **HQ → Security** (super admins): the last 30 days of alerts, sign-in events and blocked uploads, with
   counts for the last 24 hours. The alert emails link to it.

## Not in this sprint (go-live, on the server)

Cloudflare in front of the domain (WAF, bot fight mode, rate rules), alert routing, removing
`SOLDLY_TEST_TWO_FACTOR_CODE`, deleting `/opt/soldly/.env.bak.2026-12-11-1611`, the off-site backup bucket,
turning on the `antivirus` compose profile, and an external penetration test.

## Tests

Feature tests for each item: CI audit config, upload scanner (each blocked kind, clean files pass, clamd
INSTREAM reply parsing, fail closed and fail open), launch check rows, device registration, new-device
email and secure link, sign out one and everywhere, password change, trusted device skip (and never for
staff), alert thresholds and throttling. Frontend tests for Settings → Security and the trust checkbox.
