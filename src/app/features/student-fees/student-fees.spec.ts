import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { signal } from '@angular/core';
import { provideRouter } from '@angular/router';
import { StudentFees } from './student-fees';
import { Auth } from '../../core/services/auth';
import { Invoices } from '../../core/services/invoices';
describe('StudentFees', () => {
  let user: any;
  let invoices: Invoices;
  beforeEach(async () => {
    user = signal({ id: 'STU001', fullName: 'Student', email: 's@test', role: 'student' });
    await TestBed.configureTestingModule({
      imports: [StudentFees],
      providers: [
        provideHttpClient(),
        provideRouter([]),
        { provide: Auth, useValue: { currentUser: user } },
      ],
    }).compileComponents();
    invoices = TestBed.inject(Invoices);
    spyOn(invoices, 'loadFromApi').and.resolveTo();
  });
  it('shows only invoices owned by the current user', () => {
    const fixture = TestBed.createComponent(StudentFees);
    const c = fixture.componentInstance;
    expect(c.studentInvoices().every((i) => i.studentId === 'STU001')).toBeTrue();
    fixture.destroy();
  });
  it('loads invoice data from the shared backend service', async () => {
    const fixture = TestBed.createComponent(StudentFees);
    await fixture.whenStable();
    expect(invoices.loadFromApi).toHaveBeenCalled();
    fixture.destroy();
  });
  it('calculates the student invoice totals', () => {
    const fixture = TestBed.createComponent(StudentFees);
    const c = fixture.componentInstance;
    expect(c.totalAmount()).toBe(91800);
    expect(c.paidAmount()).toBe(45000);
    expect(c.unpaidAmount()).toBe(46800);
    fixture.destroy();
  });
  it('filters invoices by status and search text', () => {
    const fixture = TestBed.createComponent(StudentFees);
    const c = fixture.componentInstance;
    c.statusFilter.set('paid');
    expect(c.filteredInvoices().map((invoice) => invoice.id)).toEqual(['INV001']);
    c.statusFilter.set('all');
    c.searchQuery.set('winter');
    expect(c.filteredInvoices().map((invoice) => invoice.id)).toEqual(['INV002']);
    fixture.destroy();
  });
  it('allows accounting to manage invoices', () => {
    user.set({ id: 'ACC001', fullName: 'Accountant', email: 'a@test', role: 'accounting' });
    const fixture = TestBed.createComponent(StudentFees);
    expect(fixture.componentInstance.canManageInvoices()).toBeTrue();
    expect(fixture.componentInstance.studentInvoices().length).toBe(3);
    fixture.destroy();
  });
});
