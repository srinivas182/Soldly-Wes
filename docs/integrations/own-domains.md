# Own domains for storefronts and email (Sprint 12.4)

Agencies on Pro and Network put their storefront on their own domain and send their emails from it.

## How it works

```
Agency adds harbourrealty.com.au in Storefront → Domain
Soldly shows the records:
  www   CNAME  edge.soldly.com.au
  @     A      <edge IP 1>, <edge IP 2>
  _soldly TXT  soldly-verify=<token>
soldly:domains:check (every 5 minutes for 7 days, then daily) looks them up
  TXT right and www/@ pointing at the edge → the host is active
  storefronts.domain = www host (or the bare host if only that works)
  live listings' pieces are remade (QR codes and links), principals emailed
First visit to https://www.harbourrealty.com.au
  Caddy (on-demand TLS) asks GET /internal/tls/allow?key=…&domain=www.harbourrealty.com.au
  200 → Let's Encrypt certificate issued, renewed by Caddy
The Soldly address (harbour.stores.soldly.com.au) and the other host 301 to the live host
Daily check fails → links fall back to the Soldly address, principals emailed what to fix;
  the domain comes back by itself once the records are right
```

## Set-up (operations)

1. Create two droplets in SYD1 for the edge, install Caddy 2.8 or later, and use
   `deploy/caddy/Caddyfile`. Share the certificate storage between them.
2. Point `edge.soldly.com.au` (A records) at both droplets, and the platform, house and
   `*.stores` hosts at them too.
3. Set in the app: `SOLDLY_EDGE_HOST`, `SOLDLY_EDGE_IPS` (comma separated) and a long random
   `SOLDLY_TLS_ASK_KEY`; set the same key on the edge.
4. Keep `/internal/tls/allow` reachable from the edge only (private network); the key is a
   second lock.

## Sending domains (Amazon SES, Sydney)

- `SOLDLY_SES_REGION` (ap-southeast-2), `SOLDLY_SES_KEY`, `SOLDLY_SES_SECRET`: an IAM user
  allowed `ses:CreateEmailIdentity`, `ses:GetEmailIdentity` and `ses:DeleteEmailIdentity`.
- Adding a domain creates an Easy DKIM identity; the agency adds three CNAMEs
  (`<token>._domainkey → <token>.dkim.amazonses.com`). Once SES verifies them, branded emails,
  proposals, vendor reports, campaign emails and agency replies to buyers use
  `<name>@<domain>`. Reply-To addresses stay on Soldly's inbound domain so replies still reach
  the inbox.
- The page reminds agencies to add SPF (`include:amazonses.com`) and DMARC.
