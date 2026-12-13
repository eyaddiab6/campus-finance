import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse, provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Api } from './api';
import { SessionState } from './session-state';

describe('Api CSRF recovery', () => {
  let api: Api;
  let http: HttpTestingController;
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    api = TestBed.inject(Api);
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());
  it('clears authenticated state when the current server session returns 401', async () => {
    const session = TestBed.inject(SessionState);
    session.setUser({ id: '1', fullName: 'Student', email: 's@test', role: 'student' });
    const result = api.get('invoices').catch((error) => error);
    http
      .expectOne('http://localhost:8000/api/v1/invoices')
      .flush({ message: 'Unauthenticated.' }, { status: 401, statusText: 'Unauthorized' });
    await result;
    expect(session.user()).toBeNull();
  });
  it('does not let an old 401 erase a newly established user session', async () => {
    const session = TestBed.inject(SessionState);
    session.setUser({ id: '1', fullName: 'Old', email: 'old@test', role: 'student' });
    const result = api.get('invoices').catch((error) => error);
    session.setUser({ id: '2', fullName: 'New', email: 'new@test', role: 'student' });
    http
      .expectOne('http://localhost:8000/api/v1/invoices')
      .flush({}, { status: 401, statusText: 'Unauthorized' });
    await result;
    expect(session.user()?.id).toBe('2');
  });
  it('preserves the original 419 error if CSRF refresh also fails', async () => {
    const result = api.patch('profile', { fullName: 'Updated' }).catch((error) => error);
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    http
      .expectOne('http://localhost:8000/api/v1/profile')
      .flush({}, { status: 419, statusText: 'Expired' });
    await new Promise((resolve) => setTimeout(resolve, 0));
    http
      .expectOne('http://localhost:8000/sanctum/csrf-cookie')
      .flush({}, { status: 503, statusText: 'Unavailable' });
    expect(((await result) as HttpErrorResponse).status).toBe(419);
  });
  it('refreshes CSRF after a 419 without repeating a non-idempotent financial request', async () => {
    const result = api.post('invoices', { amount: '100.00' }).catch((error) => error);
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    http
      .expectOne('http://localhost:8000/api/v1/invoices')
      .flush({ message: 'CSRF token mismatch.' }, { status: 419, statusText: 'Expired' });
    await new Promise((resolve) => setTimeout(resolve, 0));
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    expect(((await result) as HttpErrorResponse).status).toBe(419);
    http.expectNone('http://localhost:8000/api/v1/invoices');
  });
});
