# Campus Finance - Milestone 2 Report

Text companion extracted from the reviewed three-page PDF. Edit scripts/generate-submission-report.py to change the report, then install reportlab and pillow and run python scripts/generate-submission-report.py from repository root. This Markdown is not the generation input. Figures are genuine cropped sample runs in docs/screenshots/phase6.

## Page 1

GIU | ICS 511 | Campus Finance | Milestone 2 | 13 December 2026
1 / 3
GERMAN INTERNATIONAL UNIVERSITY - ICS 511 WEB PROGRAMMING
Campus Finance
Milestone 2: Full-stack finance and cafeteria management
Team name: Campus Finance. Winter Semester 2026.
1. Team and application idea
Member / ownership
University ID
University email
Eyad - authentication, profiles, tuition invoices and
payment history
16009022
eyad.diab@student.giu-uni.de
Yassin - wallet, food catalog/cart/checkout, orders and
meal plans
16004778
Yasin.ebaid@student.giu-uni.de
Ali - employees/payroll, department budgets and cafeteria
management
16001570
aley.azmi@student.giu-uni.de
Identifiers are copied from the existing final Milestone 1 report; integration work preserves the team's shared design and contribution
history.
The application joins student fee administration and cafeteria purchases with employee payroll and department
accounting. Four roles use one Angular frontend, one Laravel backend and one MySQL database. Financial
operations are academic simulations: no bank, card processor or salary transfer is connected.
2. Design and roles
Angular 22 standalone components, TypeScript, Tailwind v4/SCSS and Chart.js provide lazy routes, validated
forms, loading/error/success states, filters and pagination. Laravel 13/PHP 8.4 exposes /api/v1 through
controllers, form requests, resources and transaction services. Sanctum provides shared cookie authentication;
backend role middleware and ownership checks enforce access independently of Angular guards.
Students see their own fees, receipts, wallet, menu, orders and subscriptions. Accounting manages tuition
confirmations, employees, payroll and department finances. Cafeteria staff manage the shared order queue.
Admin has accounting/cafeteria management access; public registration always creates a student.
3. Data storage and user experience
MySQL/InnoDB stores users, password hashes, wallets and transactions, food orders/items, plans/subscriptions,
invoices/payment receipts, departments, employees, salary snapshots and financial records. Fifteen Laravel
migrations define keys and relationships. Server-owned state survives refresh and avoids conflicting browser
balances.
An HttpOnly cookie carries the session ID; session data and the temporary cart stay on the server. A readable
XSRF token supplies request headers. Laravel initializes the allowlisted food-preference cookie; optional fake
avatar/card-suffix metadata is tab-local sessionStorage. Financial state and passwords are never
client-persisted. The session cart supports the server-session bonus and isolates temporary baskets between
sign-ins.

## Page 2

GIU | ICS 511 | Campus Finance | Milestone 2 | 13 December 2026
2 / 3
4. Shared financial design and sample runs
Money calculations use integer cents. Checkout commits one wallet debit, transaction and order atomically. Meal subscriptions use
wallet payment and create no duplicate unpaid invoice. Persisted UUID request keys and row locks protect retries and contention.
Invoice receipts are immutable; budget reports derive completed sales and paid salaries from original sources rather than copying them.
Figure 1. Genuine Cafeteria Staff run: three shared orders, one pending; completed revenue is 120.00 EGP and excludes
cancelled/pending orders. Synthetic data; browser chrome/DevTools were cropped from the original capture.
Figure 2. Genuine Accounting run: income 10,120.00 EGP, expenses 6,000.10 EGP and balance 4,119.90 EGP; original sale and salary
sources are retained. Synthetic data; browser chrome/DevTools were cropped from the original capture.

## Page 3

GIU | ICS 511 | Campus Finance | Milestone 2 | 13 December 2026
3 / 3
5. Testing, defects and fixes
Verification used isolated Oracle MySQL Community 8.4.13/InnoDB with identity/ownership guards. Tests
created disposable schemas and preserved the application database and previous work. Clean npm and
Composer installations were exercised in a separate source copy; platform requirements passed on PHP 8.4.28
with Node 24.21.0/npm 11.19.0.
Executed verification
Actual result
Full Laravel suite on Oracle MySQL
165 passed; 1115 assertions; 21 opt-in cases skipped
All optional real-concurrency cases, separate guarded runs
Phase 2: 5; Phase 3: 6; Phase 4: 6; Phase 5: 4. All 21 passed
/433 assertions
Complete Angular Jasmine/Karma suite
215 SUCCESS on Chrome Headless 158; clean-copy suite
also passed
Production / TypeScript / PHP syntax
Build exit 0, zero warnings; app/spec tsc exit 0; 137 PHP files
passed
Database and HTTP integration
15 migrations; seed twice without duplicates; 85 +19 +5 actual
HTTP requests passed; 3 diagnostic unit tests
Regression tests exposed missing profile deletion and server-first preference-cookie initialization; both were
repaired. Only unused student accounts can be deleted with current-password confirmation; any wallet/history
returns 409 to retain financial audit records. Cart and salary-table presentation were extracted without changing
financial logic; unchanged style budgets now pass. The UMD-only LogRocket package has one documented
CommonJS exception. Authenticated guest-route HTML redirects were replaced by JSON 409 and an Angular
Profile redirect; the clipped 800px invoice filter now wraps. Tests cover validation, authorization, ownership,
cents, replay and contention.
6. Performance and monitoring case study
The official milestone permits three metrics of our choice. Angular emits API request, checkout and meal-plan
activation duration with only fixed success/error labels. Actual native Chrome mobile samples (390x844, no
throttling, local production build) were API refresh 1308ms, wallet checkout 1302ms and meal activation 3475ms.
They are single local samples under concurrent verification, not p50/p95 field data or a controlled before/after
improvement.
Additional Home diagnostics at desktop 1397x655 measured LCP 1060ms, CLS 0.0069 and a 24ms Event
Timing interaction sample. Meal Plans/Food Store still showed dynamic-content layout shifts. A five-probe
health-only sample median changed from 196ms to 108ms after per-process OPcache; the first cold request was
slower (1027ms). This is not a controlled application benchmark. Full methodology is in
PERFORMANCE_CASE_STUDY.md.
LogRocket is disabled until a genuine App ID and explicit synthetic-only deployment opt-in are supplied.
DOM/network/console and raw exception capture are disabled; opaque session UUID plus role, fixed duration
events and generic errors are permitted. No actual dashboard or remote recording is claimed. Owner account
setup and genuine dashboard screenshots remain required.
7. Submission status and limitations
Source, setup guides, API/design documentation, test evidence, traceability and the timed two-minute video run sheet are prepared. The
actual video, LogRocket dashboard evidence, approved Git staging/completion of the pending merge, push/remote CI and accessible
Drive/sheet submission remain owner actions. The email-confirmation bonus is not implemented. The official PDF prints 12 December
2026; verify late-submission arrangements. No extension, upload or remote CI pass is assumed.
