import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Auth } from './auth';
import type { User } from '../models/campus.models';

describe('Auth API client', () => {
  let auth: Auth;
  let http: HttpTestingController;
  const student: User = {
    id: '1',
    fullName: 'Demo Student',
    email: 'student@demo.test',
    role: 'student',
  };
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    auth = TestBed.inject(Auth);
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());
  it('restores the authenticated server session', async () => {
    const ready = auth.ensureLoaded();
    http.expectOne('http://localhost:8000/api/v1/auth/user').flush({ data: student });
    await ready;
    expect(auth.currentUser()).toEqual(student);
  });
  it('uses csrf cookie then posts credentials to the API', async () => {
    const resultPromise = auth.login(student.email, 'Student123!');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    const req = http.expectOne('http://localhost:8000/api/v1/auth/login');
    expect(req.request.withCredentials).toBeTrue();
    req.flush({ data: student });
    expect((await resultPromise).success).toBeTrue();
    expect(auth.hasRole('student')).toBeTrue();
  });
  it('registers a student through the server API', async () => {
    const resultPromise = auth.register('yasmin', 'Yasmin Ali', 'y@example.test', 'Password123!');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    http
      .expectOne('http://localhost:8000/api/v1/auth/register')
      .flush({ data: { ...student, fullName: 'Yasmin Ali', email: 'y@example.test' } });
    expect((await resultPromise).success).toBeTrue();
    expect(auth.currentUser()?.fullName).toBe('Yasmin Ali');
  });
});
