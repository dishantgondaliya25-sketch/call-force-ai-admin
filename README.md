# Call Force AI – Super-Admin Platform

A full-stack SaaS administration platform for managing multi-tenant AI voice calling organizations, AI voice agents, credit packages, wallets, verified test-mode payments, financial calling ledgers, and queue-driven outbound calling campaigns.

> **Simulation Notice**: Outbound campaigns use `FakeDialerService` to generate realistic call outcomes, durations, costs, and revenues locally. **No real telephone calls are placed.**

---

## Features Implemented

- **Role-Based Admin Authentication (Sanctum + HTTP 403 Enforcement)**:
  - **Super Admin**: Full access across organizations, AI agents, packages, payments, finance, campaigns, admin users, audit logs, and settings.
  - **Finance**: Dashboard financial metrics, payments, wallet transactions, calling ledger, organization-wise financial reports, and CSV export (`HTTP 403` on organization, agent, campaign, or admin management).
  - **Support**: Organization CRUD and activation, AI agent management, and campaign status visibility (`HTTP 403` on financial reports, payment management, and organization deletion).
- **Analytics Dashboard**: 8 database-driven KPI cards (Total/Active/Inactive Organizations, Active AI Agents, Calls This Month, Total Revenue, Total Cost, Total Profit), Monthly Revenue vs Cost chart, Organization Growth chart, Recent Transactions, Recent Organizations, Recent Calls, and Campaign Activity.
- **Organization Management**: Server-side paginated listing, search (name, email, phone), multi-filters (status, creation date range, SMS, Call Transfer, Caller Memory), bulk activate/deactivate/delete, soft delete, CSV export, and an Organization Detail view with agents, recent transactions, and calling statistics.
- **AI Voice Agent Management**: CRUD, activate/deactivate/delete, search, filters (organization, status, inbound/outbound, SIP/web), supported languages, and call-transfer phone configuration.
- **Packages, Wallets & Idempotent Payments**: Credit package CRUD (safe delete when purchase history exists), purchase history view, Razorpay & Stripe test-mode adapters with HMAC SHA-256 webhook signature verification, unique `(gateway, event_id)` deduplication, `lockForUpdate()` atomic wallet crediting, and an isolated Local Demo Payment Adapter (`mode: local_demo`) when real test keys are unavailable.
- **Finance & Calling Ledger**: Server-side SQL aggregations, profit/loss (`profit = revenue - cost`) and margin percentage (`(profit / revenue) * 100` with zero-revenue protection), organization/agent/date/profit-only/loss-only filters, search, organization-wise totals, and CSV export.
- **Outbound Campaigns & Fake Dialer**: CSV/XLSX contact upload with E.164 validation, duplicate removal, custom JSON columns, configurable max contact limits, Laravel queued jobs (`DispatchCampaignBatchJob` / `ProcessCampaignContactJob`) with DB row locking, single-active-campaign-per-agent rule, per-organization concurrency limits, active-phone conflict checks across org campaigns, Start/Pause/Resume/Stop controls (preserving completed calls), live progress polling, and CSV report export.

---

## Technology Stack

- **Backend**: Laravel 11, PHP 8.2+ (PHP 8.4 compatible), MySQL / MariaDB (XAMPP), Laravel Sanctum, Eloquent ORM, Form Requests, Queues & Jobs
- **Frontend**: React 18, TypeScript, Vite, Tailwind CSS, Axios, React Router, Recharts, Lucide Icons, React Hook Form
- **Payments**: Razorpay Test Mode & Stripe Test Mode adapters + isolated Local Demo Payment Adapter
- **Testing & API Docs**: PHPUnit Feature Tests (SQLite `:memory:`), Postman Collection (`docs/postman_collection.json`)

---

## Prerequisites

- **PHP** `>= 8.2` (tested locally on PHP `8.2.12`) with `pdo_mysql`, `pdo_sqlite`, `openssl`, `mbstring`, `bcmath`, `curl`, `fileinfo`
- **Composer** `>= 2.5`
- **MySQL / MariaDB** (e.g., XAMPP MySQL running on `127.0.0.1:3306`)
- **Node.js** `>= 18` and **npm** (tested locally on Node `v24.11.1`, npm `11.6.2`)

---

## Installation & Setup

```bash
# 1. Install PHP dependencies
composer install

# 2. Copy environment template and generate application key
cp .env.example .env
php artisan key:generate

# 3. Create the `call_force_ai` database in MySQL, then run migrations & demo seeder
php artisan migrate --seed

# 4. Install frontend dependencies
cd frontend && npm install
```

### Database Configuration

1. Start MySQL in XAMPP (or your local MySQL server).
2. Create an empty database named `call_force_ai` (`CREATE DATABASE call_force_ai;`).
3. Verify the database settings in `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=call_force_ai
   DB_USERNAME=root
   DB_PASSWORD=
   ```
4. Run `php artisan migrate --seed` to create all tables and populate demo data.

### Starting the Application

Run the backend API, queue worker, and frontend dev server in separate terminals:

```bash
# Terminal 1 — Backend API (http://127.0.0.1:8000)
php artisan serve

# Terminal 2 — Queue Worker (processes outbound campaign fake dialer jobs)
php artisan queue:work

# Terminal 3 — Frontend React App (http://localhost:5173, proxies /api -> http://127.0.0.1:8000)
cd frontend && npm run dev
```

Open `http://localhost:5173` in your browser. (On Windows PowerShell where `npm.ps1` execution is restricted, use `npm.cmd run dev` and `npm.cmd run build`.)

