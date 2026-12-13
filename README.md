# Campus Finance â€” University Finance & Cafeteria Management MVP

A role-based Angular and Laravel application for university finance and cafeteria workflows: student invoices, server-backed digital wallets, food ordering, meal subscriptions, employee payroll, department budgets, and cafeteria order fulfillment.

> **Academic demo, not a live financial system.** Authentication, wallets, orders, wallet-funded meal subscriptions, employee payroll, and department finances use the Laravel/MySQL backend. Wallet top-ups and budget allocations are internal demo/accounting entries; there is no payment gateway or bank salary transfer. Do not enter real credentials or financial information.

## Project overview

**University:** German International University (GIU)
**Team:** Eyad, Yassin, Ali
**Code:** [GitHub repository](https://github.com/eyaddiab6/campus-finance)
**Main application:** Angular 22 (standalone components), TypeScript, Tailwind CSS v4, SCSS, Chart.js, Jasmine and Karma. **Backend:** Laravel 13, Sanctum SPA cookie authentication, REST API, MySQL.

### Features and access

| Module                    | What it demonstrates                                                                          | Allowed roles                              |
| ------------------------- | --------------------------------------------------------------------------------------------- | ------------------------------------------ |
| Home / navigation         | Role-aware feature navigation                                                                 | Public home; links depend on login         |
| Login, signup and profile | Persistent student registration, Sanctum login/logout, validated own-profile updates           | Login/signup public; profile authenticated |
| Student Fees              | Tuition and historical invoices, filters, payment records; accounting/admin invoice management | Student, Accounting, Admin                 |
| Digital Wallet            | Demo balance, top-ups and transaction history                                                 | Student                                    |
| Food Ordering             | Food catalog, search, cart and wallet-funded demo checkout                                    | Student                                    |
| Meal Plans                | Weekly/monthly plans paid from the wallet, payment receipt and subscription history            | Student                                    |
| Cafeteria Orders          | View student orders and advance/cancel their status                                           | Cafeteria Staff, Admin                     |
| Payroll                   | Server-backed employee CRUD, salary snapshots, shift allowances, payment history and full monthly JSON reports | Accounting, Admin |
| Department Budget         | Departments, allocations, expenses, void history, completed cafeteria sales, paid salary costs and reports | Accounting, Admin |

For more detail, see [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) and [docs/FEATURES_AND_ROLES.md](docs/FEATURES_AND_ROLES.md).

## Requirements

- Node.js 24.15+ (tested 24.21.0), npm, PHP 8.4.1+ for the current Composer lockfile, Composer, and MySQL 8+.
- Chrome installed to run the Karma test suite locally.
- Windows PowerShell, macOS Terminal, or Linux shell.

## Run locally

```powershell
# Clone once
git clone https://github.com/eyaddiab6/campus-finance.git
cd campus-finance

# Install the backend
cd backend
Copy-Item .env.example .env
composer install
php artisan key:generate
# Set DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env before migrating.
php artisan migrate --seed
php artisan serve
```

In a second terminal opened at the repository root:

```powershell
npm ci
npm start
```

On macOS/Linux, replace `Copy-Item .env.example .env` with `cp .env.example .env`.

Open **http://localhost:4200/**. Stop the dev server with `Ctrl+C`.

### Demo accounts

| Role            | Email                  | Password         |
| --------------- | ---------------------- | ---------------- |
| Student         | `student@demo.test`    | `Student123!`    |
| Accounting      | `accounting@demo.test` | `Accounting123!` |
| Admin           | `admin@demo.test`      | `Admin123!`      |
| Cafeteria Staff | `staff@demo.test`      | `Staff123!`      |

**Only local demo credentials.** Seeded accounts are stored in the backend database. The demo student receives a server-created wallet. Students who register get their own database ID and wallet when first needed.

## Build and tests

```powershell
npm run build
npm test -- --watch=false
cd backend
php artisan test
```

Continuous integration runs MySQL migrations and seeds, Laravel tests, Angular tests, and an Angular production build. See [Milestone 2 API contracts](docs/MILESTONE2_API_CONTRACT.md), [LogRocket metrics and case study](docs/MILESTONE2_LOGROCKET.md), and the earlier Milestone 1 notes in `docs/` for prototype history.

## Demo walk-through

1. Sign in as Student. Visit Wallet and inspect the demo balance; optionally add demo funds.
2. Open Food Ordering, add an item to the cart and check out. Observe the wallet debit and new pending order.
3. Log out, then sign in as Cafeteria Staff. Orders persist in MySQL across refreshes and sessions.
4. In Cafeteria Orders, find that order and move it through **Pending â†’ Preparing â†’ Ready â†’ Completed**.
5. Log in as Student again, activate a Meal Plan using sufficient wallet funds, and show the payment receipt, updated balance, and wallet transaction. No new unpaid invoice is created.
6. Log in as Accounting or Admin. In Department Budget, select CAFETERIA and allocate demo funds; completed orders already appear as sales. Generate a monthly salary in Payroll, then mark it paid and show the matching department expense and JSON reports. Archiving an employee preserves salary history.

A narrated presentation outline and fallback plan are in [docs/DEMO_SCRIPT.md](docs/DEMO_SCRIPT.md).

## Folder structure

```text
src/app/
  app.routes.ts                 # lazy loaded routes and role restrictions
  core/
    guards/auth.guard.ts        # authenticated/role route guards
    models/campus.models.ts     # shared domain model interfaces
    models/payment.models.ts    # real tuition / meal-plan receipt interface
    services/                  # shared Api/Auth, Invoices, Wallet, FoodStore, MealPlan, Finance; unused legacy MockData retained
  features/
    auth/                      # login, signup, profile
    home/
    student-fees/
    wallet/
    food-ordering/
    meal-plans/
    cafeteria-orders/
    payroll/
    department-budget/
docs/                          # architecture, testing, demo, team and evaluation notes
```

## Demo limitations

- The backend persists wallets, food orders, meal subscriptions, shared invoices, departments, employee records, salary snapshots, and manual financial entries. Payroll/Budget pages no longer read or write local-storage money; old browser prototype data is retained locally and is not imported automatically.
- Salary confirmation records an internal payment and department expense; it does not transfer bank funds. Shift allowance is an explicitly entered monthly amount. Budget summaries show the selected period; spending checks use all historical available funds.
- Phase 3 uses the additive migration `2026_12_12_000002_create_payroll_and_department_finance_tables.php`. Existing installations must apply it to their intended database. Demo seeding creates departments and employees without creating fictitious allocations or paid salaries.
- Wallet top-ups are demo credits, not card or bank payments.
- Phase 4 persists tuition invoices and accounting payment confirmations in `invoice_payments`. Tuition confirmation does not debit the wallet or post department income. Student Fees uses real server pagination, filters, totals, and a read-only union of tuition receipts and original meal-plan wallet payments; legacy paid invoices have no invented receipt.
- Existing installations also need `2026_12_12_000003_add_student_finance_payment_ledger.php` on their intended database. Phase 4 verification used isolated databases only. See the [Phase 4 report](docs/PHASE4_EYAD_AUTH_STUDENT_FINANCE.md) for migration instructions, API details, full changed-file inventory, and actual results.
- Cafeteria staff changes order status through the same `food_orders` ledger. Cancellation before completion refunds the wallet once; completed sales are available through the shared accounting API.
- Phase 5 integrates role-aware navigation, paginated catalog/orders/subscription history, authoritative cart totals and full filtered order summaries. The existing Laravel backend, Sanctum session, user IDs and shared financial sources remain the single system. Oracle MySQL 8.4.13 integration and all earlier concurrency suites were exercised on an isolated owned server; the application's normal database was not changed. See [Phase 5 verification](docs/PHASE5_FULL_INTEGRATION.md).
- LogRocket requires both an actual App ID and synthetic-data-only opt-in. Local duration measurements are documented in PERFORMANCE_CASE_STUDY.md; remote dashboards remain an owner task.

## Documentation

- [Architecture and data flows](docs/ARCHITECTURE.md)
- [Features, roles, and workflow details](docs/FEATURES_AND_ROLES.md)
- [Team contributions](docs/TEAM_CONTRIBUTIONS.md)
- [Testing evidence and acceptance checklist](docs/TESTING.md)
- [Phase 3 implementation, complete file inventory and verification](docs/PHASE3_PAYROLL_BUDGET.md)
- [Phase 4 authentication, profiles and student finance verification](docs/PHASE4_EYAD_AUTH_STUDENT_FINANCE.md)
- [Phase 5 complete integration and current test evidence](docs/PHASE5_FULL_INTEGRATION.md)
- [Demo/presentation script](docs/DEMO_SCRIPT.md)
- [Evaluation questions and answers](docs/EVALUATION_QA.md)
- [Final submission checklist](docs/SUBMISSION_CHECKLIST.md)

## Team collaboration

Development was split into feature branches, reviewed and brought together through `integration/eyad-yassin` and `integration/all-team`. The combined MVP was merged to `master` via [Pull Request #2](https://github.com/eyaddiab6/campus-finance/pull/2), yielding merge commit `cbf13e4` (11 November 2026).

## Phase 6 final verification (13 December 2026 (Africa/Cairo))

The working tree includes all six phases; the old 152-file staging area is incomplete. Do not submit it alone. See [the final staging plan](docs/FINAL_GIT_SUBMISSION_PLAN.md).

Current actual verification: 165 Laravel tests /1115 assertions on Oracle MySQL 8.4.13; 21 optional real-concurrency cases executed separately; 215 Angular tests; clean dependency installs; production build with zero warnings; app/spec TypeScript and PHP syntax checks. See [final results](docs/FINAL_TEST_RESULTS.md) for exact commands and caveats.

Monitoring is disabled by default and requires a genuine App ID plus explicit synthetic-data-only opt-in. DOM/network/console and raw exception capture are disabled; only fixed durations, statuses, generic errors and opaque role sessions may be sent. [Setup](docs/LOGROCKET_SETUP.md), [actual performance case study](docs/PERFORMANCE_CASE_STUDY.md), [official requirements](docs/MILESTONE2_REQUIREMENTS_TRACEABILITY.md), [final report](docs/MILESTONE2_FINAL_REPORT.pdf), [submission checklist](docs/SUBMISSION_CHECKLIST.md).

Supported and locally tested: Node 24.21.0/npm 11.19.0, PHP 8.4.28, MySQL 8.4.13. The Angular CLI also allows compatible Node 22.22.3+ or 26+ per its installed engines; CI uses Node 24. The current Composer lock needs PHP 8.4.1+ even though composer.json's root constraint is broader. Run composer check-platform-reqs.

For a fresh clone after the final branch is published, check out integration/m2-final before installation. Copy backend/.env.example only if .env does not exist; fill a dedicated local MySQL database/user, APP_URL=http://localhost:8000, FRONTEND_URL=http://localhost:4200 and SANCTUM_STATEFUL_DOMAINS=localhost:4200. From backend run composer install, php artisan key:generate, php artisan migrate --seed and php artisan serve. From root run npm ci and npm start. For the verified production output run npm run build and node scripts/serve-verification.mjs (add --diagnostics only for local measurements). Never use demo seeders on real accounts: they reset known demo account details.

Phase 6 adds DELETE /api/v1/profile for password-confirmed unused student accounts. Accounts with wallets or financial history return 409 and are retained. Registration/login initialize the allowlisted food-preference display cookie on the server before optional client updates. See the current API contract and architecture.

For an already-authenticated session, Login/Signup now route to Profile; explicit logout is required before switching accounts. The API returns JSON 409 rather than an HTML redirect. Responsive review also repaired the Student Fees filter action at 800px. Three localhost-diagnostics unit tests pass; see the case study for the limited local OPcache health-probe comparison.
