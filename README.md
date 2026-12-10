# Campus Finance â€” University Finance & Cafeteria Management MVP

A role-based Angular and Laravel application for university finance and cafeteria workflows: student invoices, server-backed digital wallets, food ordering, meal subscriptions, employee payroll, department budgets, and cafeteria order fulfillment.

> **Academic demo, not a live financial system.** Authentication, wallet data, food orders, and meal-plan invoices use the Laravel/MySQL backend. Wallet top-ups are demo ledger credits; there is no payment gateway. Do not enter real credentials or financial information.

## Project overview

**University:** German International University (GIU)
**Team:** Eyad, Yassin, Ali
**Code:** [GitHub repository](https://github.com/eyaddiab6/campus-finance)
**Main application:** Angular 22 (standalone components), TypeScript, Tailwind CSS v4, SCSS, Chart.js, Jasmine and Karma. **Backend:** Laravel 13, Sanctum SPA cookie authentication, REST API, MySQL.

### Features and access

| Module                    | What it demonstrates                                                                          | Allowed roles                              |
| ------------------------- | --------------------------------------------------------------------------------------------- | ------------------------------------------ |
| Home / navigation         | Role-aware feature navigation                                                                 | Public home; links depend on login         |
| Login, signup and profile | Demo login, temporary registration and session-based profile                                  | Login/signup public; profile authenticated |
| Student Fees              | Tuition and meal-plan invoices, filters, payment records; accounting/admin invoice management | Student, Accounting, Admin                 |
| Digital Wallet            | Demo balance, top-ups and transaction history                                                 | Student                                    |
| Food Ordering             | Food catalog, search, cart and wallet-funded demo checkout                                    | Student                                    |
| Meal Plans                | Weekly/monthly plans, subscription and unpaid meal-plan invoice                               | Student                                    |
| Cafeteria Orders          | View student orders and advance/cancel their status                                           | Cafeteria Staff, Admin                     |
| Payroll                   | Employee salaries, allowances, deductions, monthly entries and JSON report                    | Accounting, Admin                          |
| Department Budget         | Income/expense entries, charts, category analysis and JSON report                             | Accounting, Admin                          |

For more detail, see [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) and [docs/FEATURES_AND_ROLES.md](docs/FEATURES_AND_ROLES.md).

## Requirements

- Node.js 26+, npm, PHP 8.3+, Composer, and MySQL 8+.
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
5. Log in as Student again, activate a Meal Plan, and visit Student Fees to see its newly created unpaid invoice.
6. Log in as Accounting or Admin to inspect Student Fees, Payroll and Department Budget.

A narrated presentation outline and fallback plan are in [docs/DEMO_SCRIPT.md](docs/DEMO_SCRIPT.md).

## Folder structure

```text
src/app/
  app.routes.ts                 # lazy loaded routes and role restrictions
  core/
    guards/auth.guard.ts        # authenticated/role route guards
    models/campus.models.ts     # shared domain model interfaces
    models/payment.models.ts    # demo payment record interface
    services/                  # Auth, Invoices, Wallet, FoodStore, MealPlan, MockData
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

- The backend now persists wallet transactions, food orders, catalog entries, meal subscriptions, and meal-plan invoices. Payroll and Department Budget entries remain browser-local and are outside the Yassin backend scope.
- Wallet top-ups are demo credits, not card or bank payments.
- Cafeteria staff changes order status through the same `food_orders` ledger. Cancellation before completion refunds the wallet once; completed sales are available through the shared accounting API.
- LogRocket remains disabled until the team adds its App ID. Dashboard setup and a case-study template are documented; no project account access was provided to create dashboards or claim measured results.

## Documentation

- [Architecture and data flows](docs/ARCHITECTURE.md)
- [Features, roles, and workflow details](docs/FEATURES_AND_ROLES.md)
- [Team contributions](docs/TEAM_CONTRIBUTIONS.md)
- [Testing evidence and acceptance checklist](docs/TESTING.md)
- [Demo/presentation script](docs/DEMO_SCRIPT.md)
- [Evaluation questions and answers](docs/EVALUATION_QA.md)
- [Final submission checklist](docs/SUBMISSION_CHECKLIST.md)

## Team collaboration

Development was split into feature branches, reviewed and brought together through `integration/eyad-yassin` and `integration/all-team`. The combined MVP was merged to `master` via [Pull Request #2](https://github.com/eyaddiab6/campus-finance/pull/2), yielding merge commit `cbf13e4` (11 November 2026).
