import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { signal } from '@angular/core';
import { Signup } from './signup';
import { Auth } from '../../../core/services/auth';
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
});
