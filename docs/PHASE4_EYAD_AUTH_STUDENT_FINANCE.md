# Phase 4 — Eyad: authentication, profiles and student finance

Implemented and verified on 12 December 2026 in `integration/m2-final`, HEAD `a5a2ab9f2dfa861e73db4c9c47d34c32e10e4208`. Scope is Phase 4 only. No Phase 5/6 work, commit, push, merge, staging or database change to the normal application was performed.

## Functionality

- Persistent Laravel student registration with normalized email/username, case-insensitive uniqueness, password confirmation/hashing and forced student role. Login handles legacy mixed-case email, regenerates the Sanctum session, and has email/IP rate limits; registration has an IP rate limit.
- Server-owned profile retrieval/update of name, username and email for the authenticated user only. Identity, role and password overrides are rejected; hashes are not exposed. Email changes clear existing verification metadata. Optional browser preferences cannot undo successful registration or prevent successful logout cleanup.
- Angular revalidates the server session, handles 401/419 safely, ignores stale auth responses and waits for successful logout before navigation. Failed network logout keeps the user and displays an error. Shared `SessionState` avoids a circular Auth/Api dependency.
- Tuition invoice creation, detail, partial update, cancellation, status/type/student/search filters, pagination and complete server summaries. Actual Laravel student IDs replace `STU001` assumptions; lookup returns only ID/name. Paid/cancelled/source-linked/non-tuition historical invoices are immutable through ordinary management. No hard-delete endpoint.
- Permanent tuition payment ledger with authoritative invoice amount, authenticated recorder, timestamp, method and optional reference. UUID request-key replay, locks, transactions and unique constraints prevent double confirmation. Failed writes roll back receipt and status together. Tuition never debits a wallet or posts department income.
- Unified real receipt history reads tuition receipts and original meal-subscription wallet purchases. Original reference/time/amount and nullable plan information are retained, including cancelled/expired subscription receipts. Top-ups and food purchases are excluded. No new wallet transaction, invoice, fabricated legacy receipt or payment date is created.
- Student Fees and Profile preserve their original SCSS. Forms use real APIs with pending guards, loading/error/empty/success feedback, pagination, filters and role-aware controls. Totals come from every matching invoice, excluding cancelled fees; a successful operation remains confirmed when subsequent refresh fails. Shrinking invoice pagination clamps to the last available page.
- Existing Home logout was also corrected to await the server; it is a necessary shared authentication fix within Eyad's page. Yassin's and Ali's pages/services were not rewritten.

## API and permissions

Paths are under `/api/v1`. All authenticated endpoints use the existing Sanctum session. No JWT, additional login system or new role was introduced.

| Endpoint | Permission |
| --- | --- |
| POST `/auth/register`, `/auth/login` | Guest; throttled |
| GET `/auth/user`, GET/PATCH `/profile`, POST `/auth/logout` | Any authenticated role; own account only |
| GET `/invoices`, `/invoices/summary`, `/invoices/{id}`, `/payments` | Student own records; accounting/admin all permitted student records |
| GET `/students` | Accounting/admin; minimal paginated ID/name lookup |
| POST `/invoices` | Accounting/admin; unpaid tuition only, UUID key |
| PATCH/PUT `/invoices/{id}` | Accounting/admin; unpaid unlinked tuition fields only |
| POST `/invoices/{id}/cancel` | Accounting/admin; retain cancelled row and audit fields |
| POST `/invoices/{id}/payments` | Accounting/admin; one full manual confirmation, UUID key |

Students cannot manage/pay invoices. Cafeteria staff cannot read/manage student finance or lookup students. Middleware, Form Requests, invoice policy and ownership-scoped queries enforce permissions independently of Angular. Errors use the existing conventions: 401 guest, 403 forbidden/ownership, 404 missing, 409 immutable state/key/constraint conflict, 422 invalid input, 429 auth throttling. Logout retains the existing 200 message response.

Lists use the shared flat resource paginator (`data` array, `links`, `meta`) with 25 rows/page. Invoice lists and summaries share status/type/student/search filters. History uses student/source/inclusive date filters. Response money is JSON numbers at the boundary; backend financial calculations use integer cents and persisted decimal strings. Exact bodies, bounds, fields and example receipts are in [MILESTONE2_API_CONTRACT.md](MILESTONE2_API_CONTRACT.md).

