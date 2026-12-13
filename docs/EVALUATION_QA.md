# Evaluation Questions and Answers — Milestone 2

## How does login persist?

Laravel authenticates the account and keeps session data in the server-side database; an HttpOnly cookie carries its session identifier. Angular calls Sanctum's CSRF endpoint before state-changing requests and restores the session from `/api/v1/auth/user`. Role access is enforced again by Laravel middleware.

## How is checkout safe from duplicate charges?

Each request includes an idempotency UUID. Laravel locks the user's wallet and relevant food rows, reads current prices and availability, recalculates the total in integer cents, and commits the wallet debit, transaction, order, and order items together. Replays with the same key return the existing order.

## How do student and cafeteria views share orders?

Both read and update the same `food_orders` and `food_order_items` tables. Staff status transitions are validated server-side. Cancellation refunds once, while completion makes a row visible in the shared cafeteria-sales endpoint.

## How is a meal plan paid, and what happens to student fees?

The student pays from the wallet. Laravel locks the student and authoritative plan, then locks and debits the wallet, writes a purchase transaction, and creates the subscription with its payment receipt in one transaction. A persisted per-student UUID request key prevents duplicate charges. A wallet-paid subscription has a null invoice ID and creates no unpaid invoice. Tuition and historical invoices remain in the shared invoice API. Cancellation retains the payment without an automatic refund.

## What do the LogRocket metrics measure?

The app measures API, checkout and meal-plan duration locally and can send only fixed duration/status events after a real App ID and synthetic-only opt-in. DOM/network/console/IP and raw exception capture are disabled; session identity is a random UUID plus role. See LOGROCKET_SETUP.md and PERFORMANCE_CASE_STUDY.md. Local measurements are actual; remote dashboards still require the owner account.

## Is this ready for real payments?

No. Top-ups are demo credits and no payment processor is connected. The backend demonstrates persistent records, validation, transactions, idempotency, and role enforcement for the academic milestone.

## Why is account deletion restricted?

An unused authenticated student can confirm the current password to delete their own profile. A wallet or any historical financial reference requires retention; no cascade deletes financial records. Accounting/admin/staff self-deletion is forbidden. This completes profile CRUD while explaining the financial audit limitation explicitly.

## What was fixed in final verification?

Official requirements exposed the missing profile-delete operation and server-first preference-cookie initialization. Both now have regression tests. Native browser review also found the authenticated guest-route HTML redirect and an 800px clipped filter button; JSON conflict handling, an Angular guest guard and filter wrapping fixed them with regression/affected-suite checks. Presentation-only cart/payroll components removed style warnings without increasing budgets. MySQL selection, platform checking and TypeScript validation were added to CI. Exact executed results are in FINAL_TEST_RESULTS.md; no remote CI/dashboard or video is claimed.

## What is still needed for submission?

The actual LogRocket project ID/charts and evidence, owner review of the three-page report, the two-minute video, approval of the explicit Git manifest/pending merge, remote CI after push, accessible Drive link/sheet entry and confirmation of late-submission arrangements. The official PDF prints 12 December 2026; no extension was supplied.
