import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';
import { Component } from '@angular/core';
import { App } from './app';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { SessionState } from './core/services/session-state';

@Component({ template: 'Test route' })
class TestRoute {}

describe('App', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [App],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
  });

  it('should create the app', () => {
    const fixture = TestBed.createComponent(App);
    const app = fixture.componentInstance;

    expect(app).toBeTruthy();
  });

  it('should render the application title', () => {
    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();

    const compiled = fixture.nativeElement as HTMLElement;

    expect(compiled.querySelector('h1')?.textContent).toContain('Campus Finance');
  });

  it('should display the main navigation', () => {
    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();

    const compiled = fixture.nativeElement as HTMLElement;

    const links = compiled.querySelectorAll('nav a');

    expect(Array.from(links).map((link) => link.getAttribute('href'))).toContain('/');
  });

  it('shows only public navigation to guests', () => {
    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();
    const urls = Array.from(
      fixture.nativeElement.querySelectorAll('nav a') as NodeListOf<HTMLAnchorElement>,
    ).map((link) => link.getAttribute('href'));
    expect(urls).toContain('/login');
    expect(urls).toContain('/signup');
    expect(urls).not.toContain('/wallet');
    expect(urls).not.toContain('/department-budget');
  });
  for (const [role, allowed, forbidden] of [
    ['student', '/meal-plans', '/payroll'],
    ['accounting', '/payroll', '/wallet'],
    ['cafeteria-staff', '/cafeteria-orders', '/student-fees'],
    ['admin', '/department-budget', '/wallet'],
  ] as const) {
    it(`matches the shared ${role} authorization in global navigation`, () => {
      TestBed.inject(SessionState).setUser({ id: '1', fullName: 'Demo', email: 'a@test', role });
      const fixture = TestBed.createComponent(App);
      fixture.detectChanges();
      const urls = Array.from(
        fixture.nativeElement.querySelectorAll('nav a') as NodeListOf<HTMLAnchorElement>,
      ).map((link) => link.getAttribute('href'));
      expect(urls).toContain(allowed);
      expect(urls).not.toContain(forbidden);
      expect(urls).toContain('/profile');
    });
  }
  it('leaves protected content when the shared session expires without another navigation', async () => {
    const session = TestBed.inject(SessionState),
      router = TestBed.inject(Router);
    router.resetConfig([
      { path: 'wallet', component: TestRoute },
      { path: 'login', component: TestRoute },
    ]);
    session.setUser({ id: '1', fullName: 'Student', email: 's@test', role: 'student' });
    const fixture = TestBed.createComponent(App);
    fixture.detectChanges();
    await router.navigateByUrl('/wallet');
    session.setUser(null);
    fixture.detectChanges();
    await fixture.whenStable();
    expect(router.url).toBe('/login');
    fixture.destroy();
  });
});
