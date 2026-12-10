import { bootstrapApplication } from '@angular/platform-browser';
import { appConfig } from './app/app.config';
import { App } from './app/app';
import LogRocket from 'logrocket';
import { environment } from './environments/environment';

if (environment.logRocketAppId)
  LogRocket.init(environment.logRocketAppId, {
    dom: { inputSanitizer: true },
    network: {
      requestSanitizer: (request) => ({ ...request, headers: {}, body: null }),
      responseSanitizer: () => null,
    },
  });

bootstrapApplication(App, appConfig).catch((err) => console.error(err));
