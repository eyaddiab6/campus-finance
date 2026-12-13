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

## Paginated response contract

`GET /wallet/transactions` and `GET /cafeteria/sales` use the same Laravel resource collection envelope as the other paginated resource endpoints. `data` is always a JSON array; the paginator is never nested inside `data`.

```json
{
  "data": [],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": {
    "current_page": 1,
    "from": null,
    "last_page": 1,
    "links": [],
    "path": "...",
    "per_page": 25,
    "to": null,
    "total": 0
  }
}
```

- Request a page with `page=1`, `page=2`, etc. Wallet history uses 25 rows per page; cafeteria sales uses 50.
- Pagination links retain the active query filters. Wallet history is ordered by `created_at DESC, id DESC`; sales by `updated_at DESC, id DESC` so equal timestamps have a deterministic order.
- Wallet rows retain `id`, `walletId`, `type`, `amount`, `date`, and `description`. Only the authenticated student's wallet is returned.
- Sales rows retain `id`, `studentId`, `studentName`, `totalAmount`, `completedAt`, and `items`. Only completed orders in the requested date range are returned, for accounting/admin only. `completedAt` currently reflects `updated_at`.
- Angular wallet history reads `data`, `meta.current_page`, and `meta.last_page`. Empty results retain `data: []` and pagination metadata. Totals in `meta.total` count records, not money.

## Money conversion boundary

Backend monetary calculations use integer cents. `Money::cents()` accepts a decimal string with at most two fractional digits, or an integer representing whole currency units. It handles signs exactly and rejects floats, scientific notation, malformed input, excess fractional digits, and integer overflow instead of silently rounding. `Money::decimal()` formats integer cents as an exact two-place decimal string, including negative values and the full signed integer range.

Persisted decimal amounts must be passed as strings to the conversion helper. HTTP amount fields and response fields retain their existing JSON contract; top-up input validation still requires a positive amount with at most two decimal places. Wallet summary subtraction also uses integer cents; conversion to JSON numbers happens only at the response boundary.

## Meal plans: wallet payment

All meal-plan routes require an authenticated student. `GET /meal-plans` returns available plans; `GET /meal-subscriptions` returns the student's paginated history, including expired and cancelled subscriptions and their loaded plan/payment details.

`POST /meal-plans/{id}/subscribe` requires a UUID `Idempotency-Key` header and accepts an empty JSON body `{}`. The backend obtains the authoritative price and duration from the locked plan row; client amounts do not set the price.

The backend locks the student first, checks the persisted request key, validates plan availability and the absence of an active unexpired subscription, then locks and debits the wallet through the existing wallet helper. The `purchase` ledger entry uses `reference_type=meal_subscription` and the subscription UUID as `reference_id`. Debit, ledger, request key, paid price snapshot, and subscription commit together or all roll back. No invoice is created for this wallet payment.

Example successful response (inside the usual `data` envelope):

```json
{
  "data": {
    "id": "<subscription-uuid>",
    "studentId": "1",
    "mealPlanId": "MP-WEEKLY",
    "invoiceId": null,
    "invoice": null,
    "startDate": "2026-12-12",
    "endDate": "2026-12-18",
    "status": "active",
    "plan": { "id": "MP-WEEKLY", "name": "Weekly", "price": 500.25, "durationDays": 7, "mealsIncluded": 5, "available": true },
    "payment": {
      "transactionId": "<ledger-id>",
      "walletId": "<wallet-id>",
      "amount": 500.25,
      "currency": "EGP",
      "method": "wallet",
      "paidAt": "2026-12-12T10:00:00.000000Z"
    }
  }
}
```

| Result | HTTP status |
| --- | --- |
| New paid subscription | `201` |
| Same student/key/plan replay, without another debit | `200` |
| Missing or invalid UUID header | `422` |
| Insufficient wallet balance | `422`, `code: INSUFFICIENT_WALLET_BALANCE` and a clear `message` |
| Key reused for another plan, active subscription, unavailable plan, or invalid plan configuration | `409` |
| Unknown plan | `404` |
| Guest / wrong role | `401` / `403` |

