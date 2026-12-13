import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter, Router } from '@angular/router';
import { Auth } from '../services/auth';
import { authGuard, roleGuard, guestGuard } from './auth.guard';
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
  it('allows anonymous visitors to use login and signup', async () => {
    const result = await TestBed.runInInjectionContext(() => guestGuard({} as never, {} as never));
    expect(result).toBeTrue();
  });
  it('redirects signed-in users away from login and signup to their profile', async () => {
    session.currentUser.set({ id: '3', role: 'admin' });
    const result = await TestBed.runInInjectionContext(() => guestGuard({} as never, {} as never));
    expect(router.serializeUrl(result as any)).toBe('/profile');
  });
  it('allows the authorized role after loading the backend session', async () => {
    session.currentUser.set({ id: '1', role: 'student' });
    const result = await TestBed.runInInjectionContext(() =>
      roleGuard({ data: { roles: ['student'] } } as never, {} as never),
    );
    expect(result).toBeTrue();
  });

  it('allows an authenticated user to open their profile', async () => {
    session.currentUser.set({ id: '1', role: 'student' });
    expect(await TestBed.runInInjectionContext(() => authGuard({} as never, {} as never))).toBeTrue();
  });

  it('redirects guests away from role-protected pages', async () => {
    const result = await TestBed.runInInjectionContext(() =>
      roleGuard({ data: { roles: ['admin'] } } as never, {} as never),
    );
    expect(router.serializeUrl(result as any)).toBe('/login');
  });

  const roleCases = [
    { name: 'blocks students from payroll', role: 'student', roles: ['admin', 'accounting'], allowed: false },
    { name: 'allows accounting to open student fees', role: 'accounting', roles: ['student', 'accounting', 'admin'], allowed: true },
    { name: 'blocks accounting from the student wallet', role: 'accounting', roles: ['student'], allowed: false },
    { name: 'allows admins to open department budgets', role: 'admin', roles: ['admin', 'accounting'], allowed: true },
    { name: 'allows cafeteria staff to open order management', role: 'cafeteria-staff', roles: ['cafeteria-staff', 'admin'], allowed: true },
    { name: 'blocks cafeteria staff from student fees', role: 'cafeteria-staff', roles: ['student', 'accounting', 'admin'], allowed: false },
    { name: 'blocks routes with an empty role list', role: 'admin', roles: [], allowed: false },
    { name: 'blocks routes without role metadata', role: 'admin', roles: undefined, allowed: false },
  ];
  for (const testCase of roleCases) {
    it(testCase.name, async () => {
      session.currentUser.set({ id: '1', role: testCase.role });
      const result = await TestBed.runInInjectionContext(() =>
        roleGuard({ data: { roles: testCase.roles } } as never, {} as never),
      );
      if (testCase.allowed) expect(result).toBeTrue();
      else expect(router.serializeUrl(result as any)).toBe('/profile');
    });
  }
});
