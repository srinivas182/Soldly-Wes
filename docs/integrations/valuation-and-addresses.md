# Price estimates and address lookup

Sprint 1.3. Code: `app/Domain/Valuation`, `app/Domain/Geo/Address`, config `config/valuation.php`.

## Address lookup

`AddressLookup` is resolved to a chain: the configured driver, the fallback, then suburbs.
Providers that are not set up are skipped, and a provider that fails hands over to the next.

| Driver | What it gives | Set up |
| --- | --- | --- |
| `gnaf` (recommended) | Every Australian street address, from G-NAF in our own Meilisearch. No per-lookup fees; data stays in Australia | `MEILISEARCH_HOST`, `MEILISEARCH_KEY`, then `php artisan soldly:gnaf:import <G-NAF Core .psv>` (download G-NAF Core from data.gov.au; about 15 million rows, plan about 4 GB of search memory). Re-run each quarterly release |
| `addressfinder` | Street addresses from Addressfinder, paid per lookup | `ADDRESSFINDER_KEY`, `ADDRESSFINDER_SECRET` |
| `suburbs` | Suburb names only, from our suburbs table | Always available |

G-NAF is published under CC BY 4.0: credit "Incorporates or developed using G-NAF ©
Geoscape Australia" on the site (added with the SEO pages in Sprint 1.6).

## Price estimates

`EstimateService` asks each provider in `VALUATION_ESTIMATORS` in order and stores the result
in `price_estimates`. The same address and details reuse the stored answer for 7 days (provider
calls cost money); after a provider failure the answer is kept for one hour only.

| Provider | Notes |
| --- | --- |
| `domain` | Domain Properties API: `_suggest` to find the property, then `priceEstimate` (low, mid, high, `priceConfidence`). Client credentials with the `api_properties_read` scope. **Before launch:** sandbox sign-off (`DOMAIN_API_BASE_URL=https://api.domain.com.au/sandbox`), confirm the price unit (`DOMAIN_API_PRICE_DIVISOR`, default 100, from Domain's published example) and confirm the terms allow showing estimates to the public |
| `suburb_median` | Fallback from published open data. Always low confidence and labelled "suburb price guide", never as a property estimate. Load with `php artisan soldly:medians:import file.csv --source="<publisher and report>" --source-url=<link>`; columns: suburb, state, postcode, property_type (house or unit), median_price, sales_count, period_end. Medians older than 18 months are ignored |

A licensed AVM (PropTrack, Cotality or Pricefinder) can be added as another `PriceEstimator`
without changing the pages; Wes chooses the production provider.

Honesty rules (Sprint 1 spec): every figure shows its source and date; low confidence and
"no estimate" lead to a free price review instead of a misleading number; demo medians are
labelled "Demo data, not real prices".

## Track my property

Double opt-in: the confirmation email must be clicked before anything is sent; the consent
and its wording are stored (`consents`). `soldly:tracks:send` runs daily at 08:15 Sydney time
and sends the monthly estimate to tracks that are due. Every email has a one-click stop link.
