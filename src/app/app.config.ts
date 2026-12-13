import {
  ApplicationConfig,
  ErrorHandler,
  inject,
  provideAppInitializer,
  provideBrowserGlobalErrorListeners,
} from '@angular/core';
import { provideRouter } from '@angular/router';
import { provideHttpClient } from '@angular/common/http';
import { routes } from './app.routes';
import { Auth } from './core/services/auth';
import { MonitoringErrorHandler } from './core/services/monitoring-error-handler';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    { provide: ErrorHandler, useClass: MonitoringErrorHandler },
    provideRouter(routes),
    provideHttpClient(),
    provideAppInitializer(() => inject(Auth).ensureLoaded()),
  ],
};
