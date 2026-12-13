# Final test results

Recorded 13 December 2026 (Africa/Cairo). Current source is the working tree, not merely the 152 staged files. Commands below were actually executed locally. Remote GitHub Actions has not been run for these changes.

| Verification | Actual result |
| --- | --- |
| Full Laravel suite, isolated Oracle MySQL 8.4.13 | 165 passed, 1115 assertions, 21 opt-in concurrency cases skipped; 186 total, exit 0 |
| Phase 2 original concurrency methods/workers, Oracle harness | 5 passed, 100 assertions, exit 0 |
| Phase 3 original concurrency methods/workers, Oracle harness | 6 passed, 120 assertions, exit 0 |
| Phase 4 original concurrency methods/workers, Oracle harness | 6 passed, 123 assertions, exit 0 |
| Phase 5 SystemConcurrencyTest | 4 passed, 90 assertions, exit 0 |
| Complete Angular suite after Phase 6 | 215 SUCCESS, Chrome Headless 158, exit 0 |
| Clean npm ci in new ignored source copy | 468 packages installed, exit 0; npm reported four package lifecycle-script notices |
| Clean-copy Angular suite/build | 215 SUCCESS; production build exit 0 without warnings |
| Clean Composer install | 111 locked packages, scripts/package discovery completed, exit 0 |
| Composer check-platform-reqs | all requirements successful on PHP 8.4.28 |
| TypeScript application/spec | both exit 0; final rerun recorded with completion verification |
| PHP syntax | 137 application/config/migration/route/test files, zero failures |
| MySQL migrations and seed repetition | all 15 migrations; two seed runs, stable expected counts, InnoDB and financial unique indexes verified |
| HTTP integration baseline in fresh Phase 6 schema | 85 real requests passed across all four roles, CSRF, auth, tuition/wallet/order/meal/payroll/budget |
| Additional Phase 6 HTTP verification | 19 requests passed: server-initialized readable preference cookie, invalid preference, profile deletion, incorrect CSRF/password, retained wallet and forbidden accounting deletion |
| Final authenticated-guest API regression | 5 requests passed; authenticated login/register return JSON 409 with correct CORS and no HTML redirect |
| Local browser-diagnostics unit tests | 3 passed, zero failures; node --test scripts/browser-diagnostics.test.mjs |
| Responsive Student Fees affected-suite rerun | 25 SUCCESS after the 800px filter-wrap fix; both final complete suites above include that fix |

## Exact commands and local artifacts

From repository root, Windows verification runtime (replace with your supported php executable when reproducing):

~~~powershell
& tmp/phase1-tools/php84-runtime/php.exe tmp/phase5-tools/run-mysql-suite.php
& tmp/phase1-tools/php84-runtime/php.exe tmp/phase5-tools/run-legacy-concurrency.php
# Final Phase 3/4 recovery with a longer outer harness wall-clock budget:
& tmp/phase1-tools/php84-runtime/php.exe tmp/phase6-tools/run-final-concurrency.php
& tmp/phase1-tools/php84-runtime/php.exe tmp/phase5-tools/verify-migrations-seeders.php
node tmp/phase6-tools/http-smoke.cjs
node tmp/phase6-tools/http-phase6.cjs
node tmp/phase6-tools/verify-guest-redirect.cjs
node --test scripts/browser-diagnostics.test.mjs
$env:CHROME_BIN='C:/Program Files/Google/Chrome/Application/chrome.exe'
npm test -- --watch=false --browsers=ChromeHeadless
npm run build
npx tsc -p tsconfig.app.json --noEmit
npx tsc -p tsconfig.spec.json --noEmit
~~~

PHP syntax was checked for every current Git-listed PHP source (including the public entrypoint and Blade template), excluding ignored runtime/dependency/cache artifacts:

~~~powershell
$env:GIT_OPTIONAL_LOCKS='0'
$phpPaths=@(git ls-files --cached --others --exclude-standard -- '*.php' | Sort-Object -Unique)
foreach ($phpPath in $phpPaths) {
    & tmp/phase1-tools/php84-runtime/php.exe -l $phpPath
    if ($LASTEXITCODE -ne 0) { throw "PHP syntax failure: $phpPath" }
}
~~~

