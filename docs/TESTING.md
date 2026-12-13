# Testing and Quality Assurance — Milestone 2

## Automated checks

CI is defined in `.github/workflows/milestone2.yml`. It runs MySQL migration/seeding, Laravel feature tests, Angular tests, and a production build on pushes and pull requests.

Run locally from the repository root:

```sh
npm ci
npm test -- --watch=false --browsers=ChromeHeadless
npm run build
```

Run backend tests from `backend/` with PHP 8.4.1+ (required by the current lockfile) and Composer installed:

```sh
php artisan test
```

Laravel tests use the in-memory SQLite connection configured in `phpunit.xml`; no local MySQL service is needed for the normal PHPUnit suite. Migration/seeding smoke tests must target an explicitly disposable test database. Never run `migrate:fresh` against an existing application or unrelated database.

## Phase 2 verification on the current Windows working tree

The full SQLite suite passed with **76 passed, 289 assertions, and 5 optional concurrency tests skipped**. Separate opt-in concurrency tests passed with **5 tests and 90 assertions** on an owned localhost MariaDB 10.11.19/InnoDB instance through `pdo_mysql`. These use independent PHP processes and real row-lock contention, not SQLite or mocked locks. Oracle MySQL 8 was not available and was not verified. Angular ChromeHeadless passed **115 tests**; the production build passed with the same three existing SCSS/CommonJS warnings.

Exact commands, isolation guards, modified files, and limitations are recorded in [PHASE2_WALLET_PAYMENT.md](PHASE2_WALLET_PAYMENT.md). The concurrency suite is skipped unless `PHASE2_MYSQL_TEST_CONFIG` points to an explicit private test-server JSON configuration. It refuses the normal port, verifies a workspace-owned temporary datadir, and creates/migrates/drops only randomly named test databases it owns. Normal CI does not opt into this concurrency suite automatically.

## Phase 3 verification on the current Windows working tree

- Full Laravel SQLite suite: **102 passed, 618 assertions, 11 skipped**, exit 0. Skips are the five optional Phase 2 and six optional Phase 3 concurrency tests.
- Phase 3 feature tests on a new owned MariaDB/InnoDB database: **26 passed, 329 assertions**, exit 0.
- Phase 3 real concurrent workers on a separate local MariaDB instance: **6 passed, 108 assertions**, exit 0. Covers payroll/allocation duplicate requests, competing accountants, repeat salary confirmation, salary/expense contention, and income-void/expense contention.
- Full Angular ChromeHeadless suite: **141 SUCCESS**, exit 0. The original Payroll/Budget tests were adapted from mock/localStorage expectations to API equivalents; no Phase 1/2 test files were edited. A regression test also verifies that late data after navigation does not recreate destroyed charts.
- Application and spec TypeScript checks: **both exit 0** with `npm exec -- tsc --noEmit -p tsconfig.app.json` and `npm exec -- tsc --noEmit -p tsconfig.spec.json`.
- Angular production build: **exit 0**, with the existing SCSS budgets (`payroll.scss`, `food-ordering.scss`) and LogRocket CommonJS warnings. SCSS files are unchanged.
- Real HTTP smoke test: **26 requests passed**, including Sanctum login/session/CSRF/CORS, accounting salary/budget flow, idempotent replay, original salary snapshot, void history, and student restrictions, against a new isolated SQLite database.

Oracle MySQL 8 and a live GitHub Actions run were not executed. The browser access host was unavailable, and native Chrome access was rejected by the Computer Use permission gate; no visual or browser-to-backend end-to-end pass is claimed. Exact commands, file inventory, isolation guards and remaining limitations are in [PHASE3_PAYROLL_BUDGET.md](PHASE3_PAYROLL_BUDGET.md).

Optional Phase 3 concurrency command (from `backend/`, PHP 8.4.1+):

