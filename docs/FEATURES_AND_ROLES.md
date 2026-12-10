# Features and Role-Based Workflows — Milestone 2

## Student

- Log in/register through Laravel Sanctum; the server assigns the student role.
- View personal wallet balance, top up demo ledger funds, inspect received/spent/weekly totals, and filter transactions by date and type.
- Search/filter the live food catalog, manage a server-side cart, and pay at checkout using the wallet. The backend snapshots prices, checks availability/balance, and prevents duplicate checkout charges.
- View personal order history and current status.
- Subscribe/cancel meal plans. Activation creates one shared unpaid invoice; cancellation changes the invoice to cancelled only when still unpaid.
- View personal invoices through the shared invoices endpoint.

## Cafeteria Staff

- Read the same student orders created in `food_orders`.
- Advance valid order states: `pending → preparing → ready → completed`.
- Cancel before completion; the backend refunds the original wallet debit exactly once.

## Admin

- Manage catalog items and cafeteria order status.
- Read completed cafeteria sales from the shared order rows.
- Existing Student Fees, Payroll, and Department Budget pages retain Milestone 1 client behavior until their owners connect those screens to backend APIs.

## Accounting

- Read invoices and completed cafeteria sales from the backend.
- Payroll and Department Budget screens remain Milestone 1 local-storage flows pending Ali/Eyad integration.

## Important constraints

- Laravel middleware enforces server authorization; Angular guards only control navigation.
- A cancelled food order is refunded; a completed order cannot be cancelled.
- Top-ups are demonstration credits. There is no payment gateway.
- Shared API defaults await review by Eyad and Ali. See [the contract](MILESTONE2_API_CONTRACT.md).