---

## Demo Login Credentials

Seeded by `DatabaseSeeder` (local demo accounts only):

| Role | Email | Password |
| :--- | :--- | :--- |
| **Super Admin** | `admin@callforce.test` | `Password@123` |
| **Finance** | `finance@callforce.test` | `Password@123` |
| **Support** | `support@callforce.test` | `Password@123` |

---

## Seeded Demo Dataset

Running `php artisan db:seed` creates:
- **3** role-based demo admin accounts (`super_admin`, `finance`, `support`)
- **5** default platform settings
- **3** credit packages (`Basic` ₹999 / 1,000 cr, `Standard` ₹2,499 / 3,000 cr, `Premium` ₹4,999 / 7,000 cr)
- **50** organizations and **200** AI voice agents
- **60** payment and wallet credit transactions
- **5** outbound campaigns with contacts across `draft`, `paused`, `completed`, and `stopped` states
- **20,000** calling transactions bulk-inserted in 1,000-row chunks

---

## Testing Instructions

Automated tests run against isolated SQLite `:memory:` configured in `phpunit.xml` so your seeded MySQL database is never modified:

```bash
php artisan test
```

Frontend TypeScript check and production bundle build:

```bash
cd frontend && npm run build
```

Test suites included:
- `tests/Feature/AuthAndRbacTest.php` — valid login, invalid credentials, inactive user denial, Super Admin vs Finance/Support 403 enforcement
- `tests/Feature/OrganizationTest.php` — organization CRUD, search/status/feature filtering, soft deletion, Finance/Support authorization boundaries
- `tests/Feature/PaymentWebhookTest.php` — Razorpay webhook HMAC signature rejection/verification, duplicate webhook idempotency, single wallet credit guarantee, Support 403
- `tests/Feature/FinanceTest.php` — SQL calling ledger totals, profit and margin % calculations, PnL filtering, organization-wise totals, Support 403
- `tests/Feature/CampaignTest.php` — CSV import deduplication, campaign pause/resume/stop preserving completed calls, single-active-campaign-per-agent, org concurrency limits, active phone conflict validation

---

## API Documentation

A complete Postman v2.1 collection with request and response examples is available at:
- `docs/postman_collection.json`

Import it into Postman, run `Authentication -> Login` to obtain a Sanctum Bearer token, and set the `token` collection variable.

---

## Decisions

### What I Implemented
- Complete Task 1 Super-Admin SaaS platform: Laravel 11 REST API (`/api/v1/*`) with Sanctum token auth, three-role RBAC (`super_admin`, `finance`, `support`), all 10 frontend dashboard/management views in React + TypeScript + Tailwind CSS, database seeders (50 orgs, 200 agents, 20,000 call transactions), and automated PHPUnit feature tests.
- Queue-based outbound campaign engine (`DispatchCampaignBatchJob` + `ProcessCampaignContactJob`) backed by `FakeDialerService` and database row locking (`lockForUpdate()`).

### What I Simplified or Skipped
- **Live progress transport**: Used 3-second polling on `GET /api/v1/campaigns/{id}` while a campaign is `running` instead of adding Laravel Reverb/Pusher WebSockets.
- **XLSX parser**: Built a pure-PHP `.xlsx` reader (`gzinflate` + `SimpleXML`) in `ContactFileParser` alongside native `fgetcsv` instead of adding `phpoffice/phpspreadsheet`, because `ext-zip` is disabled in the default local XAMPP PHP configuration.
- **Task 2 (React Native / Android APK)**: Out of scope per confirmation that Task 1 alone is required for submission.
- **Screenshots**: Not captured in the repository; the running React UI can be inspected locally via `npm run dev`.

### Why I Made Those Choices
- Polling and pure-PHP CSV/XLSX parsing keep installation under 5 commands with zero extra services (Redis/WebSocket servers) or PHP extensions beyond standard XAMPP.
- Cross-driver SQL month formatting (`sqlite` `strftime` vs `mysql` `DATE_FORMAT`) allows `php artisan test` to run safely in `:memory:` SQLite while local development runs on MySQL.

### Payment Gateway & Demo Payment Approach
- **Razorpay Test Mode** (`RazorpayGateway`) and **Stripe Test Mode** (`StripeGateway`) are implemented with server-side order/session creation and cryptographic HMAC SHA-256 webhook signature verification (`X-Razorpay-Signature` and `Stripe-Signature`) plus `webhook_events` `(gateway, event_id)` idempotency.
- Because no real Razorpay/Stripe test credentials are committed in `.env.example`, a clearly separated **Local Demo Payment Adapter** (`LocalDemoGateway`, `gateway = 'demo'`) is used when gateway keys are unset or when Demo is selected. It creates a `demo_order_*` record and settles via `POST /api/v1/payments/{id}/demo-complete` — it never impersonates a real verified Razorpay or Stripe webhook.

### External Integration Credentials & Known Limitations
- **External credentials required only for live test-mode gateway checkout/webhooks**: Set `RAZORPAY_KEY_ID`, `RAZORPAY_KEY_SECRET`, `RAZORPAY_WEBHOOK_SECRET` (or `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`) in `.env` to exercise real Razorpay/Stripe sandbox APIs and signed webhooks.
- **No real phone calls**: `FakeDialerService` generates simulated call outcomes locally; no Twilio/SIP trunk credentials are required or used.
- **Queue worker required for live campaign progression**: When running locally with `QUEUE_CONNECTION=database` in `.env`, `php artisan queue:work` must be running for queued campaign jobs to advance from `pending` to completed outcomes.