Keys are normalized to lowercase and unique per student. Replay checks precede availability, current price, and active-subscription checks: an already successful request returns its original subscription and paid amount even if it later expires, is cancelled, or its plan changes. Database plan identity respects the configured database collation. Renewal uses a new key. Dates use the configured Laravel timezone; the end date is inclusive. Stored active rows whose end date is before today are returned as `expired` without rewriting historical rows.

`DELETE /meal-subscriptions/{id}` cancels only the student's active subscription, returning `409` when already inactive and `403` for another student's record. Cancellation does not automatically refund a wallet payment. Historical unpaid linked invoices retain the existing cancellation behavior; historical paid invoices and tuition invoices remain unchanged. Historical subscriptions without a wallet payment return `payment: null`. The retained `InvoiceService::createMealPlanInvoice` helper is no longer called by subscription activation. `GET /invoices` remains the shared student invoice source.

The additive migration `2026_12_12_000001_add_wallet_payment_to_meal_subscriptions_table.php` adds nullable request/payment columns, a unique `(student_id, idempotency_key)` constraint, and a unique wallet-transaction foreign key. Existing migrations and historical data are unchanged. Apply it to the intended application database through the team's normal migration process; this phase's verification migrated only in-memory/owned temporary test databases.

## Payroll and department finance (Phase 3)

Every endpoint below uses the existing Sanctum session and allows **accounting/admin only**. Students and cafeteria staff receive `403`; guests receive `401`. Both permitted roles manage all departments. Employee records are not login accounts. Object IDs are UUID strings and user/audit IDs are numeric database IDs serialized as strings.

| Method | Endpoint | Behavior |
| --- | --- | --- |
| GET / POST | `/departments` | Paginated departments / create `{code,name,active?}` |
| GET / PUT / PATCH | `/departments/{id}` | Read / rename or set `{active}`; code cannot change |
| GET / POST | `/employees` | Paginated employees / create employee |
| GET / PUT / PATCH / DELETE | `/employees/{id}` | Read / partial update / archive with `204`, preserving salary history |
| GET / POST | `/payroll-records` | Paginated salary history / generate monthly salary |
| GET | `/payroll-records/{id}` | Read the original salary snapshot |
| POST | `/payroll-records/{id}/pay` | Confirm payment from available department funds; repeat returns the same paid record |
| GET | `/payroll/summary` | Salary totals across all filtered records |
| GET | `/payroll/report` | Complete monthly JSON report, not just the current page |
| GET / POST | `/departments/{id}/records` | Paginated shared financial ledger / create manual allocation, income or expense |
| DELETE | `/departments/{id}/records/{manual-record-id}` | Void manual entry with `204`; never erase it |
| GET | `/departments/{id}/summary` | Period totals/counts and expense categories across all matching records |
| GET | `/departments/{id}/report` | Complete JSON report with server totals |

Lists use the existing flat `{data:[],links:{...},meta:{current_page,last_page,total,...}}` resource envelope and 25 rows per page, retaining query filters. Employee lists accept `page`, `search` (name/code), `departmentId`, `includeArchived=1`. Department lists accept `page`, `search`. Payroll lists/summary/report accept `month=YYYY-MM`, `search` (snapshot name/code), `employeeId`, `departmentId`; a report requires month. Budget lists/summary/report accept optional `month`; omitting it gives all history. Lists accept `page` and budget lists also accept `includeVoided=1`; voided rows are excluded from financial totals and reports. Flags use `0`/`1` in query strings. Invalid filters return `422`.

Employee creation body:

```json
{"code":"EMP003","fullName":"Demo Staff","departmentId":"<uuid>","baseSalary":"1000.10"}
```

Codes are trimmed/uppercased, unique, and limited to letters/digits/underscore/hyphen (30 characters). Names are limited to 150 characters for employees and 120 for departments. Base salary must be positive. Employee updates may also set `active`; new employees must belong to active departments. Archived codes stay reserved. Employee resources add `departmentName`, `active`, `archived` to the existing `id/fullName/baseSalary` fields.

Payroll generation requires a UUID `Idempotency-Key` and this body:

