# Sprint 28: Integrations in the super admin

Srini asked (12 December 2026) for every outside service to be connected from the super admin, as in
MCS's other platforms, "with steps or tips to follow, get and update", and for Brevo (API) as the
email service. Today every key lives in the droplet's `.env`, so each change needs SSH, an edit and a
restart. Each sub-sprint is one PR.

## Market leaders

- **Mantis, Rex, VaultRE, AgentBox:** hosted products; their staff connect services, and agencies
  connect their own portals and CRMs in an "Integrations" screen with a status per connection.
- **Laravel products sold to many clients (e.g. Bagisto, Akaunting, Invoice Ninja):** a settings
  screen per service with masked secrets, "Send test email" and similar checks, stored encrypted.
- **Where they fall short:** secrets shown in full to anyone with the screen; no check that a key
  works until something fails for a customer; no record of who changed what; and no help on where
  to find each key. We fix all four.

## Decisions

- **Where secrets live.** Encrypted in the database with the app key, in `integration_settings`.
  The browser never receives a secret: only "set, ending 1a2b". Server-level settings that the app
  can't run without (app key, database, Redis, domains) and the host's backup script stay in `.env`.
- **Which wins.** A value saved on the page overrides `.env`; anything not saved on the page keeps
  coming from `.env`, so nothing that works today breaks. Each field says where its value comes from.
- **Who.** Super admins change settings after re-entering their password (Laravel's password
  confirmation, three hours). Support staff see the list and status only. Every save and test is in
  the audit log, with field names but never values.
- **When it takes effect.** At once for web pages; background workers are told to restart
  (`queue:restart`) on every save, and the scheduler starts fresh each minute.
- **AI provider.** Amazon Bedrock with Australian inference profiles stays the default and the
  recommendation: requests are processed only in Sydney and Melbourne. Claude API (direct) is added as
  a choice, with a plain warning that requests are then processed outside Australia (Anthropic
  offers only "global" or "us" processing), which matters for the Australian Privacy Principles
  (APP 8) and SoldSolo's "your data stays in Australia" promise.
- **Email.** Brevo through its HTTP API (`api.brevo.com/v3/smtp/email`) is added as the email service,
  alongside SMTP. Demo mode still captures every email and text.

## 28.1 The Integrations page, AI, email, text messages and address lookup

**What we build.**
- Admin › Integrations (`/admin/integrations`): every integration grouped (AI, Messages, Payments,
  Sign-in and security, Property data, Storage, Marketing, Calendars and CRMs) with a status:
  Connected, Set on the server, Not set up, or Last test failed.
- A page per integration: what it does, numbered steps to get the keys (with the provider's links),
  tips, the fields, Save, and Test connection with a plain result.
- In this sub-sprint: **AI** (provider: Bedrock, Claude API or off; keys; test writes one sentence),
  **Email** (Brevo API or SMTP; sender name and address; test sends an email to the signed-in admin),
  **Text messages** (Twilio SID, token, SMS and WhatsApp numbers; test checks the account and, if a
  mobile is given, sends a text), **Address lookup** (suburbs or Addressfinder; test looks up an
  address).

**Tests.** `IntegrationsTest` (store, mask, override, permissions, audit, tests), `BrevoTransportTest`,
`AnthropicClientTest`, vitest for both pages.

## 28.2 Payments, sign-in, property data, storage, marketing, calendars and CRMs

Stripe, Google sign-in, Cloudflare Turnstile, Domain API (estimates), ABR (ABN checks), DigitalOcean
Spaces (photos and documents), Meta and LinkedIn (campaigns), Google and Microsoft calendars, and the
VaultRE and Eagle CRM partner keys, each with steps, tips and a test where the provider has one. The
backup bucket is shown as "set on the server" with the steps, because the backup script runs on the
host.
