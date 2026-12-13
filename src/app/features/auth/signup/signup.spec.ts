import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { signal } from '@angular/core';
import { Signup } from './signup';
import { Auth } from '../../../core/services/auth';
import { SignupProfileService } from '../../../core/services/signup-profile.service';
describe('Signup', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [Signup],
      providers: [
        provideRouter([]),
        {
          provide: Auth,
          useValue: {
            currentUser: signal(null),
            register: jasmine.createSpy().and.resolveTo({ success: true, message: 'ok' }),
            logout: async () => {},
          },
        },
      ],
    }).compileComponents();
  });
  it('renders registration form', () => {
    expect(TestBed.createComponent(Signup).componentInstance).toBeTruthy();
  });
  it('validates input before creating account', () => {
    const c = TestBed.createComponent(Signup).componentInstance;
    c.onSubmit();
    expect(c.signupForm.invalid).toBeTrue();
  });
  it('keeps a successfully created account when optional local metadata cannot be saved', async () => {
    const auth = TestBed.inject(Auth);
    const logout = spyOn(auth, 'logout');
    spyOn(TestBed.inject(SignupProfileService), 'save').and.returnValue(false);
    const navigation = spyOn(TestBed.inject(Router), 'navigateByUrl').and.resolveTo(true);
    const fixture = TestBed.createComponent(Signup);
    const component = fixture.componentInstance;
    component.signupForm.patchValue({
      username: 'new-student',
      fullName: 'New Student',
      email: 'new@example.test',
      password: 'Student123!',
      confirmPassword: 'Student123!',
    });
    await component.onSubmit();
    expect(logout).not.toHaveBeenCalled();
    expect(navigation).toHaveBeenCalledWith('/profile');
    fixture.destroy();
  });
  it('shows server registration failures without navigating or saving metadata', async () => {
    const auth = TestBed.inject(Auth);
    (auth.register as jasmine.Spy).and.resolveTo({
      success: false,
      message: 'This email is already registered.',
    });
    const save = spyOn(TestBed.inject(SignupProfileService), 'save');
    const fixture = TestBed.createComponent(Signup);
    const component = fixture.componentInstance;
    component.signupForm.patchValue({
      username: 'student',
      fullName: 'Student Name',
      email: 's@example.test',
      password: 'Student123!',
      confirmPassword: 'Student123!',
    });
    await component.onSubmit();
    expect(component.errorMessage()).toContain('already registered');
    expect(save).not.toHaveBeenCalled();
    expect(component.isSubmitting()).toBeFalse();
    fixture.destroy();
  });
  it('prevents duplicate registration submissions while pending', async () => {
    const auth = TestBed.inject(Auth);
    let finish!: (value: unknown) => void;
    (auth.register as jasmine.Spy).and.returnValue(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const fixture = TestBed.createComponent(Signup);
    const component = fixture.componentInstance;
    component.signupForm.patchValue({
      username: 'student',
      fullName: 'Student Name',
      email: 's@example.test',
      password: 'Student123!',
      confirmPassword: 'Student123!',
    });
    const pending = component.onSubmit();
    await component.onSubmit();
    expect(auth.register).toHaveBeenCalledTimes(1);
    finish({ success: false, message: 'Unavailable' });
    await pending;
    expect(component.isSubmitting()).toBeFalse();
    fixture.destroy();
  });
});
