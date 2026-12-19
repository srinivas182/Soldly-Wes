# Sprint 49: Cells (scale-out, isolation, one release for everyone)

Status: approved by the owner (Srini, 16 Dec 2026) with all six recommendations; built after Sprint 15, one sub-sprint at
a time. Nothing is merged on 18–19 Dec, and production changes (moving cell 1, switching on new guards) wait until
after Real Estate Geelong's go-live.
49.1 built: the app runs on managed services when the .env says so, and changes nothing until then. PostgreSQL TLS
(`DB_SSLMODE`, `DB_SSLROOTCERT`), PgBouncer transaction pools (`DB_EMULATE_PREPARES`), a read copy (`DB_READ_HOST`,
sticky after writes); the 'local' and 'public' disks on Spaces (`FILES_ON_SPACES`, one folder per cell, public files
from the Spaces CDN) through an in-house Flysystem adapter (`SpacesAdapter`, signed with the existing `SignatureV4`,
because Composer packages can't be installed in the build environment); idea screenshots and Academy videos read
through the disk. Tools: `soldly:files:to-spaces` (copies uploads to the cell's folder, repeatable) and
`soldly:db:compare` (row counts table by table against the old database; the move stops on any difference).
`deploy/cell/`: `provision.sh` (doctl, dry run unless `--apply`: VPC, PostgreSQL 16 with a standby, Valkey, app
nodes, TCP load balancer with the PROXY protocol, firewall), `compose.node.yml`, the edge image (Caddy with shared
certificates in Redis; built by GitHub Actions → Cell edge image), `deploy-cell.sh` (migrate once, then node by node
with health checks and rollback), `env.cell.example`. Runbook: `docs/deploy/cell.md`. The move itself is run by the
owner after 19 Dec (cost approved first).
49.2 built: `App\Domain\Cells\Cell` and `config/cell.php` (`CELL_ID`). The home cell leaves `CELL_ID` empty and tags
nothing, so every id already in Stripe, inboxes and partners' systems still works: anything untagged is the home
cell's. Other cells tag: Stripe metadata `cell` on every call that sends metadata, and on every checkout (copied to
the payment or subscription it creates); API client ids and secrets `cl_c2_…`/`sk_c2_…` and tokens `c2.…`; reply
addresses `c-…+c2@`; Twilio callback URLs `?cell=2`. `Cell::of()` reads the cell back from any of these for the router
(49.3). `/health` reports the cell. Outbox events stay inside their cell; 49.5 adds the cell when it forwards them to
the global index. Portal enquiry addresses (`listing-<id>@`) are routed by listing through that index.

49.3 built: the directory (`cells`, `cell_hosts`, `cell_people` as email hashes, `cell_agencies`) in this database
while there is one cell and in a shared directory database after (`CELL_DIRECTORY_CONNECTION`); kept current as
storefronts, own domains, people and agencies change (`DirectorySync`, writes never break a save) and repaired nightly
(`soldly:cells:directory-sync`, 01:10 Sydney). The router (`Router`, `RouteToCell` middleware, off until
`CELL_ROUTER=true`): agency site addresses by directory; webhooks and API calls by the ids they carry, passed on
unchanged with the original host and a loop guard, 503 with Retry-After when a cell is down; sign-in by the person's
email (sent to their cell's sign-in page with the email filled in); then the `soldly_cell` cookie, which the edge
reads to route browsers directly (`soldly:cells:edge-map` writes `cells.caddy`; each cell has a private entrance on
port 8080 for peered networks). The certificate check accepts other cells' domains, so one edge can answer them.
Not done here: a person in two cells choosing an agency on screen (they go to the cell they used last; the cookie
keeps their choice), and portal (Domain, REA) and SRE callbacks, which go to the home cell until 49.5's listing index
can route them by listing.

49.2b built: row-level security policies on listings, enquiries, offices, agent profiles and portal accounts with the
same rule as the agency scope (no agency set: everything; an agency set: only its rows, for reads and writes).
`AgencyLock` tells the database the agency before each statement in an agency's request that touches those tables,
unless the statement is marked as deliberately across agencies: `acrossAgencies()` and removing the agency scope mark
it automatically (`AgencyBuilder`), and plain queries use `AgencyScope::markAcross()`. Only changes are sent, and
never on a transaction-mode pool. `AGENCY_DB_LOCK` = off (default), observe (logs each statement it would limit to
`agency-lock-*.log`) or on. The whole test suite passes in observe mode; its list of 101 statements is the review
baseline (`docs/deploy/agency-lock-baseline.md`), and the buyer-activity lookups (across agencies by design) are
marked. It takes effect only when the app connects as its own role rather than the tables' owner; the steps, and a
week in observe mode on live traffic before switching on, are in `docs/deploy/cell.md`.

49.4 built: `soldly:cells:id-range` (each cell's ids in its own range, so moves keep ids and every link, JSON
included); `AgencyExport` finds everything the agency owns through the database's foreign keys (its agency_id rows
and rows hanging off them, never another agency's) plus the records they point to; `AgencyImport` inserts in a safe
order (optional links filled in after), matches people by email, checks every table by checksum and switches the
directory, all in one transaction; files are copied between the cells' Spaces folders. Commands export (pauses the
agency: `PauseMovingAgency` answers 423 to changes), import, finish-move (refuses if anything changed since the file
was made) and --cancel. The nightly directory repair leaves moved agencies alone. Steps in docs/deploy/cell.md.

49.5 built: `listing_index` in the directory database, written from the outbox by `ListingIndexConsumer` with the
main site's search card; the main site's search reads it when `CELL_GLOBAL_INDEX=true` (tested to give the same
results as the local search for every filter); the router sends Domain enquiries and `listing-…@` emails to the
listing's cell through it. `HqSync`: the home cell sends platform settings, plans and HQ packages to every cell
hourly, signed with `CELL_SHARED_KEY` (`/internal/cells/hq` refuses unsigned calls and never runs in the home cell);
each cell reports its daily figures to `cell_metrics`. Admin → Cells (super admins, linked from the overview):
every cell with its agencies, people, site addresses, indexed listings and subscriptions, the platform totals, and
which multi-cell settings are on. Command `soldly:cells:sync --push --figures --index`.

49.6 built: `deploy/cell/release-waves.sh` releases one image in waves from `cells.conf` (wave 0 internal cells;
wave 1 one customer cell watched 30 minutes, checked every 5; then 3 cells at a time), with a health gate after each
and per-cell rollback to the release it was on; the release stops at the first failure, so a bad release only reaches
cell 0 or the first customer cell (`DRY_RUN=1` rehearses it). The gate (`soldly:cells:release-health`) reads per-minute
counts kept by `RecordRequestHealth`: server errors over 1%, 95% of pages over 1,000 ms, or more than 5 failed jobs.
Each cell's release and how it went is recorded in the directory (`soldly:cells:release-report`) and shown on Admin →
Cells. Database changes are two-step, and a test fails any new migration that removes or renames without a
`two-step:` note. Load test kit: `soldly:loadtest:seed` (load-test cells only, refuses with real people on the cell)
fills a cell with 5,000 agencies, 25,000 sign-ins and 40,000 listings; `deploy/loadtest/cell-capacity.js` (GitHub →
Load test → `cell-capacity`) runs visitors and signed-in agents and principals together against the 0.5 s / 1% target.
The full-size run needs a load-test cell on DigitalOcean (owner's go-ahead for the cost); until then the working
estimate of 3,000–5,000 agencies per cell stands. Runbook: `docs/deploy/cells-runbook.md`.

Finding (16 Dec), and why RLS moved to 49.2b: only five models use the agency scope (listings, enquiries, offices,
agent profiles, portal accounts), and the code has 229 deliberate cross-agency queries (networks managing member
offices, matching, the main site, imports, the Feed API), many of them run while an agency member is signed in. A
database rule keyed to "the signed-in agency" would block those, so each needs classifying first (agency-only,
network, platform) with the guard following that classification. The production database is also still the Docker
superuser, which ignores row-level security; the guard only takes effect on the managed database with a
non-superuser app role, after the move. 49.2b does the review and the guard, switched on after 19 Dec.
Goal (owner, 16 Dec): Soldly must take every agency in Australia (35,000–45,000 agencies, ~45,500 real estate
businesses in 2026) with their agents, working at the same time; be isolated, easy to maintain, and get one release
to everyone. Start with one cell; add cells as agencies join.

## Where we are today (checked 16 Dec)

- One Laravel app and one PostgreSQL database for every agency. Agency data carries `agency_id` and every query on
  agency-owned models is filtered by a global scope (`BelongsToAgency`), so agencies never see each other's data.
- One DigitalOcean droplet in Sydney (77 GB disk) running Docker: web app, 2 queue workers, scheduler, SSR, and
  PostgreSQL and Redis in containers on the same machine. Nightly backup on the droplet only (not yet off-site).
- Already ready for scale-out: web servers keep no state, heavy work runs on queues, every listing change goes through
  the outbox (feeds, matching, notifications, partners), files can live on DigitalOcean Spaces (`listing.store`).
- Last load test (11 Dec): 20 users at once, ~4 requests a second, pages built in under 0.3 s for 95% of requests.
  Enough for the beta and Real Estate Geelong; it says nothing about thousands of agencies.

What breaks first as agencies grow: the single database (connections, disk, backups and restores get slow), the one
machine (any fault takes everyone down), one release reaching everyone at once (a bad release hits everyone), and
noisy neighbours (one agency's big import or campaign slows everyone).

## How others do it

| Who | Approach | Strength | Weakness |
| --- | --- | --- | --- |
| Most CRMs for agents (Mantis, Rex, VaultRE, AgentBox) | Shared SaaS, agencies separated in the data; their inner design isn't published | Simple to run; one update for all | One fault or slow release reaches every customer |
| Salesforce | "Instances": many customers per instance, each instance its own stack; customers can be moved between instances | Faults and releases stay inside an instance; scales to very large numbers | Needs a routing layer and a mover; more to operate |
| Slack | Moved to cells (by availability zone) so a fault in one cell doesn't take the service down | Small blast radius; drain a bad cell | Complex routing for cross-cell features |
| One database (or server) per customer | Each customer fully separate | Strongest separation | 40,000 databases to upgrade, back up and monitor; cost and release time grow with every customer |

**Recommendation: cells.** Agencies are pooled inside a cell (separated in the data, as now); cells are separated
from each other (their own servers, database, cache and file area). This is the Salesforce-style middle path:
isolation where it matters, one codebase and one image, and cost that grows by cells, not by agencies.

## Design

### A cell

A complete Soldly: 2–3 app servers behind a load balancer, queue servers, scheduler, managed PostgreSQL (primary plus
standby in Sydney), managed Redis, and its own folder on Spaces. Every cell runs the same image; cells differ only in
settings (`CELL_ID`, database, cache, storage prefix). Sized for **about 3,000–5,000 agencies** each, to be confirmed
by the 49.6 load test. 35,000–45,000 agencies = roughly 8–12 cells.

### What sits above the cells (small, shared)

1. **Directory.** Which cell each agency, domain and person is in. Small database, cached at the edge. Holds no
   agency data.
2. **Router at the edge.** Sends each request to the right cell: agency sub-domains and custom domains by host;
   sign-in by email (the directory finds the person's cell); after sign-in, a signed cell cookie. Webhooks (Stripe,
   portals, SRE, Twilio, inbound email) by the ids they carry, which include the cell.
3. **Global listing index.** Every cell's outbox feeds one search index, so the main site, buyer search, alerts, the
   public Feed API and the SRE feed still see every listing. Listings are still written only in their cell.
4. **HQ layer.** Pricing, plans, HQ packages, the Academy library, What's new and HQ reports. Settings are pushed to
   every cell; the daily figures (Sprint 15A) come back from every cell and are added up, so Revenue and growth shows
   the whole platform.
5. **Identity.** An agency's people live in its cell. A person in two cells (rare: an agent moving agencies) is asked
   which agency to sign in to; the move tool (49.4) brings their history across when they change agency.

Private sellers and buyers on Soldly's own storefront live in the **home cell** (cell 1). Real Estate Geelong and
the first agencies stay in cell 1.

### Releases to everyone, safely

One image, one pipeline, released in waves with a health gate between each:

1. **Cell 0** (internal: demo and test agencies) first.
2. **One customer cell** next, watched for 30 minutes (errors, response time, failed jobs).
3. **All other cells**, a few at a time.

Database changes are made in two steps (add, then remove in a later release), so a wave can stop or roll back
without breaking a cell still on the old code. A cell that fails its health check rolls back on its own. Everyone has
the release within about an hour; a bad release only ever reaches cell 0 or the first customer cell.

### Isolation inside a cell (strengthened)

- PostgreSQL row-level security on agency tables, as a second guard under the existing scope, so a missed filter
  can't show another agency's rows.
- Fair use: per-agency limits on imports, campaign sends and AI jobs, and per-agency queues for big jobs, so one
  agency can't slow its cell.

### Moving an agency between cells

Export everything with that `agency_id` (rows and files), import into the new cell, check counts and checksums, then
switch the directory. The agency is read-only for a few minutes during the switch (scheduled out of hours, agency told
in advance). The Sprint 34 move tools are reused. This is also how a large franchise group gets a cell of its own.

## Sub-sprints

| Part | What | Needs | Size |
| --- | --- | --- | --- |
| 49.1 | Cell 1 made production-grade: managed PostgreSQL with standby, managed Redis, files on Spaces, load balancer, 2–3 app servers, backups off the droplet, tested restore | owner: DigitalOcean spend | M |
| 49.2 | `CELL_ID` everywhere: ids that leave a cell carry the cell (Stripe objects, reply emails, API credentials, phone callbacks); cell-aware storage paths (done in 49.1); health reports the cell | 49.1 | S |
| 49.2b | Row-level security on agency tables, after a review of every cross-agency query (see the finding below) | 49.2 | M |
| 49.3 | Directory and router: agencies, domains and people to cells; edge routing by host, sign-in email and cell cookie; webhook routing | 49.2 | L |
| 49.4 | Agency move between cells (export, import, verify, switch, read-only window); admin page with status | 49.3 | M |
| 49.5 | Global listing index from every cell's outbox; HQ settings pushed to cells; HQ figures added up across cells; Admin → Cells (health, size, agencies per cell, release wave) | 49.3 | L |
| 49.6 | Wave releases with health gates and per-cell rollback; load test sized for 5,000 agencies in one cell (target: 95% of pages under 0.5 s, under 1% errors); runbook | 49.5 | M |

Order: 49.1 → 49.6, each its own branch and PR, green in CI and merged before the next. 49.1 can start in the new year
without the rest (it is worth doing on its own). Cell 2 is only created when cell 1 nears its measured limit.

## Running cost (to confirm with DigitalOcean's current prices)

One production-grade cell (49.1) costs several times today's single droplet: app servers, a two-node managed
database, managed Redis, a load balancer and Spaces. The shared layer above the cells is small. Cost grows by cells
(each serving thousands of agencies), not by agencies. Exact monthly figures will be priced from DigitalOcean's
current list before 49.1 starts, for the owner's approval.

## Decisions to confirm (recommendation first)

1. **Cells, pooled agencies inside each** (recommended) — rather than one database per agency.
2. **Start with one cell; add cells by measured load** (recommended) — rather than several cells on day one.
3. **Size limit per cell set by the 49.6 load test** (recommended; working estimate 3,000–5,000 agencies).
4. **Private sellers and buyers on Soldly's own storefront in the home cell** (recommended).
5. **Large franchise groups can have their own cell** as a premium option (recommended; price set in admin).
6. **All cells in Sydney for Australia**; other countries get their own cells in their own region when Soldly
   launches there (data stays in-country).

## Risks and how they're handled

- Cross-cell features (search, HQ reports, people moving agency) need the shared layer: built in 49.3 and 49.5,
  tested with two cells in CI before cell 2 exists in production.
- Routing mistakes: the directory is the single source of truth, cached with a short life; a wrong-cell request is
  redirected, never served.
- More to run: one image, one pipeline, Admin → Cells and the runbook keep it to the same day-to-day work as one cell.

## What does not change for agencies

Their address, sign-in, data and features stay the same. Moving cells is invisible apart from a short read-only window
for the rare agency that is moved.
