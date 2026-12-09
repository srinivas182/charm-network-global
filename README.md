# Charm Network Global (CNG) platform

Standalone direct-selling platform for **Charm Network Global**: member and Super Admin back offices, Books Package sales (NMI + Lulu), clothing order sync from the client's Shopify store, a real-time commission engine, the 13-day hold and Paymenture payouts.

Built by **Mayura Consultancy Services (MCS)**. Source code and database are owned by Charm Network Global from Day 1. No backdoors, licence checks or remote switches ([ADR-0008](docs/adr/0008-ownership-and-no-backdoors.md)).

## Stack

| Layer | Choice |
|---|---|
| Back end | Laravel 12, PHP 8.4 (8.3+ supported) |
| Front end | React 19 + TypeScript, Inertia.js 2, Vite, Tailwind CSS v4, shadcn/ui (Radix) |
| Data | MySQL 8 (managed in production), Redis 7 for sessions, cache and queues |
| Jobs | Laravel Horizon (queues), Laravel scheduler |
| Flags | Laravel Pennant |
| Monitoring | Sentry, `/health` endpoint for the load balancer and Better Stack |
| Quality | Pest (unit, feature, architecture), Larastan level 8, Pint, ESLint, Prettier, Vitest |

## Run locally

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
npm ci && npm run dev
```

- App: http://localhost:8080. Local demo accounts (password `password`):
  - `owner@cng.test` (Owner, root member 3333);
  - `support@cng.test` (Support staff);
  - `jane@cng.test` (member, link `/jane`).
- SMS codes are shown on screen in local test mode and written to `storage/logs`. Emails land in Mailpit at http://localhost:8025.
- Queue dashboard: http://localhost:8080/horizon.

## First install on CNG's server

```bash
php artisan migrate --force
php artisan cng:install --email=<owner email> --phone="<owner mobile>"
```

This creates the staff roles, comp plan v30 and root member 3333 (the Owner), then emails the Owner a link to set their password. Production must use Twilio Verify (`TWILIO_DRIVER=twilio`).

## Scale test

```bash
composer perf     # seeds 100,000 members and checks genealogy queries stay under 200 ms
```

## Checks (run before pushing)

```bash
composer check        # Pint, Larastan level 8, Pest
npm run types && npm run lint:check && npm run format:check && npm test
```

## Documentation

- `docs/adr/`: architecture decision records (stack, money, ledger, genealogy, time zone, queues, idempotency, ownership)
- `docs/sprints/`: one document per sprint, with the requirement, market leaders, their weaknesses, our recommendations, and the end-of-sprint review
- `docs/engineering/`: CI, design system, conventions
- `CLAUDE.md`: engineering rules for anyone (human or AI) working in this repo
