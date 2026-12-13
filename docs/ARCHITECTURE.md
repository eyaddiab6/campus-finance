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
- Angular `MealPlanService` calls plan and subscription endpoints with a UUID request key. Laravel pays for new subscriptions from the wallet in the same transaction as activation.
- `Invoices` calls Laravel invoice management, server summaries, minimal student lookup and unified payment history. Its financial state starts empty, is scoped to the signed-in identity/role, and ignores stale loads after a session change. It stores no invoice or receipt in localStorage.
- `CafeteriaSalesController` returns completed rows from the shared food-order ledger to accounting/admin. It does not duplicate orders in a separate sales table.
- Angular `FinanceService` connects Payroll and Department Budget to Laravel using the existing `Api`/Sanctum session. Backend `PayrollService` owns salary snapshots and payment confirmation; `DepartmentFinanceService` owns allocations, manual income/expenses, budget checks, and the shared financial read model.

## Shared food order contract

Tables are `food_orders` and `food_order_items`. Order IDs are UUIDs, student IDs reference `users.id`, item prices are snapshotted at checkout, and order totals are recomputed from the current server catalog. Checkout uses a UUID `Idempotency-Key`, row locks, and one database transaction for wallet debit, transaction ledger, order, and items. Replaying the same key returns the original order.

Allowed status path: `pending → preparing → ready → completed`. Cafeteria staff/admin may cancel before completion; the backend refunds the wallet once inside the cancellation transaction. Completion dispatches `FoodOrderCompleted`; accounting/admin can read completed orders from `/api/v1/cafeteria/sales`.

## Meal-plan wallet payment contract

`meal_subscriptions` references the plan and, for new wallet payments, a unique wallet transaction and a paid-price snapshot. `invoice_id` is nullable and remains null for these payments. The additive migration preserves all old rows and invoice relationships; tuition and historical invoice handling remain available.

Laravel locks the student first, as checkout and top-ups do, before checking the per-student request key. A replay returns the existing subscription without charging; another plan with that key is rejected. New requests lock the authoritative plan, reject an active unexpired subscription, then reuse `WalletService::debitForMealPlan` to lock and debit the wallet in integer cents. Its nested transaction participates in the same outer transaction, so the debit, `purchase` ledger with `meal_subscription` reference, request key, and subscription roll back together. Database uniqueness backs up service-level checks. Existing legacy ledger references remain recognizable.

Expiry is derived from the inclusive end date in Laravel's configured timezone, so old active rows can be renewed without rewriting history. Cancellation preserves the payment ledger and does not issue an automatic refund. Legacy unpaid linked invoices are cancelled; paid and tuition invoices are retained. The API contract is documented in [MILESTONE2_API_CONTRACT.md](MILESTONE2_API_CONTRACT.md).

Angular retains a pending UUID in its service for same-student/same-plan retries after errors during the current app session, clears it on success, and prevents duplicate submissions in the page while pending. It displays server balance errors and payment confirmation, then refreshes wallet balance, recent transactions, and subscriptions. A refresh error retains the confirmed payment receipt and asks the student to reload. The pending key is held in memory, so a full page reload starts a new client request; backend active-subscription checks still prevent a second active purchase.

## Payroll and department finance

The additive Phase 3 migration creates `departments`, `employees`, `payroll_records`, and `financial_records`. Employees are HR records rather than new login accounts. Department/employee codes are unique; department codes are immutable because `CAFETERIA` identifies the shared cafeteria revenue source. Employee deletion is an archive using soft deletes. Salary records snapshot the employee name/code, department, base salary, monthly shift-allowance amount, deductions, and computed net salary. Editing or archiving an employee does not rewrite salary history.

Salary generation locks the accounting/admin actor, checks the persisted request key using a current read, then locks the department and employee and calculates `base + shift allowance - deductions` in integer cents. Unique employee/month and actor/request-key indexes prevent duplicate records. Replay preserves the original salary even after an employee is archived. There is no attendance-derived shift-rate calculation or bank transfer.