## Database, concurrency and legacy data

One additive migration: `backend/database/migrations/2026_12_12_000003_add_student_finance_payment_ledger.php`.

- Adds nullable `created_by`, `creation_key`, `creation_fingerprint`, `cancelled_at`, `cancelled_by` to existing invoices, plus unique actor/creation-key constraint.
- Creates `invoice_payments`: UUID primary key, unique invoice foreign key, student foreign key, decimal(12,2) amount, method, optional external reference, paid timestamp, staff foreign key, UUID request key and timestamps. Adds unique staff/key, unique method/reference, and history indexes. Foreign keys restrict deletion of referenced financial records.
- Existing migrations, statuses and legacy rows are retained. There is no automatic receipt backfill or new seed money. Existing paid invoices without receipts return `payment:null,legacyPaid:true` and display that limitation honestly.

Creation serializes on the actor and persists a canonical immutable input fingerprint: replaying the original creation body after a later invoice edit still returns the original invoice. Changed creation input with that key returns conflict. Payment serializes on the actor, reads persisted request keys using a current read, then locks the invoice before validating state and copying its amount. Same actor/key/invoice/method/reference replays the original receipt; different details conflict. One receipt per invoice blocks duplicate confirmation by another key or staff member. Non-null external references are unique per payment method across invoices/staff, subject to database collation. Null references can repeat. Cancellation/update compete for the same invoice lock.

History is a read-only union of `invoice_payments` and original `wallet_transactions` joined to the owner's real `meal_subscriptions`. Canonical reference is `meal_subscription`; supported legacy reference is `meal_plan_subscription`. The original wallet transaction pointer is honored when present. Prefixed history IDs avoid collisions. The original Phase 2 debit/subscription implementation, Wallet History and Phase 3 derived sales/salary budget ledger are unchanged.

For an existing installation, back up and verify the intended database/environment, inspect `php artisan migrate:status`, and apply pending additive migrations using `php artisan migrate`. Review pending migrations first; this may include earlier phases on an older installation. Do not use `migrate:fresh` or rollback on existing financial data. All execution during this phase targeted in-memory/newly owned temporary databases, never the normal application database. The new migration's down/up was tested only on a dedicated empty in-memory connection with a legacy invoice fixture; rolling back a real receipt ledger would lose its data and is not a deployment procedure.

## Executed verification

Runtime: existing PHP 8.4.28, Node 24.21.0, npm 11.19.0, Chrome Headless 158; existing installed `backend/vendor` and `node_modules`. No dependency installation, lockfile edit or upgrade was needed.

| Check | Actual result |
| --- | --- |
| Full Laravel suite, SQLite `:memory:` | **138 passed / 875 assertions / 17 skipped**, 155 total, exit 0 |
| AuthProfile + StudentFinance on MariaDB 10.11.19 / InnoDB | **35 passed / 251 assertions**, exit 0 |
| Payment concurrency, independent PHP workers and real InnoDB locks | **6 passed / 111 assertions**, exit 0 |
| Phase 4 PHP syntax | **31 files passed** `php -l` |
| Migration validation | SQLite/MariaDB up; dedicated SQLite down/up preserves legacy invoice without fabricated receipt |
| Complete Angular Jasmine/Karma suite | **179 SUCCESS**, exit 0 |
| Production build | Exit 0 |
| TypeScript app and spec checks | Both exit 0 |
| Real HTTP smoke | **84 requests passed**, real session/CSRF/CORS and all four roles |
| Native Chrome | Demo login, persisted Profile and real invoice/history rendering observed on isolated data; owned test tab closed |

The 17 default skips are opt-in concurrency suites: 5 Phase 2 + 6 Phase 3 + 6 Phase 4. The six Phase 4 cases were run separately as shown above. Earlier Phase 2/3 concurrency suites were not separately rerun; all their ordinary regression tests passed in the full suite. Phase 4 adds 13 auth/profile cases, 22 student-finance cases, one migration case and six opt-in concurrent cases. Angular has 38 more cases than Phase 3's 141; existing behavioral expectations were adapted to real APIs, not deleted merely to pass.

