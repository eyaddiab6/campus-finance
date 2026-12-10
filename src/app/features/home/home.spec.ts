import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter } from '@angular/router';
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

  it('shows only links allowed for the authenticated role', () => {
    user.set({ id: '1', role: 'student' });
    const fixture = TestBed.createComponent(Home);
    expect(fixture.componentInstance.availableLinks().some((link: any) => link.url === '/wallet')).toBeTrue();
    expect(fixture.componentInstance.availableLinks().some((link: any) => link.url === '/payroll')).toBeFalse();
    fixture.destroy();
  });
});