Budget writes and salary confirmation serialize on the department row. Request-key lookups before that lock use current reads so MySQL's repeatable-read isolation cannot open a stale balance snapshot while another accountant is spending. New expenses and salary confirmation check available funds across all history. Payment confirmation changes a pending salary to paid once and records payer/time; repeated confirmation returns the same paid record. Failed writes roll back. Both accounting and admin have access; student and cafeteria-staff cannot read or mutate payroll/budget data.

The financial ledger is a query over manual `financial_records`, paid `payroll_records`, and, for department code `CAFETERIA`, completed `food_orders`. Derived rows have `payroll:`/`sale:` IDs and are read-only. No copied sales/payroll expense table or completion listener is added. Cancelled orders are excluded by the same completed-status rule as `CafeteriaSalesController`. Sales use the existing order `updated_at` completion convention; salary expenses use the payment date, while salary history is filtered by payroll month.

Allocations and manual income/expenses are immutable after creation. A manual entry can be voided with actor/time retained; voiding income is rejected if funds have already been spent. Voided rows stay in history and replay stays voided. Cross-department mutation is rejected. Reserved source categories cannot be entered manually. Period summaries and category charts are calculated on the server across all matching rows in integer cents, independently of 25-row pagination. JSON reports include all matching rows, capped at 5000 with a validation error above the limit.

Angular preserves the existing SCSS and Chart.js presentation, adds department/employee forms and pagination, displays loading/errors/success, and blocks repeated submissions. Pending UUIDs are scoped to actor, operation, and exact payload in memory, retained on failure and cleared on success. No browser financial data is uploaded automatically. Source receipts and server summaries are authoritative.

## Session and local setup

Run the backend at `http://localhost:8000` and Angular at `http://localhost:4200`. Configure CORS, Sanctum stateful domains, and session cookie domain/security in `backend/.env`. The cart is stored in the authenticated Laravel session and keyed by user ID. Invoices, orders, wallets, transactions, and subscriptions are persistent database rows.

## Remaining team handoff

Phase 3 connects Ali's existing UI to shared Laravel finance endpoints and the original completed-order ledger. Phase 4 completes Eyad's authentication/profile and student-finance scope. Phase 5 verifies and integrates these modules through the same backend, Sanctum session, MySQL schema and original financial ledgers. No merge, second backend or new authentication system was required. See [Phase 3](PHASE3_PAYROLL_BUDGET.md), [Phase 4](PHASE4_EYAD_AUTH_STUDENT_FINANCE.md) and [Phase 5](PHASE5_FULL_INTEGRATION.md) for evidence. Phase 6 remains separate work.

## Authentication, profile and student finance (Phase 4)

The existing Sanctum web session remains the only authentication system. Validated registration normalizes email/username and always assigns `student`; passwords are hashed and never serialized. Own-profile PATCH accepts only name/username/email, rejects protected identity/role/password fields, and checks case-insensitive uniqueness. Login/register are rate limited. Angular's shared `SessionState` avoids an Auth/Api dependency cycle. Guards revalidate the server session, relevant 401s clear authentication, failed network logout keeps the current account, and logout navigation waits for Laravel. A 419 refreshes CSRF for an explicit user retry without repeating the mutation. Optional browser signup preferences cannot roll back a successfully created server account.

The additive Phase 4 migration adds nullable invoice creation/cancellation audit fields and `invoice_payments`. New invoices are tuition only and use actual numeric `users.id` student references. Creation locks the actor and persists a UUID key plus an immutable canonical request fingerprint, so retrying original creation after a subsequent edit returns the same invoice. Only unpaid unlinked tuition invoices can be edited, cancelled or paid. Policies, role middleware and ownership queries enforce these rules independently of UI flags. Source-linked historical invoices and paid records stay protected; cancellation retains the row and actor/time.

Tuition confirmation locks the actor, performs a current-read request-key lookup, then locks the invoice. It creates a permanent receipt using the invoice's authoritative decimal amount converted through `Money` integer cents, and changes status to paid in one transaction. Unique invoice, actor/key and method/external-reference constraints back up the locks. Matching replay returns the original receipt; changed request details conflict. Failed writes roll back both ledger and status. There is no wallet debit, department posting, external transfer, partial payment or fabricated legacy receipt.

