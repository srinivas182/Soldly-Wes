# Sprint 0.3: Core data model

Part of Sprint 0 (approved 8 December 2026).

## Requirement

The core records every later sprint builds on: offices, agent profiles, one listing model for
all property types, media, inspections, enquiries, portals and per-portal listing status,
Australian suburbs and postcodes, the REAXML field mapping, and demo data matching the mockups.

## Market leaders

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| Mantis | Separate listing areas for residential sales, land, rural, rentals, holiday, commercial and business; custom fields; portal feeds | Seven menus and seven forms for what is one listing; custom fields bolt on rather than fit the model |
| Rex, VaultRE, AgentBox | Rich listing records and REAXML export to many portals | Agency-only: no private-seller ownership or seller-facing view of the same record |
| realestate.com.au / Domain | Define the listing data the market uses (REAXML, Domain API) | They are destinations, not a system of record |

## What Soldly adopts and improves

- **One listing model.** Category (residential, land, rural, rental, holiday, commercial,
  business) and property type are fields, not separate systems. One form adapts to them.
- **Owned by a seller, supported by an agency.** A listing can belong to a private seller and
  be published through a licensed agency, or be a full-service agency listing.
- **REAXML-ready from day one.** Every field maps to REAXML so portal publishing (Sprint 1) is a
  translation, not a rebuild.
- **Status per portal per listing**, so the back office can show live / sending / rejected with
  the reason, as in the approved mockup.
- **Status rules in code.** A listing can only move between statuses that make sense (for
  example, draft → pending approval → active → under offer → sold).
- **Price range stored as numbers** alongside the display text, for search, matching and
  price-guide (underquoting) checks.

## Records

| Record | Key fields |
| --- | --- |
| Office | agency, name, address, suburb, phone, email, head office |
| Agent profile | agency, user, office, slug, title, bio, photo, licence number, state, expiry, REA and Domain agent ids |
| Suburb | name, postcode, state, latitude, longitude (PostGIS point on PostgreSQL) |
| Listing | public id, agency, seller, lead agent, office, type (sale/rental), category, property type, status, sale method, address (with hide-street option), location, headline, description, price display + min/max, rent per week, bond, beds, baths, ensuites, toilets, car spaces, land and building area, year built, energy rating, features, auction / available / sold dates, sold price and disclosure, source, REAXML unique id |
| Listing media | type (photo, floor plan, video, virtual tour, document), storage path or URL, order, caption, size, hero flag |
| Inspection | listing, start, end, type (open home / private), capacity, host |
| Enquiry | listing, contact details, message, source (web, realestate.com.au, Domain, Homely, email, SMS, WhatsApp), status, assigned to, buyer account, received at |
| Portal | key, name, method (REAXML, API, feed), active |
| Agency portal account | agency, portal, encrypted credentials, portal agency id, status |
| Listing portal status | listing, portal, status, portal listing id, last error, last sent, last live, attempts |

## Data and tooling

- `php artisan soldly:suburbs:import <csv>` loads the national suburb and postcode list
  (Australia Post or ABS data, or an open CC BY dataset) at deployment. Demo suburbs are seeded.
- `DemoSeeder` creates the Northbank Property agency, team, offices and listings used in the
  approved mockups.
- Backend CI moves to PostgreSQL 16 + PostGIS so tests run on the production database engine.
- `docs/integrations/reaxml-mapping.md` maps every listing field to REAXML.

## Acceptance checklist

- [x] Migrations for all records above, with indexes and foreign keys
- [x] PostGIS location column and spatial index on PostgreSQL
- [x] Models, enums and relationships; agency-owned records use `BelongsToAgency`
- [x] Listing status rules and price-range validation
- [x] Suburb import command
- [x] Demo seeder matching the mockups
- [x] REAXML mapping document
- [x] Backend CI on PostgreSQL + PostGIS
- [x] Tests for models, scoping, status rules, import and seeding
