# Phase 1 stabilization record

Date: 12 December 2026. Scope: preserve and integrate the existing code, repair financial list pagination and exact money conversion, investigate test regressions, and verify the available suites. Meal-plan payment changes are explicitly deferred to Phase 2.

## Original Git state and preservation

- Branch: `integration/m2-final`; `HEAD` and local `master`: `a5a2ab9`.
- Original index: 152 staged files (107 added, 45 modified). The staged tracked content matched local `review/yassin-milestone2`.
- Original unstaged change: 73 added lines in `backend/app/Services/WalletService.php`, including `debitForMealPlan`. That file must remain byte-for-byte unchanged in Phase 1.
- Original untracked files: the three Milestone 1 PDF/HTML report files. They must remain byte-for-byte unchanged and untracked.
- Original file bytes, binary staged/unstaged patches, and an index-entry manifest were copied to the ignored `tmp/phase1-safety-2026-12-12T16-00-56-916Z/` directory before editing. No stage, unstage, reset, stash, commit, merge, or push operation was used.
- Original index-entry SHA256: `4d0e21a1378c55db316065a72957ce3015a7a4131d027dc0424d5d5b3303c55d`.
- Original staged binary diff SHA256: `a12f1835fbcecc1bc053cce5d55ffeff49ce16f3e5a79f69a1bc8371f80a6e52`.

## Tests compared with local master

The original staged Angular suite contained 76 test declarations versus 142 in `master`. No spec file was deleted, but the following suites were shortened:

| Spec | master | Imported staged code |
| --- | ---: | ---: |
| Auth guards | 11 | 2 |
| Auth service | 13 | 3 |
| Wallet service | 6 | 2 |
| Food store service | 9 | 2 |
| Meal plan service | 7 | 2 |
| Signup profile service | 5 | 1 |
| Student Fees | 11 | 5 |
| Cafeteria Orders | 7 | 1 |
| Food Ordering | 5 | 1 |
| Home | 5 | 2 |
| Login | 4 | 3 |
| Signup | 6 | 2 |
| Profile | 4 | 1 |

Some removals were appropriate: mock authentication stored in sessionStorage, direct mutation of mock wallets, and an in-memory cross-role order ledger no longer describe the server-backed implementation. However, the migration also lost important negative-path and authorization assertions. The existing backend suite covers some checkout behavior, but is not equivalent to all the removed scenarios.

Phase 1 adds 26 Angular tests without removing any imported test: history pagination (2), authenticated/role route access (10), invoice authorization/history/duplicate protection (7), private signup-profile isolation/validation/cleanup (4), and authentication failure/session/logout handling (3). These are tests of the current behavior; the invoice form remains a client-side prototype pending Phase 4.

Backend regression tests cover wallet and sales response envelopes, pagination across equal timestamps, filter retention, ownership, roles, and empty results. Money tests cover signed decimal conversion, large exact amounts, integer boundaries, malformed/inexact inputs, overflow, and formatting. Full browser cookie/CSRF journeys and concurrent MySQL payment tests remain future work; SQLite tests do not establish MySQL locking behavior.

## Dependency requirements and installation

- Node used: `24.21.0`; npm: `11.19.0`. Installed Angular packages permit Node `^22.22.3 || ^24.15.0 || >=26.0.0`; CI selects Node 26.
- `npm.cmd ci --ignore-scripts --no-audit --no-fund --cache ./tmp/phase1-tools/npm-cache` installs the existing lockfile. It completed successfully with 468 packages; neither frontend manifest nor lockfile was changed. Transitive deprecation warnings were emitted; this command did not run an advisory audit.
- PHP found outside PATH: `C:/xampp/php/php.exe`, version `8.3.37`. Composer lock installation correctly rejects it because Symfony 8.2 packages require PHP `>=8.4.1`, despite the root `^8.3` constraint. The lockfile is preserved; dependencies must not be resolved with `composer update` just to bypass this requirement.
- Composer 2.11.4 was downloaded into ignored `tmp/phase1-tools/` after checking the official installer SHA384. PHP 8.4.28 NTS x64 was downloaded from the official Windows PHP release, verified against SHA256 `c1f9280588b7b6ad7b518969022f0b0175f106fab9d0639ad0e4ce7cd47ac1ed`, and extracted there. Its local `php.ini` enables the test/runtime extensions, including `pdo_sqlite`; system PHP and XAMPP settings are not changed.
- Composer's Windows download attempts encountered temporary-file permissions and connection failures. Missing package archives were fetched from GitHub codeload using the exact commit references in `composer.lock`, then installed with network access disabled. All 111 locked packages are installed. The final `install --no-interaction --prefer-dist --no-scripts --no-progress --no-autoloader` completed with exit 0 and nothing left to install/update/remove.
- Optimized autoload generation did not finish during this run and was interrupted. A development autoloader was generated with Composer's own `AutoloadGenerator` API, with optimization and scripts disabled in memory only (`tmp/phase1-tools/generate-dev-autoload.php`). No Composer manifest/configuration was rewritten. The backend tests below ran using that development autoloader. Normal optimized autoload generation on this Windows machine remains unverified.
- No `.env` file, application database, migration, or seed operation is needed for the SQLite in-memory test suite. Avoid `composer setup` during stabilization because that script includes application migrations.

## Verification

Frontend command results:

