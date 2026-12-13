import LogRocket from 'logrocket';
import { environment } from '../../../environments/environment';

/** Financial pages deliberately have no DOM replay or automatic data capture. */
export const monitoringOptions = {
  dom: { isEnabled: false, inputSanitizer: true, textSanitizer: true, imageSanitizer: true, disablePageTitles: true },
  network: { isEnabled: false, requestSanitizer: () => null, responseSanitizer: () => null },
  console: { isEnabled: false, shouldAggregateConsoleErrors: false },
  browser: { urlSanitizer: () => 'https://campus-finance.invalid/redacted' },
  shouldCaptureIP: false,
  shouldDetectExceptions: false,
  persistUserIdInfo: false,
  forceCleanStart: true,
};
type Event = 'ApiRequestCompleted' | 'CheckoutCompleted' | 'MealPlanActivationCompleted';
type Role = 'student' | 'accounting' | 'admin' | 'cafeteria-staff';
type Sdk = Pick<typeof LogRocket, 'init' | 'track' | 'identify' | 'startNewSession' | 'captureMessage'>;

/** Only fixed labels and numeric durations cross this boundary. SDK failure is non-fatal. */
export function createMonitoring(sdk: Sdk, config: { logRocketAppId: string; monitoringSyntheticDataOnly: boolean }) {
  let started = false;
  let role: Role | null | undefined;
  function safely(action: () => void): void { try { action(); } catch { /* Monitoring cannot block application work. */ } }
  return {
    start(): void {
      if (started || !config.logRocketAppId || !config.monitoringSyntheticDataOnly) return;
      safely(() => { sdk.init(config.logRocketAppId, monitoringOptions); started = true; });
    },
    identifyRole(next: Role | null): void {
      if (!started || role === next) return;
      role = next;
      safely(() => {
        sdk.startNewSession();
        if (next) sdk.identify('demo-' + crypto.randomUUID(), { role: next });
      });
    },
    duration(event: Event, durationMs: number, status: 'success' | 'error'): void {
      if (Number.isFinite(durationMs) && durationMs >= 0) safely(() => {
        performance.measure(event, { start: Math.max(0, performance.now() - durationMs), duration: durationMs });
        // Bounded local buffer, with fixed names and no financial or personal details.
        if (performance.getEntriesByName(event, 'measure').length > 100) performance.clearMeasures(event);
      });
      if (!started || !Number.isFinite(durationMs) || durationMs < 0) return;
      safely(() => sdk.track(event, { durationMs: Math.min(3_600_000, Math.round(durationMs)), status }));
      if (status === 'error') safely(() => sdk.captureMessage('Operation failed'));
    },
    applicationError(): void { if (started) safely(() => sdk.captureMessage('Application error')); },
  };
}

export const monitoring = createMonitoring(LogRocket, environment);