Phase 5 concurrency was run from backend, with PHASE5_MYSQL_TEST_CONFIG set to the absolute private tmp/phase5-tools/isolated-mysql.json path:

~~~powershell
& ../tmp/phase1-tools/php84-runtime/php.exe artisan test --compact --filter=SystemConcurrencyTest
~~~

Clean dependency commands used an isolated source copy tmp/phase6-clean-ed3ce3c0eb4479d7; the original node_modules/vendor were preserved:

~~~text
npm ci --no-audit --no-fund
php composer.phar install --working-dir=<clean-copy>/backend --no-interaction --prefer-dist
php composer.phar check-platform-reqs --working-dir=<clean-copy>/backend
~~~

Ignored evidence: tmp/phase6-tools/backend-final-165.log, concurrency-final-234.log (Phase 2 pass and subsequent outer timeout), concurrency-recovery-34.log, phase3-final-oracle.log, phase4-final-oracle.log, concurrency-final-5.log, migrations-seeders.log, http-smoke.log, http-phase6.log, guest-http-final.log, angular-submission-final-215.log, clean-submission-final-215.log, student-fees-responsive-tests.log, clean-build-final.log, build-submission-final.log, diagnostics-tests.log, clean-composer-install.log, composer-platform.log, php-syntax.json and typescript-results.json. These artifacts/private configs are not submission source.

The Oracle harness only adapts the old host-specific setup to the verified owned Docker MySQL UUID/ownership marker/datadir. It executes original Phase 2/3/4 methods/workers unchanged; assertion counts include guard assertions. The default suite skips these opt-in tests intentionally; all 21 were executed separately. One migration rollback test explicitly chooses SQLite by design; all 15 migration ups and seed repetition were independently checked on Oracle. Local Docker storage uses Windows case-insensitive bind storage; Linux case behavior was not established.

## Investigations, including unsuccessful runs

Monitoring tests first failed compilation before the new module existed, then all seven passed. Profile deletion first returned 405, proving the missing endpoint; a test initially omitted Sanctum's stateful Origin and was corrected to the same browser request setup as existing auth tests. Cookie tests first proved missing server initialization, then the new cookie/profile tests passed (10 tests, 30 assertions). An initial CSS scoping experiment increased size and was removed; the final presentation-component split passed unchanged budgets. Two Phase 5 concurrency command attempts used an incorrect working directory/config path and failed before tests; the corrected command passed all four. An Angular run passed 210 tests but its owned headless browser launcher logged delayed cleanup; the later 215-test run completed successfully. Authenticated users reopening login/register exposed an existing Laravel guest HTML redirect (302), which surfaced as a browser fetch/CORS error. Four new backend role cases first failed on that redirect, then passed with 40 assertions after shared-session JSON 409 middleware; two Angular guest-guard cases first failed compilation before the guard existed, then passed. The final five-request HTTP regression and native Chrome redirect/logout/account-switch review passed. An 800px Student Fees review exposed a clipped Apply filters button; wrapping the existing row fixed it, followed by 25 affected component tests, both complete 215-test suites and a warning-free production build. Three diagnostic-unit cases verify CLS window anchoring, fixed interaction/measure labels and non-local opt-out. No unsuccessful attempt is reported as a passing result.

During the final parallel Oracle rerun, Phase 2 passed but the old outer harness hit its 240-second wall-clock timeout during Phase 3 under contention. This attempt is a failed harness run, not an assertion pass. After the other SQL jobs completed, a separate ignored recovery runner gave only the parent process a 900-second allowance and reran the unchanged original Phase 3 and Phase 4 methods/workers/barriers/assertions sequentially; both passed (6/120 and 6/123). Phase 5 also passed all 4/90, taking 622233ms during concurrent load. No application timeout or assertion was weakened, and no orphan test schema was found.

Concurrency helpers and full stateful HTTP fixtures currently remain in ignored tmp; their private credentials are deliberately excluded. Fresh-clone ordinary MySQL tests are reproducible through TESTING.md. Reproducing the exact guarded optional Oracle harness requires recreating an explicitly owned isolated server/configuration; this is a tooling portability limitation, not a failure of the executed cases. CI currently runs ordinary MySQL tests and skips optional local-only contention suites.
