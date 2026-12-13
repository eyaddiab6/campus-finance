import { MonitoringErrorHandler } from './monitoring-error-handler';
import { monitoring } from './monitoring';

describe('MonitoringErrorHandler', () => {
  it('reports a generic application failure without passing the exception to monitoring', () => {
    const report = spyOn(monitoring, 'applicationError');
    spyOn(console, 'error');
    new MonitoringErrorHandler().handleError(new Error('Synthetic private account data'));
    expect(report).toHaveBeenCalledOnceWith();
  });
});
