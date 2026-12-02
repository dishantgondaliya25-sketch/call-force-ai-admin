# Call Force AI – Super-Admin Platform

A full-stack SaaS administration platform for managing multi-tenant AI voice calling organizations, AI voice agents, credit packages, wallets, verified test-mode payments, financial calling ledgers, and queue-driven outbound calling campaigns.

> **Simulation Notice**: Outbound campaigns use `FakeDialerService` to generate realistic call outcomes, durations, costs, and revenues locally. **No real telephone calls are placed.**

---

## Technology Stack

- **Backend**: Laravel 11, PHP 8.2+ (PHP 8.4 compatible), MySQL (XAMPP), Laravel Sanctum, Eloquent ORM, Form Requests, Queues & Jobs
- **Frontend**: React 18, TypeScript, Vite, Tailwind CSS, Axios, React Router, Recharts, Lucide Icons, React Hook Form
- **Payments**: Razorpay & Stripe test-mode adapters (HMAC SHA-256 webhook signature verification + idempotent atomic wallet crediting) plus a clearly separated Local Demo Payment Adapter when gateway keys are not configured
- **Testing & Docs**: PHPUnit Feature Tests (SQLite `:memory:`), Postman Collection (`docs/postman_collection.json`)

---

## Key Features

- **Role-Based Admin Auth (Sanctum + HTTP 403 Enforcement)**:
  - **Super Admin**: Full access across organizations, agents, packages, payments, finance, campaigns, admin users, audit logs, and settings
  - **Finance**: Dashboard financial metrics, payments, wallet transactions, calling ledger, organization-wise financial reports, CSV export (HTTP `403` on org/agent/campaign/admin management)
  - **Support**: Organizations CRUD & activation, AI agents management, campaign status visibility (HTTP `403` on financial reports & payment management)
- **Analytics Dashboard**: 8 database-driven KPI cards, Monthly Revenue vs Cost chart, Organization Growth chart, Recent Transactions, Recent Organizations, Recent Calls, and Campaign Activity.
- **Organization Management**: Paginated directory, multi-filter (search, status, date range, SMS, Call Transfer, Caller Memory), bulk activate/deactivate/delete, soft delete, CSV export, and organization detail view with agents, calling stats, and wallet ledger.
- **AI Voice Agent Management**: Inbound/outbound, SIP/Web routing, voices, supported languages, call transfer phone configuration, search and filters.
- **Packages, Wallets & Idempotent Payments**: Credit package CRUD (safe delete), Razorpay/Stripe test-mode order creation, cryptographic webhook signature validation, unique `(gateway, event_id)` deduplication, `lockForUpdate()` atomic wallet crediting, and isolated Local Demo Payment Adapter.
- **Finance & Calling Ledger**: Server-side SQL aggregations, profit/loss (`profit = revenue - cost`) and margin % (`(profit / revenue) * 100` with zero-revenue guard), org/agent/date/PnL filters, org-wise breakdown, and CSV export.
- **Outbound Campaigns & Fake Dialer**: CSV/XLSX upload with E.164 validation, deduplication, custom JSON columns, configurable max contacts, queue jobs (`DispatchCampaignBatchJob` / `ProcessCampaignContactJob`) with DB locking, single-active-campaign-per-agent rule, per-org concurrency limits, active-phone conflict protection, Start/Pause/Resume/Stop controls, live polling, and CSV report export.

---

## Installation & Setup

```bash
# 1. Install PHP dependencies
composer install

# 2. Configure environment
cp .env.example .env
php artisan key:generate

# 3. Create MySQL database `call_force_ai` and run migrations + demo seeder
php artisan migrate --seed

# 4. Install frontend dependencies
cd frontend && npm install
```

### Running Locally

Start the Laravel API, Queue Worker, and React Vite dev server in separate terminals:

```bash
# Terminal 1: Laravel API
php artisan serve

# Terminal 2: Queue worker (processes outbound campaign fake dialer jobs)
php artisan queue:work

# Terminal 3: React Admin Frontend (proxies /api -> http://127.0.0.1:8000)
cd frontend && npm run dev
```

Open `http://localhost:5173` in your browser.

---

## Demo Login Credentials

| Role | Email | Password |
| :--- | :--- | :--- |
| **Super Admin** | `admin@callforce.test` | `Password@123` |
| **Finance** | `finance@callforce.test` | `Password@123` |
| **Support** | `support@callforce.test` | `Password@123` |

---

## Seeded Demo Dataset

Running `php artisan db:seed` populates:
- **3** role-based demo admin accounts (`super_admin`, `finance`, `support`)
- **3** credit packages (`Basic` ₹999 / 1,000 cr, `Standard` ₹2,499 / 3,000 cr, `Premium` ₹4,999 / 7,000 cr)
- **50** organizations and **200** AI voice agents
- **60** payment & wallet credit records
- **5** outbound campaigns with contacts across draft/paused/completed/stopped states
- **20,000** calling transactions bulk-inserted in chunks for fast financial aggregation testing

---

## Running Automated Tests

Automated tests use isolated SQLite `:memory:` via `phpunit.xml` so your seeded MySQL database is never modified:

```bash
php artisan test
```

Covered suites:
- `tests/Feature/AuthAndRbacTest.php` — login, invalid credentials, inactive user block, role enforcement (403)
- `tests/Feature/OrganizationTest.php` — CRUD, multi-filtering, soft delete, Finance/Support permissions
- `tests/Feature/PaymentWebhookTest.php` — Razorpay HMAC signature verification, duplicate webhook idempotency, single wallet credit, Support 403
- `tests/Feature/FinanceTest.php` — SQL ledger totals, profit/margin calculation, PnL filtering, org-wise totals, Support 403
- `tests/Feature/CampaignTest.php` — CSV import deduplication, pause/resume/stop preserving completed calls, single-active-campaign-per-agent, org concurrency limits, active phone conflict checks

---

## API Documentation

Import `docs/postman_collection.json` into Postman. All protected endpoints require `Authorization: Bearer <token>` returned by `POST /api/v1/auth/login`.

---

## Architectural Decisions & Notes

- **Pure-PHP XLSX + CSV Contact Parser**: Because `ext-zip` is disabled in the default local XAMPP PHP build, `ContactFileParser` reads `.csv`/`.txt` via `fgetcsv` and `.xlsx` via `gzinflate` + `SimpleXML` without requiring extra PHP extensions.
- **Cross-Driver SQL Aggregations**: Monthly revenue/cost and organization growth queries inspect the active PDO driver (`sqlite` vs `mysql`) so `php artisan test` runs in `:memory:` SQLite while local/production runs against MySQL.
- **Webhook Idempotency**: `webhook_events` enforces a unique `(gateway, event_id)` index combined with `DB::transaction()` + `lockForUpdate()` on `payments` and `organizations`.
- **Known Limitations**:
  - Razorpay/Stripe checkout redirects require valid test-mode keys in `.env`; when unset, checkout uses `LocalDemoGateway` (`mode: local_demo`) and exposes `POST /api/v1/payments/{id}/demo-complete` instead of faking gateway webhook verification.
  - Campaign live progress uses 3-second polling while a campaign is `running` rather than WebSockets/Pusher to keep local setup dependency-free.
