# Developer portal (Sprint 13.1)

The developer portal runs on its own host, `SOLDLY_DEVELOPERS_DOMAIN` (production:
`developers.soldly.com.au`), from the same Laravel app. `StorefrontResolver` returns
`developers` for that host, and routes in `DeveloperPortalController::routes()` answer only
there (`site:developers`). The session cookie is host-only, so signing in on the portal is
separate from signing in on soldly.com.au.

## Set-up

- DNS: `developers.soldly.com.au` points to the platform load balancer, with its certificate.
- `.env`: `SOLDLY_DEVELOPERS_DOMAIN=developers.soldly.com.au`.
- Developers must turn on two-factor authentication before using their apps (`EnsureDeveloper`).

## How access works

- Each app has a sandbox client (`sbx_…`, secret `sk_test_…`) and a live client (`app_…`,
  secret `sk_live_…`). Rolled secrets keep working for 24 hours.
- **Sandbox:** client credentials give a token for the app's own sandbox agency
  (`agencies.is_sandbox`), made on first use with about 40 listings and the people around them.
  `Outbox::SANDBOX_CONSUMERS` lets sandbox events reach only partners' webhooks.
- **Live:** an agency principal or admin approves the app at `/oauth/authorize` (authorisation
  code with PKCE, S256 only). Approval creates an `api_clients` row for that agency
  (`developer_app_id`), so the existing API middleware, scopes, call log and the agency's
  switch-off all apply unchanged. Refresh tokens last 30 days and rotate; reusing one, or a
  code, ends every token for that agency.
- Apps asking for personal-information scopes (`ApiScopes::PERSONAL`) wait for Soldly's review
  at `/admin/developers` before agencies can approve them. Admins can suspend an app everywhere.

## Webhooks

An app has one webhook address, events and signing secret. `DeveloperApps::syncWebhooks` keeps a
`webhook_endpoints` row for every agency that approved the app. Each app's test inbox
(`/inbox/<token>` on the portal host) stores deliveries for a day. The webhook sender saves
deliveries to it directly, with no network call.

## Reference docs

`/docs/reference-v1` is read from `public/developers/openapi-v1.yaml`, so the reference and the
contract are the same file. The YAML must parse with Symfony YAML, which is checked by the
developer portal tests.
