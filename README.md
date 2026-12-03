# Call Force AI — Super-Admin Panel

Admin panel for an AI calling platform. Organizations own AI voice agents,
buy credit packages, and every call creates a ledger entry with our cost and
the revenue we charge them. This repo is the take-home task for the
Call Force AI interview — fake data only, no real product code, design,
logos, or text copied.

- **Backend:** Laravel 12 (PHP 8.2+), MySQL, Sanctum API tokens, database queue
- **Frontend:** Next.js 14 + TypeScript (App Router), plain CSS
- **Payments:** Stripe test mode, idempotent webhook

## Setup (under 10 commands)

Prerequisites: PHP 8.2+, Composer, Node 18+, MySQL 8 (XAMPP is fine).

```bash
# 1. Create the database (in phpMyAdmin or mysql CLI)
CREATE DATABASE call_force_ai;

# 2. Backend
cd backend
cp .env.example .env          # edit DB_* for your MySQL (XAMPP: 127.0.0.1:3306, root, no password)
composer install
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve              # API at http://127.0.0.1:8000

# 3. Queue worker (in a second terminal — campaigns are dialled by jobs)
php artisan queue:work

# 4. Frontend (in a third terminal)
cd ../frontend
cp .env.example .env.local    # NEXT_PUBLIC_API_URL=http://127.0.0.1:8000/api
npm install
npm run dev                    # UI at http://127.0.0.1:3000
```

Tests: `cd backend && php artisan test` (12 tests, SQLite in-memory).

## Submitting (GitHub)

```bash
git remote add origin https://github.com/<your-username>/call-force-ai.git
git push -u origin main
```

Make the repo public, or private and invite the reviewer. Commits were made
as the work progressed (backend → frontend → smoke-test fixes → README),
not as one final upload. Never commit `backend/.env` (real keys live only
there); `.env.example` is the only env file in git.

## Test logins (password for all: `password123`)

| Email | Role |
|---|---|
| super@callforce.test | Super Admin — everything |
| finance@callforce.test | Finance — packages, payments, finance view/export, orgs read-only |
| support@callforce.test | Support — orgs/agents/campaigns view + edit, no finance/payments/delete |

## What is built

- **Auth + RBAC** — `roles`, `permissions`, `role_permission`, `role_user`
  tables. Permissions are checked on the API by `CheckPermission`
  middleware (`permission:organizations.delete`, …). The frontend only hides
  buttons; the backend is the real check.
- **Dashboard** — active/inactive orgs, active agents, calls/revenue/cost/
  profit this month, monthly revenue vs cost (12 months). All SQL aggregates.
- **Organizations** — server-side pagination, search, status/date-range/
  feature filters (SMS, call transfer, caller memory), CRUD, activate/
  deactivate, soft delete, bulk actions, CSV export, detail page with agents,
  wallet balance and transactions.
- **Agents** — filter by org/status/inbound-outbound/SIP-web; CRUD with voice,
  languages, call-transfer settings.
- **Packages** — CRUD + purchase history.
- **Payments (Stripe test mode)** — `POST /api/packages/{id}/checkout`
  creates a Checkout Session and a pending payment. The webhook
  `POST /api/webhooks/stripe` verifies the signature (when a webhook secret
  is configured) and credits the wallet. Idempotency has two guards in
  `WalletService`: the Stripe event id is UNIQUE in `stripe_events`, and a
  payment already `paid` is never credited again. Gateway keys are stored
  encrypted (`GatewaySetting`, `encrypted` cast) and the API only ever
  returns the last 4 characters.
  - **No Stripe keys?** Checkout returns a fake session and the message
    tells you to use `POST /api/payments/{id}/simulate-success`, which acts
    like a completed webhook with a fresh event id. Real test keys go in
    `.env` (`STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`) — never in git.
  - With real keys, point Stripe at the webhook with the Stripe CLI:
    `stripe listen --forward-to 127.0.0.1:8000/api/webhooks/stripe`.
- **Finance** — per-call ledger (`call_transactions`: cost, revenue, stored
  profit = revenue − cost), filters, CSV export, org-wise totals with
  margin % (`profit / revenue × 100`), `profit_filter=profit|loss`.
- **Campaigns** — upload a CSV (`.xlsx` works only if PhpSpreadsheet is
  installed; otherwise upload CSV). Phones must be E.164
  (`^\+[1-9]\d{7,14}$`); invalid rows are rejected with row + reason,
  duplicates inside the file are removed, list capped at 5,000 contacts.
  One active/paused campaign per agent; numbers already in another active
  campaign of the same org are blocked. `DialCampaignJob` (database queue)
  dials up to the per-org `concurrency_limit` (default 5) at a time using
  `FakeDialer` (random answered/declined/failed/unanswered; answered calls
  write a ledger row). Live progress counts, pause (stops picking up new
  contacts), resume (re-dispatches the job), stop (pending → cancelled),
  history with filters, per-campaign CSV report.
- **Seeders** — 50 organizations, 200 agents, 20,000 transactions (chunked
  raw inserts), 5 packages, demo campaigns. Indexes on
  `organization_id`, `agent_id`, `called_at`, `status`, `phone`,
  `stripe_events.event_id` (unique). Eager loading (`with`/`withCount`)
  everywhere; no N+1.