```powershell
$env:PHASE3_MYSQL_TEST_CONFIG=(Resolve-Path '../tmp/phase3-tools/isolated-database.json').Path
& '../tmp/phase1-tools/php84-runtime/php.exe' vendor/bin/phpunit tests/Feature/FinanceConcurrencyTest.php --no-progress
```

The private test-server JSON contains `host`, `port`, `username`, `password`, `dataDirectory`. The suite only permits host `127.0.0.1`, a non-3306 port, and an actual `@@datadir` matching a workspace `tmp/phase3-*` directory. Each test creates and drops its own random `campus_finance_phase3_test_*` database. Default CI skips this opt-in suite. Never point it at an application database.

## Phase 4 verification on the current Windows working tree

All results below were executed on 12 December 2026 with the existing PHP 8.4.28 runtime, Node 24.21.0/npm 11.19.0, and installed dependencies. No dependency/lockfile update was needed.

| Check | Actual result |
| --- | --- |
| Full Laravel SQLite suite | **138 passed, 875 assertions, 17 skipped** (155 total), exit 0 |
| Auth/Profile + StudentFinance on isolated MariaDB 10.11.19/InnoDB | **35 passed, 251 assertions**, exit 0 |
| New independent-process payment concurrency suite on MariaDB | **6 passed, 111 assertions**, exit 0 |
| Phase 4 PHP syntax | **31 PHP files passed** `php -l` |
| Additive migration | Fresh up on SQLite/MariaDB; isolated SQLite down/up preserves legacy invoice and creates no false receipts |
| Full Angular Jasmine/Karma ChromeHeadless | **179 SUCCESS**, exit 0 |
| Production Angular build | Exit 0; original two SCSS budget warnings and LogRocket CommonJS warning remain |
| TypeScript application / spec | Both exit 0 (`tsc --noEmit`) |
| Actual HTTP integration | **84 requests passed** with real Sanctum session cookies, CSRF/CORS, all roles, tuition, meal/wallet/order, payroll/budget/sales |
| Native Chrome check | Login, server-backed Profile and Invoice Management rendered; real invoices, full totals and three source receipts were visible on the isolated database |

The default suite skips the 5 Phase 2, 6 Phase 3 and 6 Phase 4 opt-in concurrency cases. The six Phase 4 cases were then run separately on real InnoDB, covering matching-key replay, competing keys/staff, cross-invoice key reuse, payment/cancellation, payment/edit amount authority, and duplicate external references. Phase 2/3 concurrency suites were not rerun separately in this phase. All their ordinary regression tests passed in the full suite.

