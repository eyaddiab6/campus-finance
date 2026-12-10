# Milestone 2 Submission Checklist

## Implemented on `feature/yassin-milestone2`

- [x] Laravel 13 project and Composer lockfile.
- [x] MySQL-compatible migrations, Eloquent models, seeded local demo accounts/menu/plans.
- [x] Sanctum session authentication and server role middleware.
- [x] Wallet summary/top-up/history and date/type filtering with server-owned balance.
- [x] Food catalog CRUD/search, session cart, transactional idempotent checkout, shared order history/status, cancellation refund.
- [x] Meal-plan subscribe/cancel/history and unique invoice creation.
- [x] Shared completed cafeteria sales endpoint for Ali's budget integration.
- [x] Angular API integration for auth, wallet, store, order history, subscriptions and invoice reading.
- [x] LogRocket SDK gating, privacy redaction, and three duration events.
- [x] Backend tests, local demo setup, API contract, and LogRocket case-study template.
- [x] GitHub Actions CI workflow.

## Verification and team actions still required

- [x] Laravel tests: 10 passed / 27 assertions; SQLite migrations and Composer audit passed locally.
- [x] Angular TypeScript/spec typecheck and Angular template compilation passed locally.
- [ ] GitHub Actions Angular test and production build pass after branch push.
- [ ] Eyad and Ali review and accept the proposed user ID, invoice, and shared food-order contracts.
- [ ] Set the team's LogRocket App ID and create dashboard charts using the instructions in `MILESTONE2_LOGROCKET.md`.
- [ ] Gather real seven-day baseline/follow-up data before writing measured case-study results.
- [ ] Review existing Milestone 1 screens and connect remaining accounting/payment and budget persistence to the backend.
- [ ] Capture genuine screenshots only if required by the instructor.

## Limitations to disclose

- Wallet top-ups are demo credits; no payment processor is configured.
- Existing Payroll and Department Budget entry screens remain browser-local, although completed cafeteria sales are exposed by the shared backend endpoint.
- Actual LogRocket dashboards/results need the team project account and recorded sessions.
