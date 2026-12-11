# Sprint 18.8: storefronts on the main domain

Status: built (11 December 2026). The owner asked for agency storefronts at
`<agency>.soldsolo.com.au` rather than `<agency>.stores.soldsolo.com.au`: an agency uses either
that address or its own domain, so the extra level adds nothing. It also keeps every Soldly
address one level deep, which Cloudflare's free certificates cover if the proxy is ever used.

## What changed

- Production `.env`: `SOLDLY_STOREFRONT_BASE_DOMAIN` is the platform domain. DNS: one `*` record
  instead of `*.stores`.
- Agency sign-up never gives out Soldly's own sub-domains: the reserved list now includes homes,
  developers, edge and common service names, plus the first label of whatever house,
  developers, edge and platform hosts are configured under the storefront base.
- Certificate check (`OwnDomains::tlsAllowed`): a host under the storefront base that isn't a
  storefront now falls through to Soldly's own hosts, so homes. and developers. still get
  certificates when they share the base domain.
- Nothing changes for set-ups with a separate storefront base (the previous tests pass unchanged).

## Checks

- [x] `StorefrontsOnPlatformDomainTest`: platform, www, homes, developers and storefront hosts
  resolve correctly; certificates for those only.
- [x] `AgencyJoinTest`: an agency named "Homes" or matching a configured host gets `-agency` added.
