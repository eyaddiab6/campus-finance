# Campus Finance Milestone 2 API Contract

Laravel 13 API base: `http://localhost:8000/api/v1`. The first party Angular app authenticates with Laravel Sanctum's session cookie and CSRF cookie. The Angular origin is `http://localhost:4200`; production must set matching `FRONTEND_URL`, `SANCTUM_STATEFUL_DOMAINS`, and secure cookie settings.

## Shared identities and roles

`users.id` is the canonical numeric database ID and is serialized as a string to Angular. Roles are `student`, `accounting`, `admin`, and `cafeteria-staff`. New registrations always receive the `student` role. The backend is the authorization authority.

## Food orders shared with Ali

- Tables: `food_orders` and `food_order_items`.
- Order ID: UUID string.
- `student_id` references `users.id`; item food IDs reference `food_items.id`.
- Items store quantity and the server's price at checkout; `total_amount` is computed on the server.
- Statuses: `pending`, `preparing`, `ready`, `completed`, `cancelled`. Normal progression is pending → preparing → ready → completed. Staff may cancel an order before completion; cancellation refunds the wallet exactly once.
- `GET /orders` returns the signed-in student's orders, or the shared queue for cafeteria staff/admin. `PATCH /orders/{id}/status` is staff/admin only.
- `GET /cafeteria/sales?from=YYYY-MM-DD&to=YYYY-MM-DD` returns completed orders and line items for accounting/admin dashboards. It is a read from the same order ledger, not a duplicate sales ledger.
- `FoodOrderCompleted` is dispatched when an order completes so a future budget listener can react without creating another order service.

Checkout requires a UUID `Idempotency-Key` header. The backend locks the student and food rows, validates current availability/prices/balance, deducts the wallet, and writes the order and items inside one database transaction. Repeating the same key returns the original order without charging twice.

## Wallet

- `GET /wallet` returns the authenticated student's balance, received/spent totals, and current-week spending.
- `GET /wallet/transactions?type=top-up|purchase|refund&from=YYYY-MM-DD&to=YYYY-MM-DD` returns a paginated personal ledger.
- `POST /wallet/top-ups` accepts `{ "amount": 100.00, "idempotencyKey": "<uuid>" }`.
- Checkout refunds are separate `refund` transactions and reduce net spending. Top-ups are demo ledger credits; no payment processor is configured.

## Meal plans and Eyad's invoices

- `GET /meal-plans`, `POST /meal-plans/{id}/subscribe`, `GET /meal-subscriptions`, and `DELETE /meal-subscriptions/{id}`.
- A subscription and its invoice are created in one transaction. Invoice rows use the shared `invoices` table and have `source_type=meal-plan-subscription` plus a unique `source_id` to prevent duplicates. Cancelling an unpaid plan marks its invoice cancelled; a paid invoice is retained unchanged.
- `GET /invoices` exposes only the signed-in student's invoice rows. The shared invoice API must remain the single source of truth when Eyad connects the accounting/student-fees UI.

## Local setup

1. Install PHP 8.3+, Composer, and MySQL; create an empty `campus_finance` database.
2. From `backend/`, copy `.env.example` to `.env`, configure MySQL credentials, run `php artisan key:generate`, `php artisan migrate --seed`, then `php artisan serve`.
3. From the repository root, run `npm ci` then `npm start`.
4. Seeded local demo accounts: `student@demo.test` / `Student123!`, `accounting@demo.test` / `Accounting123!`, `admin@demo.test` / `Admin123!`, and `staff@demo.test` / `Staff123!`. Never reuse these credentials outside local development.

Tests use the in-memory SQLite configuration in `phpunit.xml`: `cd backend && php artisan test`. Frontend checks: `npm test -- --watch=false` and `npm run build`.