- **Tests** — `tests/Feature`: role permissions, webhook idempotency (same
  event twice = one credit), finance totals/margin/profit-loss filters,
  campaign CSV validation, one-active-per-agent, pause/stop.
- **Bonus** — audit log (`audit_logs`, who did what, when, on which record;
  `GET /api/audit-logs`); admin 2FA (TOTP, no extra package —
  `POST /api/auth/2fa/enable|verify|disable`, secret stored encrypted);
  queued monthly finance email (`php artisan finance:monthly-report`,
  scheduled 1st of month 08:00, mail driver `log` by default).

## Decisions (what I chose, what I skipped, why)

- **Laravel 12, not 11 (and PHP 8.2, not 8.4).** The brief allows
  "Laravel 11+", and the project started on Laravel 11 — but on PHP 8.2.12
  `composer install` failed twice. First, the lock file (generated on
  PHP 8.3) pinned `laravel/pint` v1.32.3, which needs PHP ^8.3. Second,
  and worse, modern Composer blocks Laravel 11 entirely: Laravel 11 has
  security advisories with no fix in 11.x (e.g. PKSA-yxbx-3c9s-cjt9 /
  CVE-2026-128083, fixed only in 12.71.0 and 13.40.0), and Laravel 11
  security support ended 12 Mar 2026 — so every 11.31–11.57 release is
  blocked. Hiding that with `policy.advisories.block=false` would have
  shipped a known-vulnerable, end-of-life framework, so instead the
  backend was upgraded to Laravel 12 (`laravel/framework ^12.71`,
  locked v12.75.0). Laravel 12 still requires only PHP ^8.2, so it runs
  unchanged on XAMPP's PHP 8.2.12. No application code had to change for
  the upgrade — Laravel 12 keeps the same `bootstrap/app.php` structure,
  routing, middleware, Sanctum and queue APIs used here — and all 12
  tests still pass. The project targets PHP 8.2 and uses no 8.3-only
  syntax; it also runs on 8.4 unchanged.
- **Pint pinned to 1.30.4.** The last Pint release that supports PHP 8.2
  is v1.30.4 (1.30.5+ needs PHP ^8.3), so `composer.json` pins
  `laravel/pint` to exactly `1.30.4`. `config.platform.php` is set to
  `8.2.12` in `backend/composer.json`, so the lock file is generated for
  PHP 8.2.12 even when the developer machine runs a newer PHP.
  `laravel/sail` (v1.71.0) and `laravel/pail` (v1.3.0) both resolved fine
  on the 8.2.12 platform, so neither was removed.
- **If you already extracted the old zip:** the old `composer.lock`
  cannot install on PHP 8.2.12. Delete the old `backend/vendor` and
  `backend/composer.lock`, then extract the new zip (or copy its
  `backend/composer.json` + `backend/composer.lock`) and run plain
  `composer install` — no `composer update` needed. If you are starting
  fresh, just extract the new zip and follow the setup commands above.
- **Stripe test mode (not Razorpay).** The brief allows either; Stripe's
  webhook + Checkout Session flow is the cleanest way to demonstrate
  idempotency, and test keys are free.
- **Database queue, not Redis.** XAMPP has no Redis by default; the
  database queue driver works everywhere and is enough for the fake dialer.
  Swap `QUEUE_CONNECTION` to `redis` for production.
- **SQLite for tests, MySQL for the app.** Tests run on SQLite in-memory
  (fast, portable, no MySQL needed on the reviewer's machine). The app
  itself is verified against real MySQL 8 (`migrate:fresh --seed`).
  In this VM the system MySQL was unusable (MariaDB data dir), so a fresh
  MySQL 8 datadir was initialised under `workspace/mysql-data-callforce`
  on port 3307 — that folder is git-ignored and not part of the project.
  On XAMPP use the normal 3306 settings in `backend/.env.example`.
- **5000-contact cap, concurrency 5.** A cap stops one upload from
  starving the queue; 5 concurrent calls per org is a realistic default
  and is configurable per campaign.
- **CSV-first uploads.** XLSX parsing needs PhpSpreadsheet; it is not
  bundled, so `.xlsx` returns a clear 422 telling the user to upload CSV.
  The upload path, validation, and dedupe are identical either way.
- **Skipped:** real telephony (fake dialer instead, by design), live
  Stripe keys (placeholders only), Redis, and a second admin-2FA app
  integration (TOTP secret + `otpauth://` URL is provided instead).

## Project layout

```
call-force-ai/
  backend/    Laravel 12 API (app/Models, app/Http/Controllers,
              app/Services/{FakeDialer,WalletService,StripeService,TwoFactorService},
              app/Jobs/DialCampaignJob, database/migrations|factories|seeders,
              tests/Feature)
  frontend/   Next.js 14 + TypeScript (app/* pages, lib/api.ts, lib/types.ts)
```

## Interview cheat-sheet (how it works, in one line each)

- Login → Sanctum token → `auth:sanctum` + `permission:*` on every route.
- Wallet credit → Stripe event id UNIQUE + paid-status guard, inside a DB
  transaction with row locks.
- Finance totals → one SQL `GROUP BY organization_id` with `SUM()`; margin
  is computed from those sums, never by looping rows in PHP.
- Campaign dialling → queued job, batch of `concurrency_limit`, re-dispatch
  while pending contacts remain; pause/stop are checked before every batch.
