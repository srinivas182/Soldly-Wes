# ADR 0004: Transactional outbox for listing changes

Status: accepted (8 December 2026)

## Decision

Listing, media and inspection changes write an `outbox_events` row in the same database
transaction as the change (`SavesInTransaction` + model events). Each registered consumer gets
an `outbox_deliveries` row. A unique `DispatchOutbox` job runs right after commit, and
`soldly:outbox:dispatch` sweeps every minute. Deliveries are claimed atomically, kept in order
per listing and consumer, retried with back-off and marked failed after the last attempt.

## Why

- Portal publishing must never miss a change or send one that was rolled back. Queuing a job
  directly from a model event can do both; the outbox cannot.
- Domain requires real-time listing updates; dispatch-after-commit gives that, the sweep gives
  safety.
- Per-consumer deliveries keep a slow or failing portal from blocking matching or notifications.
- The event id is a natural cursor for the Feed API's "changes since" endpoint.

## Consequences

- Delivery is at least once. Consumers must be idempotent.
- The outbox grows with activity; `soldly:outbox:prune` keeps 30 days of delivered events.