```json
{"employeeId":"<uuid>","month":"2026-12","shiftAllowance":"0.20","deductions":"0.10"}
```

Amounts in these finance mutation bodies are **decimal strings**, at most two fractional digits and at most `99999999.99`; scientific notation, floats, malformed fields, and negative amounts are rejected. Shift allowance and deductions may be zero. The allowance is the authorized total monthly shift allowance; attendance/rate calculation is not inferred. Laravel ignores client-provided base/net salary and calculates `base + allowance - deductions` in integer cents from the locked employee. Negative net salary returns `422`.

Salary resources include `id`, `employeeId`, `employeeName`, `employeeCode`, `departmentId`, `departmentName`, `month`, snapshotted `baseSalary`, `shiftAllowance`, `deductions`, `netSalary`, `status: pending|paid`, `createdBy`, nullable `paidBy` and `paidAt`. Response money remains JSON numbers. Generation returns `201`; identical actor/key/employee/month/amount replay returns `200`. Different request details with the same key or another generation for the same employee/month return `409`. Replay keeps the original snapshot after salary changes or employee archiving. New payroll for an archived/inactive employee returns `422`; an inactive department returns `409`.

Payment confirmation accepts `{}`, returns `200`, locks department and salary, and checks all-history available department funds before changing pending to paid and recording actor/time. Insufficient funds returns `409` and keeps the record pending. A replay of confirmation is `200` without another expense. This is internal accounting confirmation, not a bank transfer. Salary summary returns `{data:{totalPayroll,pendingPayroll,paidPayroll,recordCount}}` over all filtered records.

Financial-entry creation also requires a UUID `Idempotency-Key`:

```json
{"kind":"allocation","category":"Allocation","amount":"10000.00","date":"2026-12-12","description":"Approved department funding"}
```

`kind` is `allocation|income|expense`; allocation is a funding event and counts as income. Amount is positive, date is a valid `YYYY-MM-DD` not after Laravel's current date, category is at most 80 characters and description 500. Missing/invalid keys return `422`. Actor/key uniqueness is persisted separately for payroll generation and manual financial entries. Identical financial replay returns the original row with `200`, including if later voided; changed department/details return `409`. Creation returns `201`. Inactive departments, insufficient lifetime funds, and voiding income already spent return `409`. Invalid inputs return `422`; unknown IDs and cross-department manual-entry mutation return `404`.

Ledger resources retain the original `id,type,category,amount,date,description` fields and add `departmentId`, `kind`, `source`, `status: posted|voided`, `readOnly`, and nullable `createdBy`. The ledger combines original sources:

- Manual allocations/income/expenses use UUID IDs and source `allocation`/`manual`.
- Paid salaries appear as read-only `expense` rows with `payroll:<uuid>` IDs and source `payroll`, on `paid_at` date. Pending salaries are excluded.
- Completed orders appear only in the department with immutable code `CAFETERIA`, as read-only `income` rows with `sale:<uuid>` IDs and source `cafeteria-sale`. Date follows the existing cafeteria-sales `updated_at` convention. Cancelled and other non-completed orders are excluded.

No copied sales or payroll-expense records are created. Reserved categories `cafeteria`, `cafeteria sales`, `payroll`, `salary`, `salaries` cannot be entered manually (case-insensitive). Manual voiding retains actor/time in the database. Derived source IDs cannot be manually voided. Existing `/cafeteria/sales` contract is unchanged.

Budget summary is `{data:{totalIncome,totalExpenses,remainingBalance,incomeCount,expenseCount,expensesByCategory}}`; `remainingBalance` is selected-period income minus expenses, while spending checks use lifetime available funds. Clearing the month filter shows that lifetime balance. Report responses are `{data:{month,generatedAt,summary,records:[...]}}`; department reports additionally identify the department. Reports return at most 5000 matching records, otherwise `422` asking for narrower filters.

The new migration `2026_12_12_000002_create_payroll_and_department_finance_tables.php` adds four tables, foreign keys, soft-delete/void audit fields, salary snapshots, actor/request-key uniqueness, and employee/month uniqueness. Existing migrations and wallet/meal-plan tables are unchanged. `DepartmentFinanceSeeder` adds departments CAFETERIA/CAMPUS and the original two demo employees without resetting edited salaries, importing localStorage, or creating allocations/payments.