Tests exercise normalization/duplicates/role injection/hash/throttling/logout/own profile, invalid and protected fields, all-role matrix/ownership, invoice filters/pagination/full summary/cents/source immutability, persisted payment/replay/key conflict/unique reference/rollback/legacy history, and original meal receipts without a second wallet debit. Red regressions were observed before their relevant implementations, including creation replay after edit, invoice last-page shrink, failed logout, and removing mock invoice state.

Concurrency cases cover matching-key replay, two staff/different keys on one invoice, same key on different invoices, payment versus cancellation, payment versus edit (authoritative current amount), and duplicate external references. Tests guard localhost/non-3306/exact workspace-owned datadir and create/drop only random databases they own.

HTTP smoke used a freshly migrated/seeded isolated SQLite database and actual cookie/CSRF handling. It checked registration/profile/forced role, logout/session invalidation, unauthorized access, CSRF rejection before money writes, tuition confirmation/replay/cancel/history, wallet-funded Meal Plan/replay/no invoice, checkout/completion/cancellation/refund, staff restrictions, accounting/admin salary/allocation/budget, and completed sales with no tuition-to-budget duplication. Browser checks used that same isolated data; no real financial data or browser financial mutation was used.

Exact executed commands and environment setup are in [TESTING.md](TESTING.md). Raw logs and guarded private helpers are retained under ignored `tmp/phase4-tools/`:

```powershell
# backend/, with APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL=''
& '../tmp/phase1-tools/php84-runtime/php.exe' artisan test --compact
# root/, while the owned temporary MariaDB server was running
& 'tmp/phase1-tools/php84-runtime/php.exe' tmp/phase4-tools/run-student-finance-mariadb-suite.php
# backend/, PHASE4_MYSQL_TEST_CONFIG set to owned isolated server JSON
& '../tmp/phase1-tools/php84-runtime/php.exe' vendor/bin/phpunit tests/Feature/InvoicePaymentConcurrencyTest.php --no-progress
# root/
npm.cmd test -- --watch=false --browsers=ChromeHeadless
npm.cmd run build
npm.cmd exec -- tsc --noEmit -p tsconfig.app.json
npm.cmd exec -- tsc --noEmit -p tsconfig.spec.json
node tmp/phase4-tools/http-smoke.cjs
# php -l was run individually for all 31 Phase 4 PHP files.
```

## Remaining limits

- Oracle MySQL 8 and live GitHub Actions were not executed here; real SQL contention tests used MariaDB 10.11.19/InnoDB. CI configuration was not changed or triggered.
- The production build retains the existing food-ordering/payroll SCSS budget warnings and LogRocket CommonJS warning. No SCSS file changed. Browser verification covered the described desktop pages, not an exhaustive mobile/browser matrix.
- Confirmation is internal accounting only. No external gateway, funds transfer, partial payments, invoice refund workflow, password-reset/email-verification flow or avatar upload was added. All existing four roles remain unchanged; accounting/admin currently have shared student-finance scope, not department-specific staff assignments.
- Pending request keys live in memory. Reload loses pending keys; invoice uniqueness still blocks duplicate payment, but an uncertain invoice creation should be checked in the server list before starting a new intentional charge.
- Legacy receipts/dates/recorders cannot be reconstructed if no original receipt exists. A malformed legacy wallet reference that cannot match an actual owner's subscription is excluded rather than invented. Legacy source-linked invoices are read-only; no reconciliation/backfill was attempted.
- Invoice summaries stream all matching records for exact cents and are independent of pagination; no large-data benchmark or Phase 6 monitoring setup was performed. Existing local API URL/environment configuration remains unchanged.

## Git preservation and file inventory

The original **152 staged files** remain staged with the same index entries and staged binary diff; the raw Git index file is also byte-identical to its backup. HEAD/branch are unchanged. The pre-Phase-4 snapshot retains original content and patches for **259 files**, including **43 original untracked files**. Every original untracked file remains byte-identical and untracked, including the three Milestone 1 reports and Phase 1/2/3 implementation/test reports. The other **224 original files** outside the 35 approved Phase 4 modification targets are byte-identical. All SCSS, lockfiles, Yassin/Ali services/pages/tests and existing migrations remain unchanged. Shared Auth/API/User/Invoice/routes changes are explicitly limited to Phase 4 integration described above. The retained legacy meal-invoice helper is unchanged. `git diff --check` passes. All new Phase 4 work is unstaged.

