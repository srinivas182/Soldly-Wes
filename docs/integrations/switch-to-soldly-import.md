# "Switch to Soldly" import tool: design

Built in Sprint 5. Lets an agency or private-sale operator move from Mantis or another system
to Soldly in a day, without losing listings, contacts or portal history.

## Why it matters

Mantis and the agency CRMs (Rex, VaultRE, AgentBox) all export REAXML for portal feeds and CSV
for contacts. Switching cost is the main reason agencies stay with a tool they dislike. A
reliable, self-service import removes that cost and is a key sales lever against Mantis.

## Sources

| Source | Format | What we take |
| --- | --- | --- |
| Mantis, Rex, VaultRE, AgentBox, any REAXML exporter | REAXML (`propertyList` with `residential`, `rental`, `land`, `rural`, `commercial`, `business`, `holidayRental`) | Listings, statuses, prices, addresses, features, images, floor plans, inspection times, agents |
| Any CRM | CSV (members, buyers, vendors) | Contacts, with consent flags |
| Any CRM | CSV (agents / staff) | Team members, roles, phone, licence |
| Image URLs in the REAXML | HTTPS | Photos and floor plans, copied to Soldly storage |

## Flow

1. **Upload** the REAXML file(s) and optional CSVs in the agency back office (or a super admin
   does it for the agency).
2. **Dry run.** Nothing is saved. Soldly shows a report: listings found by category and status,
   agents matched or to be invited, contacts, images to copy, and every problem in plain English
   (missing suburb, unknown category, broken image link, duplicate address).
3. **Map agents.** Each REAXML `listingAgent` is matched to a team member by email, or the agency
   chooses to invite them.
4. **Import.** Runs as a queued job with progress shown; images copy in the background.
5. **Review.** Imported listings arrive as drafts (or keep their live status if the agency
   chooses), tagged with the import batch.
6. **Undo.** A whole batch can be removed within 7 days if something went wrong.

## Rules that protect the agency

- **Keep portal identity.** The REAXML `uniqueID` is stored as `reaxml_unique_id`, so when Soldly
  publishes, the portals update the existing ad rather than creating a duplicate.
- **Idempotent.** Re-running the same file updates the same listings (matched on agency +
  `uniqueID`), never duplicates them.
- **Source recorded.** `listings.source = import:<system>` and `external_ids` keep the original ids.
- **Consent respected.** Contacts without marketing consent are imported as do-not-market.
- **Nothing published automatically.** Portal publishing starts only when the agency confirms.
- **Audit trail.** Every import batch and every record it creates is in the audit log.

## Data model additions (Sprint 5)

- `import_batches`: agency, source system, files, status, counts, report, created by, undo deadline.
- `import_batch_items`: batch, record type and id, outcome, messages.

## Acceptance (Sprint 5)

- Dry run on a real Mantis export with a clear report.
- Full import of all categories with images and agents.
- Re-import updates instead of duplicating; undo removes the batch.
- Portal `uniqueID`s preserved and verified with a test publish.