## Phase 4: authentication, profile, invoices and receipts

All paths below are relative to `/api/v1`. Existing wallet, meal-plan, payroll and budget contracts are unchanged. Protected requests use the same Sanctum session; mutations require the CSRF cookie/header. Guests receive `401`, disallowed roles/ownership `403`, unknown records `404`, invalid inputs `422`, immutable state or request-key conflicts `409`, and auth rate limits `429`.

| Method | Endpoint | Permission / response |
| --- | --- | --- |
| POST | `/auth/register` | Guest; persistent student registration, `201 {data: UserResource}` |
| POST | `/auth/login` | Guest; establish session, `200 {data: UserResource}` |
| POST | `/auth/logout` | Authenticated; invalidate session, `200 {message}` |
| GET | `/auth/user`, `/profile` | Authenticated; current `UserResource` |
| PATCH | `/profile` | Authenticated own account only; updated `UserResource` |
| GET | `/students?page=1&search=...` | Accounting/admin; 25-row minimal `{id,fullName}` lookup |
| GET | `/invoices` | Student's own rows; accounting/admin all student rows |
| GET | `/invoices/summary` | Same ownership and filters; full matching totals |
| GET | `/invoices/{uuid}` | Same ownership; invoice with nullable actual payment |
| POST | `/invoices` | Accounting/admin; `201` new / `200` replay |
| PATCH / PUT | `/invoices/{uuid}` | Accounting/admin; partial update of unpaid unlinked tuition |
| POST | `/invoices/{uuid}/cancel` | Accounting/admin; retain cancelled row, `200` |
| POST | `/invoices/{uuid}/payments` | Accounting/admin; permanent confirmation, `201` new / `200` replay |
| GET | `/payments` | Student's own receipts; accounting/admin all permitted student receipts |

Registration body: `{fullName,username,email,password,password_confirmation}`. Strings are trimmed where appropriate; email/username are lowercased. Full name is 3–120 characters; username is 3–32 ASCII letters/digits/underscore/hyphen. Email is at most 255 characters; email/username uniqueness is case insensitive. Password requires confirmation, at least 8 characters and at most 72 bytes (bcrypt limit). Client role input cannot change the forced `student` role. User resources contain only `id,fullName,email,role,username`; no hash/token. Login accepts `{email,password}` and supports legacy mixed-case stored emails. Login limits are 5/minute per normalized email+IP and 30/minute/IP; registration is 5/minute/IP.

Profile accepts `{fullName?,username?,email?}` using the same validation and uniqueness excluding self. `id,userId,role,password` are prohibited. There is no target-user route; users can update only their authenticated record. Email change clears existing verification metadata; this phase does not add verification/reset-password flows or avatar uploads.

Invoice list/summary filters: `page` (list only), `status=unpaid|paid|cancelled`, `type=tuition|meal-plan`, `studentId=<actual numeric Laravel ID>`, `search` (description/UUID, at most 100 characters). Students cannot filter another student. Lists use `{data:[],links:{...},meta:{...}}`, 25 rows/page ordered newest `created_at,id`; active query filters persist. Summary is `{data:{totalAmount,paidAmount,unpaidAmount,cancelledAmount,recordCount}}` over **all matching rows**. `totalAmount = paidAmount + unpaidAmount`; cancelled charges are separate and excluded from payable fees.

Invoice creation requires a UUID `Idempotency-Key` header:

```json
{"studentId":"1","type":"tuition","description":"Semester tuition","amount":"1000.25","dueDate":"2026-12-12"}
```

The student must exist with role `student`. `STU001` is invalid. Amount is a positive decimal **string**, at most two fractional digits and at most `99999999.99`; no floats/scientific notation. Description is trimmed, 3–180 characters; due date is valid `YYYY-MM-DD`. The server assigns unpaid status and no source. Status/source overrides are prohibited. Updates accept only description/amount/dueDate and prohibit student/type/status/source changes. Paid/cancelled invoices, non-tuition and historical source/subscription-linked invoices are immutable through these endpoints. No hard-delete endpoint exists.