Backups and temporary isolated servers/databases/logs are retained only under ignored `tmp/phase4-*`; private test credentials are not included in repository changes. The helpers are development verification artifacts, not deployment dependencies. Final preservation evidence is `tmp/phase4-tools/preservation-final.json`; snapshot location is recorded in `tmp/phase4-tools/snapshot-location.txt`.

All owned test servers were stopped after verification: Angular `4200`, isolated HTTP API `8000`, and isolated MariaDB `33199`. No listener remains on those ports. MariaDB shutdown first verified its exact owned datadir and that no owned test schema remained. No source-tree temporary files were introduced; ignored backups/test databases are retained for traceability, not removed with a cleanup command.

The complete list below distinguishes this phase from earlier pre-existing changes.


### Modified existing files (35)

- `backend/app/Http/Controllers/Api/AuthController.php`
- `backend/app/Http/Controllers/Api/InvoiceController.php`
- `backend/app/Http/Resources/InvoiceResource.php`
- `backend/app/Models/Invoice.php`
- `backend/app/Models/User.php`
- `backend/app/Providers/AppServiceProvider.php`
- `backend/app/Services/InvoiceService.php`
- `backend/routes/api.php`
- `src/app/core/models/campus.models.ts`
- `src/app/core/models/payment.models.ts`
- `src/app/core/services/api.ts`
- `src/app/core/services/auth.spec.ts`
- `src/app/core/services/auth.ts`
- `src/app/core/services/invoices.spec.ts`
- `src/app/core/services/invoices.ts`
- `src/app/core/services/signup-profile.service.ts`
- `src/app/features/auth/login/login.ts`
- `src/app/features/auth/profile/profile.html`
- `src/app/features/auth/profile/profile.spec.ts`
- `src/app/features/auth/profile/profile.ts`
- `src/app/features/auth/signup/signup.html`
- `src/app/features/auth/signup/signup.spec.ts`
- `src/app/features/auth/signup/signup.ts`
- `src/app/features/home/home.html`
- `src/app/features/home/home.spec.ts`
- `src/app/features/home/home.ts`
- `src/app/features/student-fees/student-fees.html`
- `src/app/features/student-fees/student-fees.spec.ts`
- `src/app/features/student-fees/student-fees.ts`
- `README.md`
- `docs/ARCHITECTURE.md`
- `docs/MILESTONE2_API_CONTRACT.md`
- `docs/FEATURES_AND_ROLES.md`
- `docs/TESTING.md`
- `docs/DEMO_SCRIPT.md`

### New Phase 4 files (27)

- `backend/app/Http/Controllers/Api/InvoicePaymentController.php`
- `backend/app/Http/Controllers/Api/StudentController.php`
- `backend/app/Http/Requests/AccountRequest.php`
- `backend/app/Http/Requests/LoginRequest.php`
- `backend/app/Http/Requests/RecordInvoicePaymentRequest.php`
- `backend/app/Http/Requests/RegisterRequest.php`
- `backend/app/Http/Requests/StoreInvoiceRequest.php`
- `backend/app/Http/Requests/StudentFinanceFilterRequest.php`
- `backend/app/Http/Requests/UpdateInvoiceRequest.php`
- `backend/app/Http/Requests/UpdateProfileRequest.php`
- `backend/app/Http/Resources/InvoicePaymentResource.php`
- `backend/app/Http/Resources/PaymentHistoryResource.php`
- `backend/app/Http/Resources/StudentResource.php`
- `backend/app/Models/InvoicePayment.php`
- `backend/app/Policies/InvoicePolicy.php`
- `backend/app/Rules/UniqueAccountField.php`
- `backend/app/Services/PaymentHistoryService.php`
- `backend/database/migrations/2026_12_12_000003_add_student_finance_payment_ledger.php`
- `backend/tests/Feature/AuthProfileTest.php`
- `backend/tests/Feature/InvoicePaymentConcurrencyTest.php`
- `backend/tests/Feature/StudentFinanceMigrationTest.php`
- `backend/tests/Feature/StudentFinanceTest.php`
- `backend/tests/Support/invoice-payment-worker.php`
- `src/app/core/models/student-finance.models.ts`
- `src/app/core/services/api.spec.ts`
- `src/app/core/services/session-state.ts`
- `docs/PHASE4_EYAD_AUTH_STUDENT_FINANCE.md`

