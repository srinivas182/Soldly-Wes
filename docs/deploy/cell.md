# Cell 1 on production-grade servers (Sprint 49.1)

> Day-to-day running with several cells (releases in waves, health gate, capacity, incidents): [cells-runbook.md](cells-runbook.md).

Today Soldly runs on one droplet (app, database, Redis, files). This runbook moves it to a **cell**: two or more app
nodes behind a load balancer, managed PostgreSQL with a standby, managed Redis (Valkey) and files on Spaces, all in
Sydney. The code is ready and switched off by default; nothing changes until these steps are run.

**When:** not on 18–19 Dec 2026 (Real Estate Geelong go-live). Choose a quiet evening; agencies are told a day ahead.
Expected read-only time: about 30 minutes, mostly the database copy.

## What the owner approves first

1. The monthly cost: run `deploy/cell/provision.sh 1` (a dry run) to see every resource and size, and price them on
   DigitalOcean's current price list.
2. A Spaces bucket for files (`soldly-files`, Sydney, CDN on) and one for backups (`soldly-backups`), with an access key
   limited to those buckets.

## 1. Create the cell

```
doctl auth init                      # the business's DigitalOcean account
SSH_KEY=<fingerprint> ./deploy/cell/provision.sh 1 --apply
```

Then, in the DigitalOcean control panel:

- **Database:** create the `soldly` database and user; add a connection pool (transaction mode, size 25); allow the
  tag `soldly-cell-1-app` in its trusted sources; connect once and run `create extension if not exists postgis;`.
- **Redis (Valkey):** allow the same tag.
- **Load balancer:** note its private range for `LB_PRIVATE_RANGE`; replace `<lb-id>` in the firewall rules.

## 2. Prepare the nodes

On each app node: create the `deploy` user, add the deploy SSH key, copy `deploy/cell/compose.node.yml`,
`deploy/cell/Caddyfile` and `.env` to `/opt/soldly`. Build `.env` from the current one plus `deploy/cell/env.cell.example`
(database, Redis, Spaces, `FILES_ON_SPACES=true`, `CELL_ID=1`). Keep secrets on the servers only.

The edge image (`ghcr.io/srinivas182/soldly-edge`) is built by GitHub Actions → Cell edge image.

## 3. Move (the read-only window)

On the **old droplet**:

```
cd /opt/soldly
docker compose -f compose.yml exec app php artisan down --retry=60      # visitors see "back shortly"
docker compose -f compose.yml exec -T pgsql sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > backups/move.dump
docker compose -f compose.yml exec app php artisan soldly:files:to-spaces   # needs the Spaces lines in .env; safe to repeat
```

(Run `soldly:files:to-spaces` once earlier in the day too, so the window only copies what changed.)

From **node 1** (it can reach the managed database):

```
scp <old droplet>:/opt/soldly/backups/move.dump /opt/soldly/move.dump
docker compose -f compose.node.yml run --rm -v /opt/soldly/move.dump:/tmp/move.dump app \
    pg_restore --no-owner --no-privileges -d "<managed connection string, direct port, sslmode=require>" /tmp/move.dump
docker compose -f compose.node.yml run --rm -e OLD_DB_HOST=<old droplet private IP> -e OLD_DB_PASSWORD=… app php artisan soldly:db:compare
```

(The app image includes the PostgreSQL client tools.)

`soldly:db:compare` must say **All … tables match**. If not, stop: bring the old droplet back up
(`php artisan up`) and nothing has changed for anyone.

## 4. Switch

1. `NODES="<node 1> <node 2>" ./deploy/cell/deploy-cell.sh <current image tag>` (starts every node; scheduler on node 1).
2. Point DNS (`A` records for the platform domain, `*.` storefront domain and `homes.`) at the load balancer. Agencies'
   own domains follow, because they point at the platform's address or a CNAME to it.
3. Check `https://<domain>/health`: database, cache and storage `ok`, scheduler `ok`, backup `ok` after the first night.
4. Keep the old droplet stopped (not deleted) for 14 days.

## 5. After the move

- Releases: until Sprint 49.6 switches GitHub's deploy to cells, release with `deploy-cell.sh` by hand (node by node,
  health checked). 49.6 adds wave releases across cells with automatic rollback.
- Backups: managed PostgreSQL keeps daily backups for 7 days with point-in-time restore; the nightly copy to
  `soldly-backups` stays for longer history.
- Uptime keeps checking every 15 minutes.

## Rolling back

Until DNS is switched, the old droplet is the live site: `php artisan up` there. After the switch, point DNS back to the
old droplet and run `php artisan up` there; data written in between is copied back with `pg_dump` from the managed
database (`soldly:db:compare` shows what differs).

## Adding a second cell (Sprint 49.3)

1. Make a small shared directory database (managed PostgreSQL, Sydney) and peer the cells' private networks.
2. On every cell, set `CELL_DIRECTORY_CONNECTION=directory` and the `DIRECTORY_DB_*` settings, then run
   `php artisan migrate --force` (the directory tables are made once) and `php artisan soldly:cells:directory-sync`.
