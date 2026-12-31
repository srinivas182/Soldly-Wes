# REAXML mapping

How a Soldly listing maps to REAXML, the XML format realestate.com.au and most Australian
portals accept. The REAXML exporter (Sprint 1) implements exactly this table.
Reference: reaxml.realestate.com.au (format documentation and DTD).

## Document and listing element

| Soldly | REAXML | Notes |
| --- | --- | --- |
| `category` + `listing_type` | element name | `PropertyCategory::reaxmlElement()`: `residential`, `rental`, `land`, `rural`, `commercial`, `business`, `holidayRental` |
| `status` | `status` attribute | `ListingStatus::reaxmlStatus()`: active and under offer → `current`; `sold`, `leased`, `offmarket`; anything else → `withdrawn` |
| `updated_at` | `modTime` attribute | Format `YYYY-MM-DD-HH:MM:SS`, Australian local time of the agency |
| `reaxml_unique_id` (or `public_id` when empty) | `uniqueID` | Stable per agency; never reused |
| agency portal account `portal_agency_id` | `agentID` | The portal's id for the publishing (licensed) agency |
| `under_offer_at` set while active | `underOffer value="yes"` | Residential sale only |

## Agents and contact

| Soldly | REAXML | Notes |
| --- | --- | --- |
| lead agent (agent profile) | `listingAgent id="1"` → `name`, `telephone type="BH"`, `telephone type="mobile"`, `email` | Up to two agents (`id="1"`, `id="2"`) |
| Private sale supported by an agency | `listingAgent` = agency enquiry contact | Portals require the agency's contact details, not the vendor's. Enquiries route back to Soldly and on to the seller |

## Price

| Soldly | REAXML | Notes |
| --- | --- | --- |
| `price_min` | `price display="yes|no"` | Search price. `display="no"` when `show_price` is false |
| `price_display` | `priceView` | Text buyers see, e.g. "Offers over $990,000" |
| `price_min` / `price_max` (range) | `price` + `priceView` | `price` holds the lower bound for search; `priceView` shows the range |
| `rent_per_week` | `rent period="weekly" display="yes"` | Rentals |
| `bond` | `bond` | Rentals |
| `sold_price` + `sold_price_disclosed` | `soldDetails` → `soldPrice display="yes|no"`, `soldDate` | Sold listings |
| `auction_at` + `sale_method = auction` | `auction date="…"` | |

## Address

| Soldly | REAXML |
| --- | --- |
| `display_street_address` | `address display="yes|no"` (street hidden when `no`) |
| `unit_number` | `subNumber` |
| `street_number` | `streetNumber` |
| `street_name` | `street` |
| `suburb_name` | `suburb display="yes"` |
| `state` | `state` |
| `postcode` | `postcode` |
| — | `country` = `AUS` |

## Description and features

| Soldly | REAXML | Notes |
| --- | --- | --- |
| `property_type` | `category name="…"` | e.g. `House`, `Unit`, `Townhouse`, `Villa`, `Apartment`, `Acreage`; land and rural use their own category lists |
| `headline` | `headline` | |
| `description` | `description` | Plain text with line breaks. Since Sprint 71.1 the chosen accessibility items (and the seller's accessibility details) are added as a last sentence, because realestate.com.au's accessibility filters search the description |
| `bedrooms` | `features/bedrooms` | |
| `bathrooms` | `features/bathrooms` | |
| `ensuites` | `features/ensuite` | |
| `toilets` | `features/toilets` | |
| `garages` / `carports` / `car_spaces` | `features/garages`, `features/carports`, `features/openSpaces` | `openSpaces` = car_spaces − garages − carports |
| `features` codes | `features/*` and `allowances/*` | e.g. `pool` → `poolInGround`, `air_conditioning` → `airConditioning`, `solar_panels` → `solarPanels`, `dishwasher` → `dishwasher`, `built_in_robes` → `builtInRobes` |
| `land_area` + unit | `landDetails/area unit="squareMeter|hectare|acre"` | |
| `building_area` + unit | `buildingDetails/area unit="squareMeter"` | |
| `energy_rating` | `buildingDetails/energyRating` | |
| `year_built` | (not in REAXML) | Shown on Soldly only |

## Media and inspections

| Soldly | REAXML | Notes |
| --- | --- | --- |
| photos ordered by `position`, hero first | `objects/img id="m"`, then `a`, `b`, `c` … | Up to 36 images; JPEG, PNG or static GIF, max 10 MB |
| floor plans | `objects/floorplan id="1"`, `id="2"` | Must be images (JPEG/PNG), not PDF |
| video | `videoLink href="…"` | YouTube or Vimeo URL |
| virtual tour | `externalLink href="…"` | |
| documents | (not sent) | Shared through Soldly's document vault |
| upcoming inspections | `inspectionTimes/inspection` | Text like `20-Dec-2026 10:00am to 10:30am` |

## Validation before sending (Sprint 1)

Each portal's rules are checked before a listing is queued: at least one image, image formats and
sizes, floor plans as images, required address fields, price present or explicitly hidden, and
category valid for the element. Failures show in plain English on the listing with a one-click fix.