Commands from root (use the existing local PHP runtime where `php` is not PHP 8.4.1+):

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
Remove-Item Env:PHASE2_MYSQL_TEST_CONFIG,Env:PHASE3_MYSQL_TEST_CONFIG,Env:PHASE4_MYSQL_TEST_CONFIG -ErrorAction SilentlyContinue
Push-Location backend
& '../tmp/phase1-tools/php84-runtime/php.exe' artisan test --compact
Pop-Location
$env:CHROME_BIN='C:/Program Files/Google/Chrome/Application/chrome.exe'
npm.cmd test -- --watch=false --browsers=ChromeHeadless
npm.cmd run build
npm.cmd exec -- tsc --noEmit -p tsconfig.app.json
npm.cmd exec -- tsc --noEmit -p tsconfig.spec.json
```

Optional real-database commands used an **owned temporary server**, guarded private configuration and randomly created/dropped test databases; they do not use the application's `.env` database:

```powershell
# Root; requires the explicitly isolated Phase 4 server to be running.
& 'tmp/phase1-tools/php84-runtime/php.exe' tmp/phase4-tools/run-student-finance-mariadb-suite.php
Push-Location backend
$env:PHASE4_MYSQL_TEST_CONFIG=(Resolve-Path '../tmp/phase4-tools/isolated-database.json').Path
& '../tmp/phase1-tools/php84-runtime/php.exe' vendor/bin/phpunit tests/Feature/InvoicePaymentConcurrencyTest.php --no-progress
Remove-Item Env:PHASE4_MYSQL_TEST_CONFIG
Pop-Location
```

The committed concurrency tests refuse port 3306, non-localhost, and an actual `@@datadir` outside the exact owned workspace `tmp/phase4-*` path. The server helpers, private credentials, backups and raw logs remain ignored under `tmp/phase4-tools`; normal CI does not need them. The HTTP smoke command was `node tmp/phase4-tools/http-smoke.cjs` against a separate newly migrated/seeded SQLite server. Never run that stateful smoke workflow on real application data. The native Chrome test closed only its owned tab, preserving existing browser tabs. No browser financial mutation was needed.

Tests cover real registration/normalization/role injection/hash/rate limits, own profile/protected fields, ownership and role matrix, invoice CRUD/cancellation/filter/pagination/full summaries, exact amounts, payment rollback/constraints/idempotency, legacy protection and real meal receipts without duplicate money. Angular tests replace old mock expectations with API behavior while retaining permission, validation and error regressions; no existing Phase 1/2/3 backend test file was changed. Complete inventory and limits: [Phase 4 report](PHASE4_EYAD_AUTH_STUDENT_FINANCE.md).

Oracle MySQL 8, a live GitHub Actions run, browser mobile layouts, and live external payment processing were not tested. Native Chrome was available in Phase 4 despite its Phase 3 permission limitation. Build warnings remain unchanged; no SCSS file was modified.

## Phase 5 complete integration verification (12–13 December 2026)

| Check | Executed result |
| --- | --- |
| Full Laravel suite on SQLite | 151 passed, 1045 assertions, 21 optional skips (172 total), exit 0 |
| Full Laravel suite with Oracle MySQL 8.4.13 selected | 151 passed, 1045 assertions, 21 optional skips, exit 0 |
| Phase 2 original concurrency methods/workers on Oracle MySQL | 5 passed, 100 assertions, exit 0 |
| Phase 3 original concurrency methods/workers on Oracle MySQL | 6 passed, 120 assertions, exit 0 |
| Phase 4 original concurrency methods/workers on Oracle MySQL | 6 passed, 123 assertions, exit 0 |
| Phase 5 cross-module concurrency on Oracle MySQL | 4 passed, 90 assertions, exit 0 |
| Full Angular Jasmine/Karma ChromeHeadless suite | 200 SUCCESS, exit 0; rerun after resuming |
| Production build / app TypeScript / spec TypeScript | All exit 0; rerun after resuming |
| PHP syntax | All 13 Phase 5 PHP source/test files passed |
| Migrations and repeat seeding on owned Oracle MySQL | All 15 migrations applied; two seed runs preserve row counts; InnoDB and financial unique indexes verified |
| Actual HTTP integration on one owned MySQL database | 85 requests passed, real Sanctum cookies/CSRF/CORS and all four roles |
| Chrome desktop | Student menu/search/orders/meal receipt; staff queue/terminal states; accounting budget/payroll/invoices/receipts; admin queue/payroll/navigation verified |

The normal suite intentionally skips 21 opt-in cases. Every one was run separately against Oracle MySQL: 17 inherited Phase 2–4 cases plus 4 Phase 5 cases. Original concurrency files/workers were not edited. Their local-MariaDB datadir checks were replaced **only in ignored temporary subclasses' setup** with owned-Docker host/port/path/server-UUID/marker verification; the original test methods, worker processes and teardown executed unchanged. Additional setup assertions explain different assertion counts from historical MariaDB results. The dedicated Phase 4 migration down/up test still uses its explicitly isolated SQLite connection by design; all 15 migration up operations and repeat seeding were separately verified on Oracle MySQL.

Exact commands (existing local PHP runtime; normal backend commands run from `backend/`):

```powershell
# Normal isolated SQLite suite: clear all PHASE2/3/4/5_MYSQL_TEST_CONFIG variables.
$env:APP_ENV='testing'; $env:DB_CONNECTION='sqlite'; $env:DB_DATABASE=':memory:'; $env:DB_URL=''
& '../tmp/phase1-tools/php84-runtime/php.exe' artisan test --compact
# Root; guarded owned Oracle MySQL 8 Docker instance must already be running.
& 'tmp/phase1-tools/php84-runtime/php.exe' tmp/phase5-tools/run-mysql-suite.php
& 'tmp/phase1-tools/php84-runtime/php.exe' tmp/phase5-tools/run-legacy-concurrency.php
& 'tmp/phase1-tools/php84-runtime/php.exe' tmp/phase5-tools/verify-migrations-seeders.php
# backend/: four new cross-module contention cases
$env:PHASE5_MYSQL_TEST_CONFIG=(Resolve-Path '../tmp/phase5-tools/isolated-mysql.json').Path
& '../tmp/phase1-tools/php84-runtime/php.exe' vendor/bin/phpunit tests/Feature/SystemConcurrencyTest.php --no-progress
# Root
$env:CHROME_BIN='C:/Program Files/Google/Chrome/Application/chrome.exe'
npm.cmd test -- --watch=false --browsers=ChromeHeadless
npm.cmd run build
npm.cmd exec -- tsc --noEmit -p tsconfig.app.json
npm.cmd exec -- tsc --noEmit -p tsconfig.spec.json
node tmp/phase5-tools/http-smoke.cjs
```

The HTTP workflow is stateful and must only target its newly created owned demo database, never application data. It had already passed before resumption and was not blindly rerun against populated fixtures. Temporary helpers/private configuration/logs are ignored under `tmp/phase5-tools`. The MySQL image is the official `mysql:8.4`, actual server version 8.4.13, published on localhost 33198; it was not MariaDB. No normal application database or unrelated container was modified.

Browser financial writes were exercised through HTTP tests rather than UI clicks. Desktop navigation/rendering/search/login/logout were observed in Chrome. One transient admin login fetch error recovered with explicit retry; no product-code change was justified. Exhaustive mobile/browser testing and a live GitHub Actions run remain outside this evidence. The existing payroll/food-ordering SCSS budget warnings and LogRocket CommonJS warning remain; SCSS and dependency lockfiles were preserved. Full inventory and preservation evidence: [Phase 5 report](PHASE5_FULL_INTEGRATION.md).

## Historical verification from the imported Milestone 2 branch

The results below were recorded by the imported branch in a different environment. They are retained as history, not as verification of the current Windows working tree. Phase 1 commands, test changes, and current results are recorded in [PHASE1_STABILIZATION.md](PHASE1_STABILIZATION.md).

- Laravel feature suite: **10 tests passed, 27 assertions** on PHP 8.5.12 with SQLite.
- Laravel migrations and seed data: passed on SQLite.
- `composer validate --no-check-publish`: passed.
- `composer audit --locked --no-dev`: no advisories found.
- Angular application and spec TypeScript checks: passed.
- Angular template/compiler check (`ngc`): passed.
- Direct esbuild browser bundle: passed.
- Angular CLI `npm test` and `npm run build`: could not complete in this Codex macOS environment; Node exited with `Abort trap: 6` during builder startup. The same abort reproduced on the unmodified `origin/master` baseline with the same installed toolchain. The configured GitHub Actions job is the remaining authoritative Angular build/test check.

## Manual acceptance checklist

| Scenario                                 | Expected result                                                       |
| ---------------------------------------- | --------------------------------------------------------------------- |
| Student signs in, refreshes, and returns | Sanctum cookie restores the server session                            |
| Student opens another user's URL/data    | API denies access or returns only the authenticated student's records |
| Top up with the same idempotency key     | Only one ledger credit is created                                     |
| Add unavailable item / invalid quantity  | Server rejects the cart update                                        |
| Checkout with insufficient balance       | No order is created and wallet stays unchanged                        |
| Repeat a checkout request with same key  | Original order is returned; wallet is not charged again               |
| Staff advances order status              | Only the next valid status is accepted                                |
| Staff cancels before completion          | Wallet is refunded once; terminal orders cannot be changed            |
| Subscribe with sufficient wallet funds   | One debit, one purchase ledger and subscription; no new invoice        |
| Subscribe with insufficient funds        | Clear error; balance, ledger and subscriptions unchanged              |
| Replay a subscription request key        | Original subscription/payment returned without another debit          |
| Subscribe twice while active             | New-key activation is rejected; same-key request replays               |
| Renew after expiry                       | New paid subscription; historical subscription remains visible         |
| Cancel subscription                      | Payment retained, no automatic refund; legacy invoice rules preserved  |
| Create/edit/archive employee             | API persists changes; salary history keeps its original name/base     |
| Generate monthly salary                  | Base + shift allowance - deductions calculated exactly on server      |
| Retry salary generation / confirmation   | Same request replays; employee/month and paid expense stay unique     |
| Pay salary without department funds      | Rejected; salary remains pending                                     |
| Allocate funds / record expense          | Server ledger and full-period summaries update, independent of page   |
| Void a manual financial entry            | History retained; voiding spent income is rejected                    |
| Complete/cancel cafeteria order          | Only completed orders count once as CAFETERIA income                  |
| Student/staff opens payroll or budget    | Navigation hides controls and backend denies every finance endpoint   |
| LogRocket App ID blank                   | Recording/metrics SDK does not initialize                             |

## Coverage limits

Backend unit/integration tests cover wallet idempotency, transactional checkout, balance rollback, order isolation/refunds, wallet-funded subscriptions, request-key conflicts, legacy invoice preservation, expiry/renewal, additive migration compatibility, and rollback after a real debit, plus Phase 4 auth/profile/invoice/receipt cases above. Angular tests cover payment results, retries, pending states, partial failures, receipts, and wallet/history refresh. Phase 6 adds protected profile deletion, server-first preferences, guest-session JSON/guard regressions, monitoring privacy and presentation tests. Current native desktop/mobile Chrome coverage is recorded in PHASE6_FINAL_VERIFICATION.md; earlier Phase 4/5 limits remain historical. No percentage coverage or exhaustive browser end-to-end claim is made. GitHub Actions must be confirmed after push. The actual local case study is complete; remote LogRocket dashboards still require the team's real App ID and synthetic-only deployment evidence.

## Phase 6 final verification

See FINAL_TEST_RESULTS.md for current results, exact executed commands, skipped-case accounting, failed investigations and clean-install evidence. Current Oracle result is 165 passed/1115 assertions plus all 21 optional concurrency cases separately; Angular is 215 SUCCESS. Earlier phase counts above are historical.

For a fresh clone, install locked dependencies using PHP 8.4.1+ and supported Node 24 (tested 24.21.0), run composer check-platform-reqs from backend, then npm test -- --watch=false --browsers=ChromeHeadless, npm run build and npx tsc -p tsconfig.app.json --noEmit / npx tsc -p tsconfig.spec.json --noEmit from root. Chrome must be installed; on Windows set CHROME_BIN to its real executable path if autodetection fails.

For MySQL ordinary tests, create a fresh, disposable database on an isolated MySQL 8.4 instance. Set DB_CONNECTION=mysql, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in the current test process, with DB_URL empty; run php artisan test --compact from backend. Tests use RefreshDatabase and must never target an application or shared database. phpunit.xml uses SQLite in-memory by default; process environment overrides its non-forced DB defaults. CI now explicitly selects its disposable Oracle service database. Optional concurrency tests require their guarded private configurations; they are not silently enabled against a regular MySQL port.

Responsive evidence and local diagnostic methodology are in PERFORMANCE_CASE_STUDY.md/PHASE6_FINAL_VERIFICATION.md. Clean npm installation can display lifecycle notices for known native optional packages; it was followed by successful actual build and tests rather than assuming installation was sufficient. No dependency lockfile was changed.
