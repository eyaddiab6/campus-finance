import { ErrorHandler, Injectable } from '@angular/core';
import { monitoring } from './monitoring';

@Injectable()
export class MonitoringErrorHandler extends ErrorHandler {
  override handleError(error: unknown): void {
    // Raw exceptions remain local; the remote event contains only a fixed message.
    monitoring.applicationError();
    super.handleError(error);
  }
}
