# Testing and Quality Assurance — Milestone 2

## Automated checks

CI is defined in `.github/workflows/milestone2.yml`. It runs MySQL migration/seeding, Laravel feature tests, Angular tests, and a production build on pushes and pull requests.

Run locally from the repository root:

```sh
npm ci
npm test -- --watch=false --browsers=ChromeHeadless
npm run build
```

Run backend tests from `backend/` with PHP 8.3+ and Composer installed:

```sh
php artisan test
```

Laravel tests use the in-memory SQLite connection configured in `phpunit.xml`; no local MySQL service is needed for the PHPUnit suite. For the MySQL schema smoke test, create the database, configure `.env`, and run `php artisan migrate:fresh --seed`.

## Verification completed in this workspace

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
| Subscribe twice while active             | Second activation is rejected; one invoice exists                     |
| Cancel subscription                      | Unpaid invoice is cancelled; paid invoice stays paid                  |
| LogRocket App ID blank                   | Recording/metrics SDK does not initialize                             |

## Coverage limits

Backend unit/integration tests cover wallet idempotency, transactional checkout, balance rollback, order isolation/refunds, and meal-plan invoice creation. No percentage coverage claim is made. GitHub Actions must pass before merging. LogRocket dashboards and a results-based case study still require the team's App ID and real recorded sessions.
