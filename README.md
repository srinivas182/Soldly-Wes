# SoldSolo

SoldSolo is a private-sale property platform for Australia. Sellers run their own sale with AI tools,
buyers find and offer on homes, and partner agencies provide licensed portal access and paid help.

Built by Mayura Consultancy Services for Wes.

## Stack

- Laravel 12 (PHP 8.3), modular monolith
- Inertia + React + TypeScript + Tailwind CSS, with server-side rendering
- PostgreSQL with PostGIS and pgvector, Redis, Meilisearch, S3-compatible storage
- Pest, PHPStan (Larastan, level 8), Pint, ESLint, Prettier, Vitest
- GitHub Actions CI; hosting in AWS Sydney (ap-southeast-2)

See `docs/adr/` for architecture decisions and `docs/sprints/` for sprint specifications.

## Local setup

```bash
docker compose up -d          # PostgreSQL + PostGIS, Redis, Meilisearch, Mailpit, MinIO
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
npm ci
composer dev                  # app server, queue worker, logs and Vite together
```

Mailpit: http://localhost:8025 · MinIO console: http://localhost:9001

## Checks

```bash
vendor/bin/pint --test        # PHP code style
vendor/bin/phpstan analyse    # static analysis, level 8
vendor/bin/pest --parallel    # backend tests
npm run lint:check            # ESLint
npm run format:check          # Prettier
npm run types                 # TypeScript
npm test                      # Vitest
```

## CI

Draft pull requests run only the lint and static checks. The full test suite runs when a pull
request is marked ready for review. Unaffected parts are skipped, superseded runs are cancelled,
and nothing re-runs on main after merge.
