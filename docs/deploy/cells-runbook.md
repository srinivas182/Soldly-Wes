# Running Soldly on cells: the runbook (Sprint 49.6)

The one page for day-to-day operation once there is more than one cell. Setting up cell 1 on production-grade
servers, the agency lock, moving agencies and the platform-wide pieces are in [cell.md](cell.md); this page links
to it rather than repeating it.

## The parts

| Part | Where | What it does |
|---|---|---|
| A cell | Its own app nodes, managed PostgreSQL, Redis, Spaces folder | Serves its agencies completely. Cell 1 is the home cell: Soldly's own storefront, private sellers, buyers. |
| The directory | The home cell's database (a shared directory database later) | Which cell each agency, site address and person is in; the listing index; each cell's release. |
| The edge | Caddy on every node, `cells.caddy` | Sends each request to the right cell. |
| Admin → Cells | Super admins, home cell | Every cell's size, figures, release and wave; the multi-cell switches. |

## Releasing a new version (49.6)

One image for every cell, released in waves by `deploy/cell/release-waves.sh <image tag>`, run from the machine that
holds `cells.conf` (copy `cells.conf.example`; one line per cell: id, wave, node addresses with node 1 first) and SSH
access to the nodes. Set `HQ_NODE` to node 1 of the home cell so each cell's release shows in Admin → Cells.

1. **Wave 0**, internal cells (demo, test agencies): released, then must pass the health gate over 10 minutes.
2. **Wave 1**, one customer cell: released, then watched for 30 minutes, checked every 5 minutes.
3. **Wave 2 and up**, everyone else, 3 cells at a time, each must pass the gate over 10 minutes.

Inside a cell, `deploy-cell.sh` runs the migrations once, then replaces the nodes one at a time; a node that does
not answer `/health` goes back and the cell stays on the old release.

**The health gate** (`php artisan soldly:cells:release-health --minutes=10`, run on the cell): fails when more than
1% of requests were server errors, 95% of pages took longer than 1,000 ms, or more than 5 jobs failed. A quiet
cell (under 50 requests) is judged on errors and failed jobs only. Limits: `CELL_GATE_*` in `config/cell.php`.
Every request is counted per minute by `RecordRequestHealth` (kept two hours in Redis).

**When a cell fails** it goes back to the release it was on by itself, Admin → Cells shows "Rolled back" with the
reason, and the release stops: cells not reached stay where they are. Fix, build a new image, release again.
To finish a stopped release after a fix without starting over, list only the remaining cells in a copy of
`cells.conf` and run the script with `CELLS_CONF=` that file.

**Rehearse** with `DRY_RUN=1 ./release-waves.sh <tag>`: prints every step without connecting
(`FAKE_FAIL=<cell>` shows what a failure does).

### Database changes are two-step

A wave can stop or roll back with some cells on the new code and some on the old, so every release must work with
the database of the one before it:

- **Adding** (tables, nullable columns, columns with defaults, indexes) goes in any release.
- **Removing or renaming** goes in two releases: first stop using it (and, for a rename, add the new one and write
  both), then remove it in a later release. That migration carries a comment `// two-step: stopped using in <release>`.
- A test (`WaveReleaseTest`) fails any new migration that removes or renames without that note.

## Health and alerts

- `/health` on every node: database, Redis, queue, scheduler heartbeat, disk, and which cell it is.
- The hourly and daily jobs run on node 1 of each cell only (`--profile scheduler`).
- Long jobs (videos, imports, newsletters, Academy) run on their own `queue-long` worker and queue
  (`redis-long`, up to an hour each); everything else on `queue` (Sprint 48.15).
- Uptime checks (GitHub Actions → Uptime) watch the public addresses every 15 minutes.

## Capacity: when to open a new cell

Open a new cell when a cell reaches the size the load test proved (`soldly:loadtest:seed` + `cell-capacity.js`),
or when its gate figures at the busiest hour run at more than half the limits. Nothing moves; existing agencies
stay. Today every new agency signs up in the home cell; sending new sign-ups to the newest cell (and marking a cell
`full` in `cells.status`) is to be built together with cell 2, before cell 1 is full.

### The load test (sizing one cell)

On a cell built only for the test (never a live cell): `SOLDLY_LOADTEST=true`, then

```
php artisan soldly:loadtest:seed --agencies=5000 --agents=4 --listings=8
```

makes 5,000 agencies, 25,000 sign-ins (`principal@aN.load.test`, `agentN@aN.load.test`, password "password") and
40,000 listings. Then GitHub → Actions → Load test → Run workflow, script `cell-capacity`, the cell's address,
agencies 5000, visitors 200 (about 1,000 people signed in at once: 5% of 20,000 agents). Pass: 95% of pages built in
under 0.5 s and under 1% errors, for the public search and the back office separately. Raise the visitors until it
fails; the cell's size is the agencies at the last pass, with a margin of a third. Record the result below.

| Date | Cell size (nodes, database) | Agencies | Visitors | 95% of pages | Errors | Result |
|---|---|---|---|---|---|---|
| 11 Dec 2026 | Demo droplet (2 vCPU, 4 GB) | 1 | 20 (public pages) | under 0.3 s | 0% | Pass (baseline) |
| _to run_ | Cell 1 as in cell.md | 5,000 | 200 | | | |

## Incidents

1. **Is it one cell or all?** Admin → Cells and each cell's `/health`. One cell: the problem is inside it. All:
   the edge, the directory or a release.
2. **A release caused it:** run `deploy-cell.sh <previous tag>` with that cell's `NODES` (the previous tag is in
   `.deployed` history and Admin → Cells). Two-step changes make this safe.
3. **The directory is down:** each cell keeps serving its own agencies from cache; new sign-ins on the main site
   and the main site's search wait. Restore the directory database first.
4. **A noisy agency:** pause its imports or campaigns (Admin → Agent tools → sending health), or move it to its own
   cell (cell.md, "Moving an agency").
5. **Restore from backup:** managed PostgreSQL point-in-time restore for the cell; files are in Spaces with
   versioning. Practise once a quarter on a copy.

## Checklists

**New cell:** cell.md "Adding a second cell", then `soldly:cells:id-range`, the shared `CELL_SHARED_KEY`,
`CELL_GLOBAL_INDEX=true`, a line in `cells.conf` (wave 2), a dry run, and one release to it alone.

**Before every release:** CI green and merged; migrations two-step; `DRY_RUN=1` once if `cells.conf` changed.

**After every release:** Admin → Cells shows every cell Live on the new tag; nothing red in the uptime checks.
