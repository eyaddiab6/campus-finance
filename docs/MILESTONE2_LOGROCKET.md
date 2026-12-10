# LogRocket Metrics and Case Study

## App connection

Install is already included through the `logrocket` package. Set `logRocketAppId` in `src/environments/environment.ts` to the app ID copied from the team's LogRocket project. Initialization stays disabled while that value is blank; no account ID or dashboard access was available when this branch was prepared. Never put API secrets in this browser configuration. If enabled, the SDK redacts every input, request headers/body, and response body while retaining request timing and errors.

The SDK captures web-session performance data such as LCP, FID, CLS, DOM Complete, TTFB, network timing, CPU, and long tasks. The app additionally emits three duration metrics as custom events (no student IDs or wallet amounts are attached):

1. `ApiRequestCompleted.durationMs`, tagged by API route, HTTP method, and success/error status.
2. `CheckoutCompleted.durationMs`, tagged by success/error status.
3. `MealPlanActivationCompleted.durationMs`, tagged by success/error status.

## Dashboard setup after the team connects its account

Create a dashboard with charts for p50/p95 `ApiRequestCompleted.durationMs`, p50/p95 `CheckoutCompleted.durationMs` and failure rate, and p50/p95 `MealPlanActivationCompleted.durationMs` and failure rate. Filter API timings by `route` and `status`. Use a 7-day range and compare it with the preceding 7 days. Alert on sustained checkout failures and API p95 above 2 seconds.

## Case study template

**Question:** Are backend delays or failures preventing students from completing cafeteria checkout?

**Baseline:** Record seven days of checkout p50/p95 latency, checkout failure rate, API request p95 by route, and completed checkout sessions. Annotate deployments.

**Change:** After identifying the slowest request through LogRocket sessions and network timings, record the deployed fix and date.

**Result:** Compare the next seven days with baseline using the same dashboard filters. Report latency and failure-rate changes with sample counts. Include one anonymized session that demonstrates the diagnosed issue and its resolution.

No dashboard data or measured before/after results are claimed by this template; those require the project App ID, account access, and recorded sessions.
