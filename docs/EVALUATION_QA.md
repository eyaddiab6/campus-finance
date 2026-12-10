# Evaluation Questions and Answers — Milestone 2

## How does login persist?

Laravel authenticates the account and keeps the session in an HttpOnly cookie. Angular calls Sanctum's CSRF endpoint before state-changing requests and restores the session from `/api/v1/auth/user`. Role access is enforced again by Laravel middleware.

## How is checkout safe from duplicate charges?

Each request includes an idempotency UUID. Laravel locks the user's wallet and relevant food rows, reads current prices and availability, recalculates the total in integer cents, and commits the wallet debit, transaction, order, and order items together. Replays with the same key return the existing order.

## How do student and cafeteria views share orders?

Both read and update the same `food_orders` and `food_order_items` tables. Staff status transitions are validated server-side. Cancellation refunds once, while completion makes a row visible in the shared cafeteria-sales endpoint.

## How is a meal plan connected to student fees?

The subscription and unpaid invoice are created in one database transaction. A unique invoice source reference prevents a duplicate invoice for the same subscription. The student-fees page reads invoices from the shared invoice API.

## What do the LogRocket metrics measure?

The app emits API request duration, checkout duration, and meal-plan activation duration events. The LogRocket SDK also captures browser performance information when the team configures an App ID. Inputs and network payloads are redacted. Dashboard charts and a data-backed case study require the team's project account and real sessions.

## Is this ready for real payments?

No. Top-ups are demo credits and no payment processor is connected. The backend demonstrates persistent records, validation, transactions, idempotency, and role enforcement for the academic milestone.