Creation keys are normalized UUIDs scoped per actor in the invoice creation ledger. An immutable hash of canonical creation inputs makes the original request replayable even after later editing/cancelling/paying the invoice. Changed original inputs with the same actor/key conflict. A genuinely new charge requires a new key.

Payment confirmation also requires a UUID `Idempotency-Key` and accepts:

```json
{"method":"demo-manual","reference":null}
```

Method defaults to `demo-manual`; allowed alternatives are `cash` and `bank-transfer`. Reference is optional, trimmed, at most 100 characters; blank becomes null. A non-null reference is unique **per method across staff/invoices** (database collation applies). These are internal accounting confirmations, not bank transfers or a gateway. Client amounts are ignored; the server copies the locked invoice amount using integer cents. Tuition does not debit the wallet or create department financial records.

The receipt is persisted atomically with status `paid`. Actor and invoice row locks plus unique invoice/actor-key/reference indexes prevent duplicate confirmation. Same actor/key/invoice/method/reference returns the same receipt; different details with that key conflict. Different keys or staff cannot pay an already-paid invoice. Transaction failure leaves both invoice status and receipt unchanged. Keys for creation and payments have separate namespaces. No backfilled receipt is generated for old paid invoices.

Payment confirmation returns `{data:{id,source:"invoice-payment",invoiceId,studentId,description,amount,currency:"EGP",paidAt,recordedBy,method,reference,subscriptionId:null,planId:null,planName:null}}`. Here `id` is the receipt UUID. Invoice resources retain all original fields and add `protected`, `canEdit`, `canCancel`, `canPay`, nullable `payment`, `legacyPaid`, nullable `cancelledAt`. Legacy paid rows without a receipt have `payment:null,legacyPaid:true`. UI permission flags do not replace server authorization.

`GET /payments` accepts `page`, `studentId`, inclusive `from/to=YYYY-MM-DD`, and `source=invoice-payment|meal-plan-wallet`; a to-only filter is valid, and to cannot precede from when both exist. It uses the same 25-row flat paginator, ordered `paid_at DESC,id DESC`. Receipt fields match the payment shape above, but history `id` is prefixed `invoice-payment:<receipt-uuid>` or `meal-plan-wallet:<wallet-transaction-id>` to distinguish sources.

Meal history reads existing `purchase` transactions with `reference_type=meal_subscription` or legacy `meal_plan_subscription`, joined to the same owner's actual subscription and its original transaction pointer when present. It returns original amount/time, subscription UUID as reference, nullable plan ID/name, `invoiceId:null`, `recordedBy:null`, `method:"wallet"`. Cancelled/expired subscriptions retain receipts. Top-ups, food purchases, and invented legacy dates are excluded. This is a read-only union, creating no new invoice, subscription or wallet transaction. `/wallet/transactions` is unchanged.

Migration: `2026_12_12_000003_add_student_finance_payment_ledger.php` adds nullable invoice actor/key/fingerprint/cancellation fields and the single `invoice_payments` table. No existing migration or legacy row is rewritten. See [Phase 4](PHASE4_EYAD_AUTH_STUDENT_FINANCE.md) before applying it to the intended database.

Angular keeps mutation request keys in memory for explicit same-actor/path/body retries after uncertain failures. Keys clear on success or identity/role change; browser reload loses pending keys. Payment invoice uniqueness still prevents a second receipt after reload, but an uncertain invoice creation should be checked in the list before intentionally starting a new charge. A `419` obtains fresh CSRF for the next explicit request; the failed mutation is never retried automatically.

## Phase 5 integration additions

Existing response fields and financial mutation contracts remain compatible. No new table, role, login endpoint or payment ledger was introduced.