3. Provision the new cell with `provision.sh` and give it `CELL_ID=2`. Add it to the directory's `cells` table
   with its private entrance (`internal_url`, e.g. `http://10.20.0.5:8080`, the cell's private load balancer)
   and set the home cell's `internal_url` the same way.
4. Set `CELL_ROUTER=true` on every cell and run `deploy-cell.sh` on each, so every edge gets the routing map.
5. Check: an agency site of cell 2 opened on the shared address gets the `soldly_cell=2` cookie and is served by
   cell 2; a Stripe test webhook for a cell 2 object reaches cell 2 (its logs) and returns 200 to Stripe.

How a request finds its cell: the agency's site address (directory), the ids in webhooks and API calls
(Stripe metadata, `?cell=`, `+c2@` reply addresses, `cl_c2_`/`c2.` credentials), the person's email at sign-in,
then the `soldly_cell` cookie. Untagged means the home cell. Browsers are given the cookie and the edge routes them;
calls from other systems are passed on unchanged so their signatures still check.

## Switching on the agency lock (Sprint 49.2b)

The lock is PostgreSQL row-level security on listings, enquiries, offices, agent profiles and portal accounts. It
never limits the tables' owner or a superuser, so it needs the app to connect as its own role. Do this on the
managed database after the move:

1. As the owner (`doadmin`), make the app role and give it the data, not the tables:
   ```sql
   CREATE ROLE soldly_app LOGIN PASSWORD '<from the password manager>' NOSUPERUSER NOBYPASSRLS;
   GRANT CONNECT ON DATABASE soldly TO soldly_app;
   GRANT USAGE ON SCHEMA public TO soldly_app;
   GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO soldly_app;
   GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO soldly_app;
   ALTER DEFAULT PRIVILEGES FOR ROLE doadmin IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO soldly_app;
   ALTER DEFAULT PRIVILEGES FOR ROLE doadmin IN SCHEMA public GRANT USAGE, SELECT ON SEQUENCES TO soldly_app;
   ```
2. The app uses `soldly_app` (`DB_USERNAME`); the owner goes in `DB_OWNER_USERNAME`/`DB_OWNER_PASSWORD`, and
   migrations, backups and the go-live reset use it (`migrate --database=owner` in `deploy.sh` and `deploy-cell.sh`;
   the "owner" connection in `config/database.php`). **On today's Docker droplet**, `./create-app-db-user.sh` does
   steps 1 and 2 in one go: it makes `soldly_app` with a random password, checks it is limited, updates `.env`
   (starting the lock in `observe`) and restarts the app; Docker's `pgsql` keeps signing in as the owner. The app's pool must be in **session** mode, or direct, with
   `DB_EMULATE_PREPARES=false`; the lock never sets anything on a transaction-mode pool.
3. `AGENCY_DB_LOCK=observe` for a week. Every statement it would limit is logged once to
   `storage/logs/agency-lock-*.log`. Each one is either a missed filter (fix it) or deliberately across agencies
   (wrap it in `AgencyScope::markAcross(...)` or use `acrossAgencies()`).
4. When a week passes with nothing new in the log, `AGENCY_DB_LOCK=on`. To undo, set it back to `observe` or
   `off`; no data changes either way.

## Moving an agency to another cell (Sprint 49.4)

Once per new cell, right after its first `migrate`: `php artisan soldly:cells:id-range` (cell 2 numbers rows from
2,000,000,000,000, cell 3 from 3,000,000,000,000 …), so a moved agency keeps every id. Both cells set
`CELL_MOVE_DISK` to the shared Spaces disk. Tell the agency the time (out of hours); changes pause for a few minutes.

1. Old cell: `php artisan soldly:cells:export-agency <id>`. The agency's people can still look but not change
   anything. The command prints the move file.
2. New cell: `php artisan soldly:cells:import-agency <file>`. Adds the rows (same ids), adds linked people and
   records that are missing (an existing account with the same email is kept), checks every table against the
   export, copies files between the cells' Spaces folders and switches the directory. One transaction: if
   anything fails, the new cell is unchanged and the agency stays in the old cell.
3. Old cell: `php artisan soldly:cells:finish-move <id> --file=<file>`. Refuses if anything changed in the old cell
   after the file was made (make and import it again). Marks the agency as moved; its old copy stays read-only.

To call it off before step 3: `php artisan soldly:cells:export-agency <id> --cancel` in the old cell.
Not carried over: sessions and phone sign-ins (people sign in again), queued jobs in flight, and the audit log
(kept in the old cell).

## Platform-wide pieces (Sprint 49.5)

With a second cell, also set on every cell: `CELL_GLOBAL_INDEX=true` and the same `CELL_SHARED_KEY` (a long random
value from the password manager). Then, on each cell, `php artisan soldly:cells:sync --index --figures`.

- **Listing index:** each cell writes its listings (with the main site's search card) to the directory database as
  they change; the main site's Buy, Rent and Sold search reads it, so buyers see every cell's homes. Portal
  enquiries (Domain) and listing email addresses are routed to the listing's cell through it.
- **HQ settings:** pricing, plans, HQ packages and platform settings are changed in the home cell only and sent to
  every cell hourly (`soldly:cells:sync --push`, signed with the shared key). Run it by hand after a pricing change.
- **Figures:** every cell reports its daily figures (00:40 Sydney); Admin → Cells adds them up for the whole platform.
