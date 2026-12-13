# Performance case study

Measured 13 December 2026 (Africa/Cairo), Windows desktop, Node 24.21.0, PHP 8.4.28, Oracle MySQL Community 8.4.13/InnoDB, Chrome 158.0.0.0. Actual Angular production output served by the localhost verification server; PHP built-in server handles local API requests. Other test/install jobs were running, so these are single local samples without controlled hardware/CPU conditions. They are not p50/p95 field measurements or LogRocket dashboard data.

## Chosen milestone metrics

The official PDF section 4 says three metrics 'of your choice'; it does not prescribe Web Vitals or seven days of data.

| Metric / Angular source | Definition | Actual browser sample |
| --- | --- | --- |
| ApiRequestCompleted / core/services/api.ts | performance.now elapsed around the HTTP request; the normal pre-mutation CSRF initialization occurs outside this interval; an error's CSRF recovery can extend it | 1308ms after mobile checkout refresh; 2278ms after meal-plan refresh |
| CheckoutCompleted / core/services/food-store.service.ts | elapsed around the checkout service call, including its CSRF preparation, excluding the page's subsequent refresh | 1302ms, success, one synthetic Orange Juice order |
| MealPlanActivationCompleted / core/services/meal-plan.service.ts | elapsed around the subscription service call including CSRF preparation, excluding later page refresh | 3475ms, success, one synthetic Weekly Plan subscription |

The same measurements are written to the local User Timing buffer and, only after explicit configuration, to LogRocket. Only numeric duration and fixed success/error labels cross the monitoring boundary. Dashboard setup and owner steps are in LOGROCKET_SETUP.md. No actual account was available, so the remote-dashboard requirement remains open.

## Additional browser diagnostics

Native Chrome was operated through Computer Use. No Playwright/CDP scripts were used. The opt-in diagnostic script observes LargestContentfulPaint, LayoutShift and EventTiming, reads document horizontal overflow, and adds a fixed overlay. It performs no navigation or financial operation itself. The overlay adds measurement overhead. EventTiming uses a 16ms threshold; sub-threshold events are unavailable, and small interaction samples are provisional rather than a production INP assessment.

| Navigation / viewport | LCP | CLS session-window maximum | Interaction sample |
| --- | --- | --- | --- |
| Public Home, desktop 1397x655, reload then native click Log in | 1060ms | 0.0069 | 24ms; one observed interaction |
| Meal Plans, mobile emulation 390x844, then native synthetic subscription | 3140ms | 0.2735 | 48ms; one observed interaction |
| Food Store, mobile 390x844, add then checkout | 1460ms | 0.1282 | 56ms; two observed interactions |
| Wallet, mobile 390x844 | 948ms | 0.0190 | unavailable (no delivered qualifying event) |
| Student Fees/history, mobile 390x844 | 1204ms | 0.0330 | unavailable |

Home's initial window was maximized before the measured reload. Mobile and later desktop layout reviews used Chrome Responsive mode, fit-to-window, no network throttling, width/height set explicitly (390x844 and 1280x800). The already-configured DevTools Disable cache checkbox was on during mobile review. DPR, CPU model and device hardware were not controlled; this is emulation, not physical-phone coverage. Do not compare navigation LCP after changing a viewport without reloading. Layout shifts after loading dynamic content are visible on Meal Plans/Food Store and remain an optimization opportunity. A Payroll API request also reached 11197ms under concurrent local verification; no unproven SQL or server cause is asserted.

During later browser-control recovery, a mobile Home startup request took 33991ms and its LCP sample reached 34352ms; a subsequent independent API health probe returned 200 in 3816ms. These slow outliers are part of the actual observations, not omitted successes. They require further controlled server/browser profiling before making deployment performance claims. The initial supplemental CLS samples above came from the first diagnostic version; final diagnostic initialization was corrected to anchor the first shift window at the first delivered shift rather than navigation time. Those historical values remain observed samples and are not relabelled as remeasured final Core Web Vitals. The three chosen User Timing duration metrics are unaffected.

## Implemented improvement and evidence boundary

Large component styles were split into presentation-only FoodCart and PayrollTable components, leaving request keys, money and service operations in their existing parent/services. The earlier Phase 5 style warnings were payroll.scss 4.78kB and food-ordering.scss 4.65kB against 4kB warnings. Current production builds pass all unchanged budgets without warnings. Three new presentation tests cover server totals, quantity events, busy-state controls and the exact salary record emitted for payment. This demonstrates removal of build warnings; it does not prove a user-latency improvement. No controlled before/after Web Vitals baseline was collected.

## Narrow local runtime before/after observation

Repeated five independent GET /up health probes immediately before and after enabling the already-installed OPcache extension for only the owned local PHP server. All ten returned 200. Before: 300, 135, 196, 304, 186ms (median 196ms). After: 1027ms cold, 108, 64, 65, 114ms (median 108ms). Hardware/load were not controlled, samples are small, and health bootstrap is not a checkout/database benchmark; the cold post-restart request was slower. This supports only a local warm-bootstrap observation, not a universal percentage improvement. No php.ini or .env was changed.

Optional reproduction from backend/public with the installed extension: `php -d zend_extension=opcache -d opcache.enable_cli=1 -S localhost:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`. Use the normal documented Laravel setup first; the built-in server remains development-only.

Final 1280x800 desktop observations after the fixes: Wallet LCP 992ms, CLS sample 0.0099 and API 146ms; Meal Plans LCP 508ms, CLS sample 0.1602 and API 970ms; Food Store LCP 924ms, CLS sample 0.0633 and API 444ms. Each showed zero page overflow. These are additional independent samples, not controlled comparisons to the earlier mobile runs. The final diagnostic first-shift initialization has three executed Node regression tests. Responsive review also repaired the 800px Student Fees clipped filter action by wrapping the existing row, then visually rechecked it and the 1280px student pages. This is a verified layout correction, not a measured CLS improvement.

## Reproduce

Run the documented MySQL/Laravel setup, npm ci, npm run build, then node scripts/serve-verification.mjs --diagnostics. In Chrome open localhost:4200. Reload Home, wait for content and use a native link; read the overlay. For mobile use DevTools Responsive 390x844, no throttling, reload and operate synthetic accounts. Subscribe to Weekly Plan with enough demo balance, then add an item and checkout; read the fixed duration labels. Repeat multiple times on fresh synthetic accounts if calculating distributions; never repeatedly create payments merely to produce nicer metrics. Record failures as well as successes.
