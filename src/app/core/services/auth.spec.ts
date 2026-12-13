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
  it('deduplicates simultaneous session reads while allowing later revalidation', async () => {
    const first = auth.ensureLoaded();
    const second = auth.ensureLoaded();
    const request = http.expectOne('http://localhost:8000/api/v1/auth/user');
    request.flush({ data: student });
    await Promise.all([first, second]);
    expect(auth.currentUser()).toEqual(student);
  });
  it('updates the profile through PATCH and synchronizes the returned canonical user', async () => {
    auth.currentUser.set(student);
    const result = auth.updateProfile({
      fullName: 'Updated Student',
      username: 'updated',
      email: 'updated@test.example',
    });
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    const request = http.expectOne('http://localhost:8000/api/v1/profile');
    expect(request.request.method).toBe('PATCH');
    request.flush({
      data: {
        ...student,
        fullName: 'Updated Student',
        username: 'updated',
        email: 'updated@test.example',
      },
    });
    await result;
    expect(auth.currentUser()?.username).toBe('updated');
  });
  it('revalidates a previously loaded session instead of retaining an expired login', async () => {
    const first = auth.ensureLoaded();
    http.expectOne('http://localhost:8000/api/v1/auth/user').flush({ data: student });
    await first;
    const next = auth.ensureLoaded();
    http
      .expectOne('http://localhost:8000/api/v1/auth/user')
      .flush({ message: 'Unauthenticated.' }, { status: 401, statusText: 'Unauthorized' });
    await next;
    expect(auth.currentUser()).toBeNull();
  });
  it('keeps the user signed in if server logout cannot be confirmed', async () => {
    auth.currentUser.set(student);
    const result = auth.logout().catch((error) => error);
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    http
      .expectOne('http://localhost:8000/api/v1/auth/logout')
      .flush({ message: 'Unavailable' }, { status: 503, statusText: 'Unavailable' });
    await result;
    expect(auth.currentUser()).toEqual(student);
  });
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

  it('keeps rejected credentials logged out and exposes the server error', async () => {
    const promise = auth.login('wrong@example.test', 'wrong');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    http
      .expectOne('http://localhost:8000/api/v1/auth/login')
      .flush(
        { message: 'The supplied credentials are invalid.' },
        { status: 422, statusText: 'Unprocessable Entity' },
      );
    expect(await promise).toEqual({
      success: false,
      message: 'The supplied credentials are invalid.',
    });
    expect(auth.isLoggedIn()).toBeFalse();
  });

  it('treats an expired server session as anonymous', async () => {
    const promise = auth.ensureLoaded();
    http
      .expectOne('http://localhost:8000/api/v1/auth/user')
      .flush({ message: 'Unauthenticated.' }, { status: 401, statusText: 'Unauthorized' });
    await promise;
    expect(auth.currentUser()).toBeNull();
  });

  it('ends the server session and clears the authenticated client state', async () => {
    auth.currentUser.set(student);
    const promise = auth.logout();
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    const request = http.expectOne('http://localhost:8000/api/v1/auth/logout');
    expect(request.request.withCredentials).toBeTrue();
    request.flush({ message: 'Logged out successfully.' });
    await promise;
    expect(auth.isLoggedIn()).toBeFalse();
  });
});