| Command from repository root | Result |
| --- | --- |
| `npm.cmd test -- --watch=false --browsers=ChromeHeadless` with `CHROME_BIN=C:/Program Files/Google/Chrome/Application/chrome.exe` | 102 tests passed; exit 0 |
| `npm.cmd run build` | Passed; exit 0; initial bundle 402.09 kB |
| `node node_modules/typescript/bin/tsc -p tsconfig.app.json --noEmit --incremental false` | Passed; exit 0 |
| `node node_modules/typescript/bin/tsc -p tsconfig.spec.json --noEmit --incremental false` | Passed; exit 0 |

The initial sandboxed Angular test command failed on directory access restrictions and a new test fixture's widened string type. The fixture was corrected; the full test command was rerun outside the sandbox and passed. Production build warnings remain: Food Ordering SCSS exceeds the 4 kB warning budget by 653 bytes, Payroll SCSS by 776 bytes, and LogRocket is CommonJS. Budget limits were not raised and warnings were not suppressed.

Before the Money fix, direct PHP regression probes observed `-0.50 -> 50`, `-1.25 -> -75`, loss of a cent for `90071992547409.93`, and incorrect formatting of `PHP_INT_MAX`. The same four direct assertions passed after the fix. This is separate from the PHPUnit suite and must not be reported as a PHPUnit pass.

Backend commands were run from `backend/` with `APP_ENV=testing`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, and an empty `DB_URL` explicitly set in the process environment:

| Command | Result |
| --- | --- |
| `../tmp/phase1-tools/php84-runtime/php.exe vendor/bin/phpunit tests/Feature/PaginationContractTest.php --testdox` before the controller fix | Expected regression failure: 10 tests, 23 assertions, 4 failures. Both endpoints returned a nested paginator instead of a flat `data` array; empty results were objects instead of arrays. |
| `../tmp/phase1-tools/php84-runtime/php.exe vendor/bin/phpunit --bootstrap ../tmp/phase1-tools/red-money-bootstrap.php --filter test_converts_exact_decimal_amounts_to_signed_cents --do-not-cache-result tests/Unit/MoneyTest.php` | Regression check against the saved original Money implementation: 12 cases, 8 passed, 3 assertion failures and 1 error. No working-tree file was reverted for this check. |
| `../tmp/phase1-tools/php84-runtime/php.exe artisan test --compact` after the fixes | **55 passed, 149 assertions; exit 0.** Includes all 10 original tests, 35 new Money data cases, and 10 new API contract/authorization/top-up cases. |
| `../tmp/phase1-tools/php84-runtime/php.exe ../tmp/phase1-tools/composer.phar validate --no-check-publish --no-interaction` | Valid; exit 0 |
| `../tmp/phase1-tools/php84-runtime/php.exe ../tmp/phase1-tools/composer.phar check-platform-reqs --no-interaction` | All requirements satisfied; exit 0 |

The controller fixes use reusable Laravel JSON resources, preserve the transaction/sale field names and top-up envelope, retain filters in page links, and add a deterministic ID tie-breaker for equal timestamps. Angular's existing history reader now matches the server envelope; no production Angular service rewrite was needed.

## Files changed in Phase 1

Existing files changed only in the working tree:

- `backend/app/Http/Controllers/Api/WalletController.php`
- `backend/app/Http/Controllers/Api/CafeteriaSalesController.php`
- `backend/app/Services/Money.php`
- `src/app/core/guards/auth.guard.spec.ts`
- `src/app/core/services/auth.spec.ts`
- `src/app/core/services/signup-profile.service.spec.ts`
- `src/app/core/services/wallet.service.spec.ts`
- `src/app/features/student-fees/student-fees.spec.ts`
- `README.md`
- `docs/MILESTONE2_API_CONTRACT.md`
- `docs/TESTING.md`

New files left untracked:

- `backend/app/Http/Resources/WalletTransactionResource.php`
- `backend/app/Http/Resources/CafeteriaSaleResource.php`
- `backend/tests/Feature/PaginationContractTest.php`
- `backend/tests/Unit/MoneyTest.php`
- `docs/PHASE1_STABILIZATION.md`

Backup, dependency cache, and portable-tool files under `tmp/` are ignored and are not staged deliverables.

## Final preservation and remaining limits

`node tmp/phase1-tools/verify-preservation.cjs` checks the original index-entry hash, staged binary diff hash, HEAD, all 155 backup hashes, every original file outside the intentional Phase 1 edits, the protected WalletService bytes, the three original report hashes and untracked status, and the untouched dependency manifests/lockfiles and meal-plan payment files. `git diff --check` checks the resulting tracked edits.

The original 152 staged entries remain unchanged; all Phase 1 changes are unstaged or new untracked files. The original WalletService modification and the three original untracked reports are unchanged. No application MySQL database, `.env`, migration, or seed operation was used; tests created only SQLite in-memory data.

No Phase 1 functional test blocker remains. Limits: optimized Windows autoload generation was not verified; the existing three Angular build warnings remain; MySQL concurrency and real browser cookie/CSRF end-to-end tests were not run; GitHub Actions was not triggered because no commit or push was made. Meal-plan wallet payment behavior and the older unpaid-invoice expectation remain unchanged for Phase 2. Other lost prototype scenarios are documented above for migration to the appropriate later phases rather than restoring obsolete mock-storage behavior.