`PaymentHistoryService` uses a read-only `UNION ALL` over invoice receipts and original meal-subscription wallet purchases. The wallet row must match a real subscription, owner and supported reference (`meal_subscription`, or legacy `meal_plan_subscription`); top-ups and food purchases are excluded. Prefixed history IDs avoid collisions; original amount/time/reference are retained after subscription cancellation. This projection never writes financial records. Invoice lists and history use the standard flat resource paginator; invoice totals cover every matching row in integer cents, excluding cancelled invoices from payable totals. Angular preserves existing SCSS and displays loading, empty, error, success, pagination and immutable legacy states.

## Complete system integration (Phase 5)

Global navigation and Home share `core/navigation.ts`; links match the existing four-role permissions. An expired shared session redirects away from protected content without waiting for another navigation. Server authorization remains authoritative.

Food Ordering, Cafeteria Orders and Meal Plans consume resource pagination explicitly. Catalog categories are returned independently of the current filtered page; subscription history returns a separate current subscription so paging cannot hide an active plan. `OrderQueryService` applies the same ownership/filters to the paginated queue and full server summary, calculating completed revenue in integer cents. Staff queue loading no longer depends on a separate catalog request. Cart preview uses the exact server cents total; checkout continues to use the locked authoritative prices.

Legacy array-returning service methods follow every server page through `Api.getAll`, retaining query filters and refusing to combine results after a session change. Current screens use page methods. Wallet/checkout retry keys are scoped to the actual selected student and do not get cleared by another request's late response. Repeated wallet-page loads and cart/checkout submissions are guarded; a confirmed order remains confirmed when refresh fails. Older failed catalog searches cannot replace the latest successful result. Existing SCSS, money services, payment ledgers and source-posting rules are preserved; no Phase 5 migration was needed.

## Phase 6 privacy, profile lifecycle and cookie initialization

Angular monitoring is centralized in core/services/monitoring.ts. The production/default configuration is off. Explicit fixed-name durations are measured locally; a synthetic-only opt-in and real App ID enable their remote equivalents. No DOM/network/console or raw exception collection is allowed. MonitoringErrorHandler reports a fixed generic error and retains ordinary local Angular diagnostics. SDK failure never changes a finance request outcome.

The server initializes campus_finance_food_preference during registration/login. RegisterRequest allowlists regular/vegetarian/high-protein; authentication/session cookies retain encryption and HttpOnly protection. Only the public preference cookie is exempt from encryption so the pre-existing optional preference UI can read it. Angular supplies the signup preference to Laravel before SignupProfileService updates optional tab-local data. Never put credentials/card numbers/balances in this cookie.

DELETE profile requires student role and current web-session password, is throttled, and uses a database transaction with a locked owner row. Wallet existence (even zero balance), invoices, food orders, subscriptions or receipts block deletion. Restrictive foreign keys protect historical staff-actor references/concurrent inserts. Only the authenticated unused student is deleted; session rows are removed and the current session invalidated. No ledger or financial history is deleted. Staff/admin/accounting account lifecycle is intentionally protected. No Phase 6 schema migration was added.

Storage justification: MySQL owns identity, password hashes and financial records. The browser has an HttpOnly session identifier and readable XSRF token solely for CSRF headers. Laravel's database session stores the cart (server-side session bonus): it is temporary, per-session, and should not survive another login/account. Optional fake picture/card suffix/food preference metadata is tab-local sessionStorage; it is not account identity or financial authority. No runtime financial operation trusts localStorage. Preference is a harmless readable cookie; passwords and real card data are never client-persisted. See LOGROCKET_SETUP.md for telemetry boundaries.

FoodCart and PayrollTable are presentation components with inputs/outputs only. Parent components keep existing busy flags, idempotency keys, authoritative totals, API calls and refresh behavior; emulated style encapsulation remains in use. Each component meets unchanged style budgets.

Guest-only API routes use EnsureApiGuest on the existing web guard and return JSON 409 rather than an HTML redirect for a retained authenticated session. Angular guestGuard restores shared authentication before routing Login/Signup to Profile; explicit logout is required for account switching. No extra authentication provider or role was introduced.
