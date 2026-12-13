import { bootstrapApplication } from '@angular/platform-browser';
import { appConfig } from './app/app.config';
import { App } from './app/app';
import { monitoring } from './app/core/services/monitoring';

monitoring.start();

bootstrapApplication(App, appConfig).catch((err) => {
  monitoring.applicationError();
  console.error(err);
});
