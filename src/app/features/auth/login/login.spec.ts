import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { signal } from '@angular/core';
import { Login } from './login';
import { Auth } from '../../../core/services/auth';
describe('Login', () => {
  let auth: any;
  beforeEach(async () => {
    auth = {
      currentUser: signal(null),
      login: jasmine.createSpy().and.resolveTo({ success: true, message: 'ok' }),
    };
    await TestBed.configureTestingModule({
      imports: [Login],
      providers: [provideRouter([]), { provide: Auth, useValue: auth }],
    }).compileComponents();
  });
  it('renders the login form', () => {
    expect(TestBed.createComponent(Login).componentInstance).toBeTruthy();
  });
  it('validates required credentials before calling the API', () => {
    const c = TestBed.createComponent(Login).componentInstance;
    c.onSubmit();
    expect(c.loginForm.invalid).toBeTrue();
    expect(auth.login).not.toHaveBeenCalled();
  });
  it('submits valid credentials to the API', async () => {
    const c = TestBed.createComponent(Login).componentInstance;
    const router = TestBed.inject(Router);
    const navigation = spyOn(router, 'navigateByUrl').and.resolveTo(true);
    c.loginForm.setValue({ email: 'student@demo.test', password: 'Student123!' });
    await c.onSubmit();
    expect(auth.login).toHaveBeenCalledWith('student@demo.test', 'Student123!');
    expect(navigation).toHaveBeenCalledWith('/profile');
  });
});
