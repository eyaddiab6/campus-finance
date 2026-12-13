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
5. Open Meal Plans with sufficient wallet funds, subscribe, then show the payment receipt, reduced wallet balance, and purchase transaction. Confirm no new unpaid invoice appears in Student Fees.
6. Cancel the subscription and show its history/status. The payment remains recorded and is not automatically refunded; historical invoices are preserved.

## Staff workflow

1. Sign in as `staff@demo.test` with the local demo password `Staff123!`.
2. Open Cafeteria Orders and advance the student's order from pending to preparing, ready, and completed.
3. Sign in as accounting/admin and show completed sales from the shared order ledger. If cancelling an earlier order, show the single wallet refund.

## Authentication, profile and student finance workflow (Phase 4)

1. Register a new local demo account. Refresh Profile to show that name, username and email come from Laravel. Update those fields, save, and refresh again. The role remains student and the displayed user ID is the real Laravel ID. Optional local preferences are not the account record.
2. Log out and sign in as accounting/admin. Open Student Fees, find the student by name/ID and select their actual numeric ID. Create a tuition invoice with a description, positive amount and due date. Refresh to demonstrate persistence.
3. Edit the unpaid invoice, then record a manual/cash/bank-transfer accounting confirmation. Show the receipt's authoritative amount, timestamp, staff ID, method and optional external reference. Payment does not transfer money, debit the wallet or create department income. Paid invoices no longer offer edit/cancel/pay controls.
4. Create another unpaid invoice and cancel it. Show its retained cancelled row and that payable totals exclude it. Filter and page invoices; totals cover all matching rows, not only the displayed page. Historical source-linked invoices stay read-only; a legacy paid invoice without a receipt is explicitly labelled unavailable.
5. Sign in as the student and open Student Fees. Only that student's invoices and history appear; management controls are absent. The original Meal Plan wallet receipt from the earlier workflow appears beside real tuition receipts, without a second wallet charge or new invoice. Top-ups are not purchases in this history. Filter receipts by source/date and page results.
6. Sign in as cafeteria staff and confirm Student Fees APIs are forbidden. All roles retain their own profile access. For request-key replay/concurrent confirmation and expired-session/CSRF checks, use the automated test evidence rather than creating extra demo charges.

## Accounting/admin payroll and budget workflow

1. Sign in as `accounting@demo.test` / `Accounting123!` (or the seeded admin account).
2. Open Department Budget. Select CAFETERIA: the completed order from the staff workflow appears as read-only income once. A cancelled order does not appear as a sale. Do not add a separate manual cafeteria income entry.
3. Add an explicit Budget Allocation, for example `10000.00` EGP, with a date and description. No sample money is created by seeding. Create another department if needed, and rename/deactivate/reactivate it to demonstrate management.
4. Open Payroll. Review seeded employees or add a new employee with a unique code, department, name, and base salary. Update their name/salary and use employee search/pagination.
5. Generate a selected month's payroll with a total shift allowance and deductions. Review the server's snapshotted base/net salary. A second request for that employee/month is rejected; a retry of the same successful request key replays.
6. Mark the pending salary paid. Without sufficient department funds, the API rejects payment and leaves it pending. With funding, the salary is marked paid once with actor/time.
7. Return to Department Budget: the paid salary appears as one read-only expense. Filter months, page records, review the charts and download the full JSON report. Budget expenses use payment date; payroll reports use payroll month.
8. Add and then void a small manual expense. Enable Show voided history to see the retained entry. Voiding an allocation already spent is rejected. Archive an employee and show that their salary history and original base salary remain.
9. Sign in as Student and demonstrate that Payroll/Budget navigation and APIs deny access. Old browser-only prototype records are not imported into the shared ledger.

## Phase 5 integrated acceptance walkthrough

1. Use one configured Laravel/MySQL installation and the same browser session for all four demo roles. Show global navigation changing by role and login recovery after logout. Use fake local demo data only.
2. Student: inspect Wallet, menu search/categories, catalog/order pagination, wallet-funded Meal Plan and paginated subscription history. The active plan stays visible while viewing older history; checkout preview uses the server total.
3. Cafeteria staff: locate that student's shared order, complete one order and cancel another before completion. Show the completed-only revenue summary and final states; accounting uses these same source rows.
4. Accounting: show CAFETERIA income containing only the completed order; show a confirmed salary once as an expense. Open Student Fees and show paid/cancelled invoices and real tuition/meal receipts. Tuition does not add department income or debit the wallet.
5. Admin: show both finance and cafeteria management access, with the same records and totals. Student-only Wallet/Meal Plans links remain absent. Use the automated HTTP/concurrency evidence for duplicate requests and competing payments rather than repeatedly creating demo charges.

The Phase 5 browser review was read-only apart from local demo login/logout/search; financial writes were verified through real HTTP and automated tests on an owned isolated MySQL 8 database. Exact results and limits are in [PHASE5_FULL_INTEGRATION.md](PHASE5_FULL_INTEGRATION.md).

## Notes

- Demo passwords and top-ups are for local presentation only.
- LogRocket remains disabled until the team App ID is configured. Do not claim dashboard results before collecting real sessions.
- The PowerShell/terminal build and test commands are documented in [TESTING.md](TESTING.md).

## Official two-minute video run sheet (recording not created here)

Prepare the local synthetic database and windows in advance; use separate browser profiles for roles so login typing does not consume the video. Do not display real credentials, cookies or browser developer-tool payloads.

| Time | Demonstration |
| --- | --- |
| 0:00-0:15 | Team/project title; one Angular frontend, Laravel/Sanctum and MySQL; student login/profile and server data persistence |
| 0:15-0:40 | Wallet balance, add food to cart, wallet checkout; show one order and updated balance |
| 0:40-0:55 | Staff advances the same order to completed; explain cancellation would refund once |
| 0:55-1:10 | Meal Plan wallet subscription and original receipt; show no extra unpaid meal invoice |
| 1:10-1:35 | Accounting tuition receipt/history, payroll snapshot/allowance and Budget's original completed sale/paid salary |
| 1:35-1:50 | Show genuine three-metric LogRocket charts after owner setup; until then label local User Timing samples and remote evidence pending |
| 1:50-2:00 | Test results, source/report location, protected financial history and known demo limitations |

Profile CRUD demo: create a fresh student, read/update it, then use the explicit delete-unused-account panel with current password. Do this before opening Wallet or creating financial records; an existing wallet/history must instead return 409. ServerPreferenceCookieTest demonstrates the server's initial display cookie; do not expose session or CSRF values on video.

Official deliverables require a three-page report and a two-minute video. Current report is MILESTONE2_FINAL_REPORT.pdf. Eyad must record/review the actual video and complete the Drive/sheet submission; no recording, upload or dashboard is represented as completed by this run sheet.
