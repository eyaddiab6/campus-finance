# Features and Role-Based Workflows — Milestone 2

## Student

- Log in/register through Laravel Sanctum; the server assigns the student role.
- View personal wallet balance, top up demo ledger funds, inspect received/spent/weekly totals, and filter transactions by date and type.
- Search/filter the live food catalog, manage a server-side cart, and pay at checkout using the wallet. The backend snapshots prices, checks availability/balance, and prevents duplicate checkout charges.
- View personal order history and current status.
- Subscribe to meal plans using wallet funds, see a payment receipt and refreshed balance/history, and renew after expiry. Activation creates no unpaid invoice. Cancellation retains the payment without an automatic refund; historical unpaid linked invoices retain their cancellation behavior.
- View only personal invoices, server totals, and real tuition/meal-plan payment history, with filters and pagination. Students cannot create, edit, cancel or confirm tuition payments.
- Update their own name, username and email on the server. Registration always creates a student; role and user ID are protected. Optional browser preferences are separate from account data.

## Cafeteria Staff

- Read the same student orders created in `food_orders`.
- Advance valid order states: `pending → preparing → ready → completed`.
- Cancel before completion; the backend refunds the original wallet debit exactly once.

## Admin

- Manage catalog items and cafeteria order status.
- Read completed cafeteria sales from the shared order rows.
- Manage employees, archive records while preserving salary history, generate monthly payroll, confirm salary payments, and download complete salary reports through Laravel.
- Create/rename/deactivate/reactivate departments; allocate funds, record income/expenses, review void history, charts, completed cafeteria sales and paid salary expenses. Financial reports use server totals across all matching pages.
- Manage student tuition invoices, edit/cancel only unpaid unlinked charges, and record one permanent payment confirmation per invoice. Use actual Laravel student IDs from a minimal lookup; review unified payment history and full filtered totals.

## Accounting

- Manage student tuition invoices and confirm payments with the same permissions as admin. Read completed cafeteria sales from the original order ledger.
- The same Payroll and Department Budget management permissions as admin, including employee CRUD, monthly salary processing, allocations, expenses, voiding manual entries, and reports.
- Students and cafeteria staff have no payroll/budget access. Employee records do not create login accounts or grant application roles.

## Important constraints

- Laravel middleware enforces server authorization; Angular guards only control navigation.
- A cancelled food order is refunded; a completed order cannot be cancelled.
- Top-ups are demonstration credits. There is no payment gateway.
- Salary confirmation is an internal accounting entry, not a bank transfer. It requires department funds and is counted once. Pending salaries are not paid expenses.
- Completed orders are included once in CAFETERIA income; cancelled orders are excluded. Sales and paid salaries are read-only source rows, with no duplicate financial posting.
- Expenses use all-history available funds; month-filtered totals show that period's net movement. Voiding spent income is rejected. Employee archives and voided entries retain history.
- Tuition confirmations are internal accounting records with server-derived amounts and UUID request keys. They do not debit wallets or create department income. Paid, cancelled and source-linked historical invoices are immutable through ordinary invoice management; legacy paid invoices retain no receipt if none originally existed.
- All four roles can update only their own profile. Cafeteria staff cannot read student invoices, payment history or student lookup. Login/register have server rate limits; expired sessions clear client authentication and CSRF errors never trigger a blind mutation retry.
- See [the shared API contract](MILESTONE2_API_CONTRACT.md) and [Phase 4 verification](PHASE4_EYAD_AUTH_STUDENT_FINANCE.md).

## Phase 5 integration behavior

- Shared Home/global navigation shows each role's permitted modules and removes protected content after session expiration. No new role or login system exists.
- Students can page catalog, food orders and meal history; the active subscription stays visible independently of the selected history page. Wallet history blocks duplicate page appends and validates the same positive-cent bounds as its API.
- Cafeteria staff/admin page and filter the shared queue. Total/pending/active counts and completed revenue come from all matching server rows, not just one page. Cancelled orders contribute no completed revenue.
- Accounting/admin continue to see original cafeteria sales and paid salaries once in department finance, plus separate tuition receipts in student finance. Tuition creates neither a wallet debit nor department income. Existing Phase 1–4 financial rules are unchanged. See [Phase 5 verification](PHASE5_FULL_INTEGRATION.md).

## Phase 6 account lifecycle and monitoring

Students may delete only their own unused account after confirming the current password. Any wallet or financial record requires retaining the account (409); existing staff/accounting/admin accounts cannot self-delete. All four roles keep shared profile/login/logout; no role was added. Signups initialize the harmless preference cookie on Laravel before client updates. PayrollTable/FoodCart extraction preserves the existing UI and permissions.

The three chosen metrics are API, checkout and subscription durations. Only synthetic deployments may opt in to the privacy boundary documented in LOGROCKET_SETUP.md. Remote dashboard evidence and the optional email-confirmation bonus remain unavailable; ordinary finance features are already server-backed.
