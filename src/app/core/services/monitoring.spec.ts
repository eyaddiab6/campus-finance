import { createMonitoring, monitoringOptions } from './monitoring';

describe('Monitoring privacy boundary', () => {
  const config = { logRocketAppId: 'synthetic/project', monitoringSyntheticDataOnly: true };
  function setup(settings = config) {
    const sdk = jasmine.createSpyObj('sdk', ['init', 'track', 'identify', 'startNewSession', 'captureMessage']);
    return { sdk, monitor: createMonitoring(sdk, settings) };
  }
  it('does not initialize or send anything without an actual configured app ID', () => {
    const { sdk, monitor } = setup({ ...config, logRocketAppId: '' });
    monitor.start(); monitor.identifyRole('student'); monitor.duration('CheckoutCompleted', 25, 'success');
    expect(sdk.init).not.toHaveBeenCalled(); expect(sdk.track).not.toHaveBeenCalled();
    expect(sdk.identify).not.toHaveBeenCalled();
  });
  it('requires explicit confirmation that the deployment contains synthetic data only', () => {
    const { sdk, monitor } = setup({ ...config, monitoringSyntheticDataOnly: false });
    monitor.start(); expect(sdk.init).not.toHaveBeenCalled();
  });
  it('initializes once with the privacy options', () => {
    const { sdk, monitor } = setup(); monitor.start(); monitor.start();
    expect(sdk.init).toHaveBeenCalledOnceWith(config.logRocketAppId, monitoringOptions);
  });
  it('disables DOM, payload, console, IP and raw exception collection', () => {
    expect(monitoringOptions.dom.isEnabled).toBeFalse();
    expect(monitoringOptions.network.isEnabled).toBeFalse();
    expect(monitoringOptions.network.requestSanitizer()).toBeNull();
    expect(monitoringOptions.network.responseSanitizer()).toBeNull();
    expect(monitoringOptions.console.isEnabled).toBeFalse();
    expect(monitoringOptions.shouldCaptureIP).toBeFalse();
    expect(monitoringOptions.shouldDetectExceptions).toBeFalse();
    expect(monitoringOptions.browser.urlSanitizer()).toBe('https://campus-finance.invalid/redacted');
  });
  it('uses a fresh opaque session identity with only the role', () => {
    const { sdk, monitor } = setup(); monitor.start(); monitor.identifyRole('student');
    const [id, traits] = sdk.identify.calls.mostRecent().args;
    expect(id).toMatch(/^demo-[a-f0-9-]{36}$/); expect(traits).toEqual({ role: 'student' });
    monitor.identifyRole('student'); expect(sdk.identify.calls.count()).toBe(1);
    monitor.identifyRole(null); expect(sdk.startNewSession.calls.count()).toBe(2);
  });
  it('emits only bounded duration/status and fixed event names', () => {
    const { sdk, monitor } = setup(); monitor.start();
    monitor.duration('ApiRequestCompleted', 12.6, 'error');
    expect(sdk.track).toHaveBeenCalledOnceWith('ApiRequestCompleted', { durationMs: 13, status: 'error' });
    expect(sdk.captureMessage).toHaveBeenCalledOnceWith('Operation failed');
    monitor.duration('CheckoutCompleted', Infinity, 'success');
    expect(sdk.track.calls.count()).toBe(1);
  });
  it('does not let SDK errors affect a financial operation or startup', () => {
    const { sdk, monitor } = setup(); sdk.init.and.throwError('unavailable');
    expect(() => monitor.start()).not.toThrow();
    monitor.duration('CheckoutCompleted', 1, 'success'); expect(sdk.track).not.toHaveBeenCalled();
  });
});