- `GET /orders` now validates `page>=1`, optional `status=pending|preparing|ready|completed|cancelled`, `search` (up to 100 characters, order ID/student ID/name), inclusive `from/to=YYYY-MM-DD`. Student ownership is applied before every filter; cafeteria staff/admin see the shared queue; accounting is forbidden. The existing 30-row resource paginator now retains query filters and uses `created_at DESC,id DESC` for deterministic ordering.
- New `GET /orders/summary` has the same roles, ownership and filters. It returns `{data:{totalOrders,pendingOrders,activeOrders,completedRevenue}}` across **all matching rows**. Active means preparing/ready. Only completed orders contribute revenue, summed in integer cents. It performs no financial write.
- `GET /food-items` retains 50 rows/page and search/category/availability behavior, validates positive page numbers, retains filters in links, and adds `meta.categories` containing every category in the availability scope, independent of the current search/category page. Ordering is category/name/id.
- `GET /meal-subscriptions` retains its 25-row paginator and adds top-level nullable `currentSubscription`, using the existing subscription resource. It is the student's current active unexpired row independently of the requested history page. Invalid page numbers return 422; links retain the query. Subscription payment/cancellation logic is unchanged.
- `GET /cart` and cart mutation previews retain `{data:{items,total}}`; total now uses exact integer cents, with conversion to a JSON number only at serialization. Checkout remains authoritative if prices change later.
- Wallet history and cafeteria sales validate positive page numbers and strict date-only filters; either date bound can be supplied alone and a supplied end cannot precede a supplied start. Page sizes and resource envelopes are unchanged.
- Wallet top-up body UUID keys and checkout header UUID keys are normalized to lowercase, matching meal/invoice request-key conventions across MySQL and SQLite. Existing optional top-up-key behavior remains compatible. Angular scopes pending wallet/checkout keys to the student and retains them after uncertain failures.

Angular uses server page metadata, complete order summaries, and server cart totals. Old array-returning services follow subsequent pages rather than silently dropping records; these reads abort if authentication changes. No automatic retry of a failed financial mutation was added. See [Phase 5 verification](PHASE5_FULL_INTEGRATION.md).

## Local setup

1. Install PHP 8.4.1+ for the current Composer lockfile, Composer, and MySQL; create an empty `campus_finance` database. The root Composer constraint is `^8.3`, but locked Symfony 8.2 packages require PHP 8.4.1 or newer; use `composer install` without updating the lockfile.
2. From `backend/`, copy `.env.example` to `.env`, configure MySQL credentials, run `php artisan key:generate`, `php artisan migrate --seed`, then `php artisan serve`.
3. From the repository root, run `npm ci` then `npm start`.
4. Seeded local demo accounts: `student@demo.test` / `Student123!`, `accounting@demo.test` / `Accounting123!`, `admin@demo.test` / `Admin123!`, and `staff@demo.test` / `Staff123!`. Never reuse these credentials outside local development.

Tests use the in-memory SQLite configuration in `phpunit.xml`: `cd backend && php artisan test`. Frontend checks: `npm test -- --watch=false` and `npm run build`.

## Phase 6 additions

- DELETE /api/v1/profile: authenticated student, CSRF cookie/header, current password in JSON body; optional arbitrary user ID is ignored. Returns 200 message and invalidates the session on deletion of an unused profile. 422 for missing/incorrect password, 403 for other roles, 409 if any wallet or financial/history reference exists, 401 for guests, 419 for invalid CSRF, 429 after throttle limit. Existing financial rows are retained; there is no arbitrary-user deletion endpoint.
- POST /api/v1/auth/register accepts optional foodPreference, one of regular/vegetarian/high-protein, default regular. Successful registration and login set the readable SameSite=Lax campus_finance_food_preference cookie on the server; credentials/session cookies retain their protections. HTTPS requests set Secure on the preference cookie. This non-authoritative display preference is never authorization or payment input.
- Financial routes, response envelopes, integer-cent calculations, meal-plan wallet semantics and original source ledgers remain unchanged by Phase 6. No new migration or duplicate authentication/finance table was introduced.

- Phase 6 guest-session contract: POST auth/login and auth/register are guest-only on the same existing web/Sanctum session. An already-authenticated request returns JSON 409 with message "You are already signed in. Log out before switching accounts." and no Location/HTML redirect. Existing identity is retained; explicit logout is required to switch. Angular guestGuard routes signed-in users away from Login/Signup to Profile. Anonymous login/registration, CSRF and throttle contracts remain unchanged.
