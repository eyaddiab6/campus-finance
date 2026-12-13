import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter, Router } from '@angular/router';
import { Home } from './home';
import { Auth } from '../../core/services/auth';
describe('Home', () => {
  let user: any;

  beforeEach(async () => {
    user = signal(null);
    await TestBed.configureTestingModule({
      imports: [Home],
      providers: [
        provideRouter([]),
        {
          provide: Auth,
          useValue: {
            currentUser: user,
            isLoggedIn: () => user() !== null,
            logout: async () => {},
          },
        },
      ],
    }).compileComponents();
  });

  it('shows guest home content', () => {
    const fixture = TestBed.createComponent(Home);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Campus Finance');
    fixture.destroy();
  });
  it('waits for server logout before navigating away', async () => {
    const auth = TestBed.inject(Auth);
    const router = TestBed.inject(Router);
    let finish!: () => void;
    spyOn(auth, 'logout').and.returnValue(
      new Promise<void>((resolve) => {
        finish = resolve;
      }),
    );
    const navigation = spyOn(router, 'navigateByUrl').and.resolveTo(true);
    const fixture = TestBed.createComponent(Home);
    const result = fixture.componentInstance.logout();
    expect(navigation).not.toHaveBeenCalled();
    finish();
    await result;
    fixture.destroy();
  });
  it('keeps the page and shows an error when server logout fails', async () => {
    spyOn(TestBed.inject(Auth), 'logout').and.rejectWith(new Error('offline'));
    const navigation = spyOn(TestBed.inject(Router), 'navigateByUrl').and.resolveTo(true);
    const fixture = TestBed.createComponent(Home);
    await fixture.componentInstance.logout();
    expect(navigation).not.toHaveBeenCalled();
    expect(fixture.componentInstance.logoutError()).toContain('could not confirm');
    fixture.destroy();
  });

  it('shows only links allowed for the authenticated role', () => {
    user.set({ id: '1', role: 'student' });
    const fixture = TestBed.createComponent(Home);
    expect(
      fixture.componentInstance.availableLinks().some((link: any) => link.url === '/wallet'),
    ).toBeTrue();
    expect(
      fixture.componentInstance.availableLinks().some((link: any) => link.url === '/payroll'),
    ).toBeFalse();
    fixture.destroy();
  });
});
