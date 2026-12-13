import { TestBed, ComponentFixture } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { StudentFees } from './student-fees';
import { Auth } from '../../core/services/auth';
import { Api } from '../../core/services/api';
import { SessionState } from '../../core/services/session-state';
import { Invoice } from '../../core/models/campus.models';
import { PaymentRecord } from '../../core/models/payment.models';

describe('StudentFees', () => {
  let component: StudentFees,
    fixture: ComponentFixture<StudentFees>,
    api: jasmine.SpyObj<Api>,
    session: SessionState;
  let items: Invoice[], receipts: PaymentRecord[];
  const unpaid: Invoice = {
    id: 'i1',
    studentId: '1',
    type: 'tuition',
    description: 'Winter Tuition',
    amount: 1000.25,
    dueDate: '2026-12-20',
    status: 'unpaid',
    protected: false,
  };
  const payment: PaymentRecord = {
    id: 'p1',
    source: 'invoice-payment',
    invoiceId: 'i1',
    studentId: '1',
    description: 'Winter Tuition',
    amount: 1000.25,
    currency: 'EGP',
    paidAt: '2026-12-12T10:00:00Z',
    recordedBy: '9',
    method: 'demo-manual',
    reference: null,
    subscriptionId: null,
    planId: null,
    planName: null,
  };
  const summary = {
    totalAmount: 1000.55,
    paidAmount: 0.3,
    unpaidAmount: 1000.25,
    cancelledAmount: 99,
    recordCount: 30,
  };
  const page = (data: unknown[]) => ({ data, meta: { current_page: 1, last_page: 2, total: 30 } });
  beforeEach(async () => {
    items = [
      { ...unpaid },
      { ...unpaid, id: 'paid', amount: 0.3, status: 'paid', legacyPaid: true },
      { ...unpaid, id: 'cancelled', amount: 99, status: 'cancelled' },
      { ...unpaid, id: 'foreign', studentId: '2' },
    ];
    receipts = [payment];
    api = jasmine.createSpyObj<Api>('Api', ['get', 'post', 'patch']);
    api.get.and.callFake(async (path: string): Promise<any> => {
      if (path.startsWith('invoices/summary')) return { data: summary };
      if (path.startsWith('payments')) return page(receipts);
      if (path.startsWith('students')) return page([{ id: '1', fullName: 'Student One' }]);
      return page(items);
    });
    api.post.and.resolveTo({ data: payment });
    api.patch.and.resolveTo({ data: unpaid });
    await TestBed.configureTestingModule({
      imports: [StudentFees],
      providers: [provideRouter([]), { provide: Api, useValue: api }],
    }).compileComponents();
    session = TestBed.inject(SessionState);
    session.setUser({
      id: '1',
      fullName: 'Student',
      username: 'student',
      email: 's@test',
      role: 'student',
    });
    fixture = TestBed.createComponent(StudentFees);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });
  afterEach(() => fixture.destroy());
  async function manager(role: 'accounting' | 'admin' = 'accounting'): Promise<void> {
    fixture.destroy();
    session.setUser({ id: '9', fullName: 'Staff', email: 'a@test', role });
    fixture = TestBed.createComponent(StudentFees);
    component = fixture.componentInstance;
    await fixture.whenStable();
  }
  function validForm(): void {
    component.invoiceForm.setValue({
      studentId: '1',
      type: 'tuition',
      description: 'Library Fees',
      amount: 1500.25,
      dueDate: '2026-12-20',
    });
  }
  it('shows only invoices owned by the current student', () => {
    expect(component.studentInvoices().every((i) => i.studentId === '1')).toBeTrue();
    expect(component.studentInvoices()).toHaveSize(3);
  });
  it('loads invoices, complete summaries and real payment history through the API', () => {
    expect(api.get).toHaveBeenCalledWith('invoices?page=1');
    expect(api.get).toHaveBeenCalledWith('invoices/summary');
    expect(api.get).toHaveBeenCalledWith('payments?page=1');
  });
  it('uses complete server totals and excludes cancelled charges', () => {
    expect(component.totalAmount()).toBe(1000.55);
    expect(component.paidAmount()).toBe(0.3);
    expect(component.unpaidAmount()).toBe(1000.25);
  });
  it('filters by status and search on the server', async () => {
    component.statusFilter.set('unpaid');
    component.searchQuery.set('winter');
    await component.applyFilters();
    expect(api.get).toHaveBeenCalledWith('invoices?page=1&status=unpaid&search=winter');
  });
  it('allows accounting to manage invoices and uses minimal real student lookup', async () => {
    await manager();
    expect(component.canManageInvoices()).toBeTrue();
    expect(api.get).toHaveBeenCalledWith('students?page=1');
    expect(component.students()[0].id).toBe('1');
  });
  it('shows no payments owned by another student', async () => {
    receipts = [{ ...payment, studentId: '2' }];
    await component.applyHistoryFilters();
    expect(component.visiblePayments()).toEqual([]);
  });
  it('prevents students from recording payments', async () => {
    await component.markAsPaid('i1');
    expect(api.post).not.toHaveBeenCalled();
    expect(component.invoiceError()).toContain('not authorized');
  });
  it('records the real payment and prevents a repeated confirmation', async () => {
    await manager();
    api.post.and.callFake(async (): Promise<any> => {
      items = items.map((i) => (i.id === 'i1' ? { ...i, status: 'paid' } : i));
      return { data: payment };
    });
    await component.markAsPaid('i1');
    await component.markAsPaid('i1');
    expect(api.post).toHaveBeenCalledTimes(1);
    expect(api.post.calls.first().args[1]).toEqual({ method: 'demo-manual', reference: null });
    expect(component.visiblePayments()[0].recordedBy).toBe('9');
  });
  it('creates tuition invoices using one-digit Laravel student IDs', async () => {
    await manager();
    api.post.and.resolveTo({ data: unpaid });
    validForm();
    expect(component.invoiceForm.valid).toBeTrue();
    await component.addInvoice();
    expect(api.post.calls.mostRecent().args[1]).toEqual({
      studentId: '1',
      type: 'tuition',
      description: 'Library Fees',
      amount: '1500.25',
      dueDate: '2026-12-20',
    });
    expect(component.successMessage()).toContain('created successfully');
  });
  it('prevents students from creating invoices even with valid inputs', async () => {
    validForm();
    await component.addInvoice();
    expect(api.post).not.toHaveBeenCalled();
    expect(component.invoiceError()).toContain('not authorized');
  });
  it('rejects invalid invoice forms without mutating the ledger', async () => {
    await manager();
    validForm();
    component.invoiceForm.patchValue({ amount: -1 });
    await component.addInvoice();
    expect(component.invoiceForm.invalid).toBeTrue();
    expect(api.post).not.toHaveBeenCalled();
  });
  it('renders actual payment history without demo receipts', () => {
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Payment History');
    expect(fixture.nativeElement.textContent).toContain('p1');
    expect(fixture.nativeElement.textContent).not.toContain('PAY001');
  });
  it('renders cancelled invoices accurately and refuses to pay them', async () => {
    await manager();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Cancelled');
    await component.markAsPaid('cancelled');
    expect(api.post).not.toHaveBeenCalled();
    expect(component.invoiceError()).toContain('Only unpaid');
  });
  it('updates an unpaid invoice through Laravel', async () => {
    await manager('admin');
    component.beginEdit(unpaid);
    component.editForm.setValue({
      description: 'Updated tuition',
      amount: 20.25,
      dueDate: '2026-12-25',
    });
    items = [{ ...unpaid, description: 'Updated tuition', amount: 20.25 }];
    api.patch.and.resolveTo({ data: items[0] });
    await component.saveInvoice();
    expect(api.patch).toHaveBeenCalledWith('invoices/i1', {
      description: 'Updated tuition',
      amount: '20.25',
      dueDate: '2026-12-25',
    });
    expect(component.editInvoiceId()).toBeNull();
  });
  it('cancels unpaid invoices while retaining server history', async () => {
    await manager();
    items = [{ ...unpaid, status: 'cancelled' }];
    api.post.and.resolveTo({ data: items[0] });
    await component.cancelInvoice('i1');
    expect(api.post).toHaveBeenCalledWith('invoices/i1/cancel', {});
    expect(component.studentInvoices()[0].status).toBe('cancelled');
  });
  it('paginates invoice and payment lists independently', async () => {
    await component.changeInvoicePage(2);
    await component.changeHistoryPage(2);
    expect(api.get).toHaveBeenCalledWith('invoices?page=2');
    expect(api.get).toHaveBeenCalledWith('payments?page=2');
  });
  it('filters real history by dates and source', async () => {
    component.historyFrom = '2026-12-01';
    component.historyTo = '2026-12-12';
    component.historySource = 'meal-plan-wallet';
    await component.applyHistoryFilters();
    expect(api.get).toHaveBeenCalledWith(
      'payments?page=1&from=2026-12-01&to=2026-12-12&source=meal-plan-wallet',
    );
  });
  it('shows meal wallet receipts with a subscription reference and no invoice ID', async () => {
    receipts = [
      {
        ...payment,
        id: 'meal:1',
        source: 'meal-plan-wallet',
        invoiceId: null,
        method: 'wallet',
        recordedBy: null,
        subscriptionId: 'sub-1',
        planName: 'Weekly',
      },
    ];
    await component.applyHistoryFilters();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('sub-1');
    expect(fixture.nativeElement.textContent).toContain('Weekly');
  });
  it('exposes pending state and blocks duplicate financial submissions', async () => {
    await manager();
    let finish!: (value: unknown) => void;
    api.post.and.returnValue(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const pending = component.markAsPaid('i1');
    expect(component.busy()).toBeTrue();
    await component.markAsPaid('i1');
    expect(api.post).toHaveBeenCalledTimes(1);
    finish({ data: payment });
    await pending;
    expect(component.busy()).toBeFalse();
  });
  it('shows API errors without claiming a successful payment', async () => {
    await manager();
    api.post.and.rejectWith({ error: { message: 'Only unpaid invoices can be paid.' } });
    await component.markAsPaid('i1');
    expect(component.invoiceError()).toContain('Only unpaid');
    expect(component.successMessage()).toBe('');
    expect(component.busy()).toBeFalse();
  });
  it('keeps payment confirmation if only the data refresh fails', async () => {
    await manager();
    api.get.and.rejectWith(new Error('offline'));
    await component.markAsPaid('i1');
    expect(component.successMessage()).toContain('confirmed');
    expect(component.invoiceError()).toContain('was saved');
  });
  it('renders real empty states and recovers loading flags on API failure', async () => {
    items = [];
    receipts = [];
    await component.applyFilters();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('No invoices found');
    api.get.and.rejectWith(new Error('offline'));
    await component.applyFilters();
    expect(component.invoiceError()).toContain('offline');
    expect(component.loading()).toBeFalse();
    expect(component.historyLoading()).toBeFalse();
  });
  it('protects source-linked invoices from ordinary management controls', async () => {
    await manager();
    expect(component.canChange({ ...unpaid, protected: true })).toBeFalse();
    expect(component.canChange({ ...unpaid, status: 'paid' })).toBeFalse();
  });
  it('does not write financial operations to browser storage', async () => {
    await manager();
    const save = spyOn(localStorage, 'setItem');
    api.post.and.resolveTo({ data: unpaid });
    validForm();
    await component.addInvoice();
    expect(save).not.toHaveBeenCalled();
  });
  it('returns to a valid invoice page if a refreshed result has fewer pages', async () => {
    api.get.and.callFake(async (path: string): Promise<any> =>
      path.startsWith('invoices/summary')
        ? { data: summary }
        : {
            data: path.includes('page=2') ? [] : items,
            meta: { current_page: path.includes('page=2') ? 2 : 1, last_page: 1, total: 1 },
          },
    );
    await component.changeInvoicePage(2);
    expect(component.invoicePage).toBe(1);
  });
});
