# Sprint 0.5: Event and sync backbone

Part of Sprint 0 (approved 8 December 2026).

## Requirement

Every listing change must reliably reach everything that depends on it: portal publishing
(realestate.com.au, Domain and others), the Listings Feed API for partner portals, buyer
matching and notifications. No change may be lost, sent twice to a portal by mistake, or
applied out of order.

## Market leaders

| Leader | What they do | Where they fall short |
| --- | --- | --- |
| Mantis | Automated portal feeds on a schedule | Changes wait for the next feed run; the agency sees little about what was sent, what failed or why |
| Rex / VaultRE / AgentBox | Push to many portals | Feed errors are often found by the agent on the portal, not surfaced in the CRM |
| Domain (API) | Real-time listing API with processing reports | Requires listings to be sent in real time, not batched, so a scheduled-only feed is not enough |

## What Soldly adopts and improves

- **Transactional outbox.** A listing change and its event are saved in the same database
  transaction, so an event exists if and only if the change was saved.
- **One delivery per consumer.** Each consumer (portal publishing today; matching,
  notifications and others later) gets its own delivery record, retried independently.
- **Near real time** (processed right after the change is committed) with a one-minute safety
  sweep, which meets Domain's real-time requirement.
- **In order per listing.** A consumer never handles a newer change for a listing before an
  older one.
- **Retries with back-off** (1, 5, 15, 60, 180 minutes …) and a clear failed state after the
  last attempt, ready for the back office to show and fix.
- **Change feed for partners.** Events keep an increasing id, so the Feed API (Phase 3) can
  answer "what changed since X" straight from the outbox.

## Design

- `outbox_events`: ULID, aggregate type and id, agency, event type, payload, per-listing
  version, time.
- `outbox_deliveries`: event, consumer, status (pending, processing, done, failed),
  attempts, next attempt time, last error, processed time.
- Events: `listing.created`, `listing.updated` (changed fields), `listing.status_changed`
  (from / to), `listing.deleted`, `listing.restored`, `listing.media_changed`,
  `listing.inspections_changed`.
- Consumers are listed in `config/outbox.php`. Each declares which events it wants and must be
  idempotent (at-least-once delivery).
- First consumer: **syndication**, which queues the listing on every portal it is selected for
  (sent in Sprint 1).
- Commands: `soldly:outbox:dispatch` (scheduled every minute, also triggered after commit)
  and `soldly:outbox:prune` (daily; keeps 30 days for the Feed API).

## Acceptance checklist

- [x] Outbox and delivery tables
- [x] Events written atomically with listing, media and inspection changes
- [x] Per-listing versions
- [x] Dispatcher with claiming, ordering per listing, retries, back-off and failure
- [x] Syndication consumer queues portal states
- [x] Dispatch after commit plus scheduled sweep; prune command
- [x] Tests for atomicity, ordering, retries, idempotency and the consumer
