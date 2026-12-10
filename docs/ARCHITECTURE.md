# Campus Finance Architecture — Milestone 2

## Stack and trust boundaries

| Layer          | Implementation                                                                       |
| -------------- | ------------------------------------------------------------------------------------ |
| Browser client | Angular 22 standalone components, TypeScript, Tailwind CSS v4, SCSS                  |
| API            | Laravel 13 REST API under `/api/v1`                                                  |
| Authentication | Laravel session cookies and Sanctum SPA middleware; CSRF protected mutations         |
| Database       | MySQL in normal development; in-memory SQLite for feature tests                      |
| Observability  | Optional LogRocket web SDK, gated by the App ID in `src/environments/environment.ts` |

The browser sends requests with credentials, but all roles, prices, availability, wallet balances, invoice creation, and order state are enforced by Laravel. The UI's role guards are for navigation only.

## Services and data ownership

- `Auth` reads and changes the server session through Laravel; signup can create student accounts only.
- `WalletService` calls the student's wallet and transaction endpoints. Amounts are stored as decimal values and calculated with integer cents in backend services.
- `FoodStoreService` calls the catalog, server-side session cart, checkout, order history, and order status endpoints.
- `MealPlanService` calls plan and subscription endpoints. Laravel creates the unpaid invoice in the same transaction as subscription activation.
- `Invoices` fetches invoices from the shared invoice table for the student-fees view. The full payment-management workflow remains Eyad's shared integration responsibility.
- `CafeteriaSalesController` returns completed rows from the shared food-order ledger to accounting/admin. It does not duplicate orders in a separate sales table.
- Payroll and Department Budget screens remain client-side Milestone 1 functionality.

## Shared food order contract

Tables are `food_orders` and `food_order_items`. Order IDs are UUIDs, student IDs reference `users.id`, item prices are snapshotted at checkout, and order totals are recomputed from the current server catalog. Checkout uses a UUID `Idempotency-Key`, row locks, and one database transaction for wallet debit, transaction ledger, order, and items. Replaying the same key returns the original order.

Allowed status path: `pending → preparing → ready → completed`. Cafeteria staff/admin may cancel before completion; the backend refunds the wallet once inside the cancellation transaction. Completion dispatches `FoodOrderCompleted`; accounting/admin can read completed orders from `/api/v1/cafeteria/sales`.

## Meal-plan invoice contract

`meal_subscriptions` references `meal_plans` and an `invoices` row. The unique invoice source pair (`meal-plan-subscription`, subscription UUID) prevents duplicates. Cancellation changes an unpaid invoice to cancelled; paid invoices remain paid. The API contract is documented in [MILESTONE2_API_CONTRACT.md](MILESTONE2_API_CONTRACT.md).

## Session and local setup

Run the backend at `http://localhost:8000` and Angular at `http://localhost:4200`. Configure CORS, Sanctum stateful domains, and session cookie domain/security in `backend/.env`. The cart is stored in the authenticated Laravel session and keyed by user ID. Invoices, orders, wallets, transactions, and subscriptions are persistent database rows.

## Remaining team handoff

The API defaults were selected because Eyad and Ali had not confirmed contracts when implementation began. They should review the shared order schema, numeric user ID serialization, invoice source fields, and status path before merging. Ali's UI can consume completed sales from the shared API; Eyad should connect remaining invoice CRUD/payment history to the shared `invoices` integration.
