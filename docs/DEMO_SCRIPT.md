# Milestone 2 Demo Walk-Through

## Start the app

1. Configure `backend/.env` with MySQL credentials, generate the app key, then run migrations and seeds.
2. Start Laravel with `php artisan serve` from `backend/`.
3. Start Angular with `npm start` from the repository root and open `http://localhost:4200`.

## Student workflow

1. Sign in as `student@demo.test` with the local demo password `Student123!`.
2. Visit Wallet, review the balance and weekly spending, and add demo funds.
3. Open Food Ordering, search the menu, add items, adjust quantities, and check out.
4. Show the successful order, updated wallet balance, and order status/history.
5. Open Meal Plans, subscribe to a plan, then show the invoice under Student Fees.
6. Cancel the subscription and show its status and invoice state.

## Staff workflow

1. Sign in as `staff@demo.test` with the local demo password `Staff123!`.
2. Open Cafeteria Orders and advance the student's order from pending to preparing, ready, and completed.
3. Sign in as accounting/admin and show completed sales from the shared order ledger. If cancelling an earlier order, show the single wallet refund.

## Notes

- Demo passwords and top-ups are for local presentation only.
- LogRocket remains disabled until the team App ID is configured. Do not claim dashboard results before collecting real sessions.
- The PowerShell/terminal build and test commands are documented in [TESTING.md](TESTING.md).
