import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter, Router } from '@angular/router';
import { Auth } from '../services/auth';
import { authGuard, roleGuard } from './auth.guard';
describe('Auth guards', () => {
  let session: any;
  let router: Router;
  beforeEach(() => {
    session = {
      currentUser: signal(null),
      ensureLoaded: async () => {},
      isLoggedIn: () => !!session.currentUser(),
      hasRole: (role: string) => session.currentUser()?.role === role,
    };
    TestBed.configureTestingModule({
      providers: [provideRouter([]), { provide: Auth, useValue: session }],
    });
    router = TestBed.inject(Router);
  });
  it('redirects anonymous visitors to login', async () => {
    const result = await TestBed.runInInjectionContext(() => authGuard({} as never, {} as never));
    expect(router.serializeUrl(result as any)).toBe('/login');
  });
  it('allows the authorized role after loading the backend session', async () => {
    session.currentUser.set({ id: '1', role: 'student' });
    const result = await TestBed.runInInjectionContext(() =>
      roleGuard({ data: { roles: ['student'] } } as never, {} as never),
    );
    expect(result).toBeTrue();
  });
});
