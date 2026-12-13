import { TestBed } from '@angular/core/testing';
import { Invoices, validInvoiceDate } from './invoices';
import { Api } from './api';
import { SessionState } from './session-state';
import { Invoice } from '../models/campus.models';
import { PaymentRecord } from '../models/payment.models';

describe('Invoices Service', () => {
  let service: Invoices, api: jasmine.SpyObj<Api>, session: SessionState;
  const unpaid: Invoice = {
    id: 'i1',
    studentId: '1',
    type: 'tuition',
    description: 'Tuition',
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
    description: 'Tuition',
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
  let items: Invoice[], receipts: PaymentRecord[];
  const summary = {
    totalAmount: 5000.5,
    paidAmount: 4000.25,
    unpaidAmount: 1000.25,
    cancelledAmount: 99,
    recordCount: 30,
  };
  const page = (data: unknown[]) => ({ data, meta: { current_page: 1, last_page: 2, total: 30 } });
  beforeEach(() => {
    items = [
      { ...unpaid },
      { ...unpaid, id: 'paid', status: 'paid', legacyPaid: true },
      { ...unpaid, id: 'cancelled', status: 'cancelled' },
      { ...unpaid, id: 'foreign', studentId: '2' },
    ];
    receipts = [];
    api = jasmine.createSpyObj<Api>('Api', ['get', 'post', 'patch']);
    api.get.and.callFake(async (path: string): Promise<any> =>
      path.startsWith('invoices/summary')
        ? { data: summary }
        : path.startsWith('payments')
          ? page(receipts)
          : page(items),
    );
    api.post.and.resolveTo({ data: payment });
    api.patch.and.resolveTo({ data: unpaid });
    TestBed.configureTestingModule({ providers: [{ provide: Api, useValue: api }] });
    session = TestBed.inject(SessionState);
    session.setUser({ id: '9', role: 'accounting', fullName: 'Accounting', email: 'a@test' });
    service = TestBed.inject(Invoices);
    TestBed.tick();
  });
  it('starts without seeded invoices or fabricated payment receipts', () => {
    expect(service.invoices()).toEqual([]);
    expect(service.payments()).toEqual([]);
  });
  it('loads only the requested student scope and supports client ownership projection', async () => {
    await service.loadFromApi({ studentId: '1' });
    expect(api.get).toHaveBeenCalledWith('invoices?page=1&studentId=1');
    expect(service.getStudentInvoices('1').every((i) => i.studentId === '1')).toBeTrue();
    expect(service.getStudentInvoices('99')).toEqual([]);
  });
  it('uses complete server totals rather than reducing the current page', async () => {
    await service.loadFromApi();
    expect(service.summary()).toEqual(summary);
    expect(service.invoiceMeta().total).toBe(30);
    expect(api.get).toHaveBeenCalledWith('invoices/summary');
  });
  it('records payment through Laravel using a UUID and the server-derived receipt', async () => {
    await service.loadFromApi();
    const result = await service.markAsPaid('i1');
    expect(api.post).toHaveBeenCalledWith(
      'invoices/i1/payments',
      { method: 'demo-manual', reference: null },
      true,
      jasmine.objectContaining({ 'Idempotency-Key': jasmine.any(String) }),
    );
    expect(result.amount).toBe(1000.25);
    expect(result.recordedBy).toBe('9');
    expect(service.invoices()[0].status).toBe('paid');
    expect(api.post.calls.mostRecent().args[1]).not.toEqual(
      jasmine.objectContaining({ amount: jasmine.anything() }),
    );
  });
  it('prevents a repeated confirmed payment and keeps history sourced from the API', async () => {
    await service.loadFromApi();
    await service.markAsPaid('i1');
    await expectAsync(service.markAsPaid('i1')).toBeRejected();
    expect(api.post).toHaveBeenCalledTimes(1);
    expect(service.payments()).toEqual([]);
  });
  it('rejects missing, paid, cancelled and source-protected invoices without a mutation', async () => {
    items.push({ ...unpaid, id: 'linked', protected: true });
    await service.loadFromApi();
    for (const id of ['missing', 'paid', 'cancelled', 'linked'])
      await expectAsync(service.markAsPaid(id)).toBeRejected();
    expect(api.post).not.toHaveBeenCalled();
  });
  it('loads real invoice and meal wallet history instead of seeded legacy receipts', async () => {
    receipts = [
      payment,
      {
        ...payment,
        id: 'meal-plan-wallet:3',
        source: 'meal-plan-wallet',
        invoiceId: null,
        subscriptionId: 's1',
        planId: 'weekly',
        planName: 'Weekly',
        recordedBy: null,
        method: 'wallet',
      },
    ];
    await service.loadPayments({ from: '2026-12-01', source: 'meal-plan-wallet' });
    expect(service.payments()).toEqual(receipts);
    expect(service.getStudentPayments('99')).toEqual([]);
    expect(api.get).toHaveBeenCalledWith('payments?page=1&from=2026-12-01&source=meal-plan-wallet');
  });
  it('creates an unpaid invoice using the API without fabricating payment history', async () => {
    api.post.and.resolveTo({ data: unpaid });
    const result = await service.addInvoice('1', 'tuition', ' Tuition ', 1000.25, '2026-12-20');
    expect(result.status).toBe('unpaid');
    expect(service.payments()).toEqual([]);
    expect(api.post.calls.mostRecent().args[1]).toEqual({
      studentId: '1',
      type: 'tuition',
      description: 'Tuition',
      amount: '1000.25',
      dueDate: '2026-12-20',
    });
  });
  it('rejects non-finite, negative and excess precision invoice amounts', async () => {
    for (const amount of [-1, Infinity, NaN, 0.001])
      await expectAsync(
        service.addInvoice('1', 'tuition', 'Tuition', amount, '2026-12-20'),
      ).toBeRejected();
    expect(api.post).not.toHaveBeenCalled();
  });
  it('rejects impossible dates and accepts a real leap date without normalization', async () => {
    await expectAsync(
      service.addInvoice('1', 'tuition', 'Tuition', 100, '2026-02-30'),
    ).toBeRejected();
    expect(validInvoiceDate('2028-02-29')).toBeTrue();
    expect(validInvoiceDate('2026-02-29')).toBeFalse();
    expect(api.post).not.toHaveBeenCalled();
  });
  it('retains the same request key after an uncertain payment failure', async () => {
    await service.loadFromApi();
    api.post.and.rejectWith(new Error('response lost'));
    await service.markAsPaid('i1').catch(() => undefined);
    const key = api.post.calls.mostRecent().args[3]?.['Idempotency-Key'];
    api.post.and.resolveTo({ data: payment });
    await service.markAsPaid('i1');
    expect(api.post.calls.mostRecent().args[3]?.['Idempotency-Key']).toBe(key);
  });
  it('gives different invoices separate request keys', async () => {
    items.push({ ...unpaid, id: 'second' });
    await service.loadFromApi();
    api.post.and.rejectWith(new Error('offline'));
    await service.markAsPaid('i1').catch(() => undefined);
    const key = api.post.calls.mostRecent().args[3]?.['Idempotency-Key'];
    await service.markAsPaid('second').catch(() => undefined);
    expect(api.post.calls.mostRecent().args[3]?.['Idempotency-Key']).not.toBe(key);
  });
  it('passes pagination and filters to the server, excluding page from aggregate queries', async () => {
    await service.loadFromApi({
      page: 2,
      status: 'cancelled',
      type: 'tuition',
      search: 'Term & Fee',
    });
    expect(api.get).toHaveBeenCalledWith(
      'invoices?page=2&status=cancelled&type=tuition&search=Term+%26+Fee',
    );
    expect(api.get).toHaveBeenCalledWith(
      'invoices/summary?status=cancelled&type=tuition&search=Term+%26+Fee',
    );
  });
  it('updates and cancels unpaid invoices through API state transitions', async () => {
    await service.loadFromApi();
    api.patch.and.resolveTo({ data: { ...unpaid, description: 'Updated' } });
    await service.updateInvoice('i1', {
      description: 'Updated',
      amount: 1.25,
      dueDate: '2026-12-21',
    });
    expect(api.patch).toHaveBeenCalledWith('invoices/i1', {
      description: 'Updated',
      amount: '1.25',
      dueDate: '2026-12-21',
    });
    api.post.and.resolveTo({ data: { ...unpaid, status: 'cancelled' } });
    await service.cancelInvoice('i1');
    expect(api.post).toHaveBeenCalledWith('invoices/i1/cancel', {});
    expect(service.invoices()[0].status).toBe('cancelled');
  });
  it('clears financial state on account changes and ignores old in-flight responses', async () => {
    await service.loadFromApi();
    let finish!: (value: unknown) => void;
    api.get.and.callFake(async (path: string): Promise<any> =>
      path.startsWith('invoices/summary')
        ? { data: summary }
        : new Promise((resolve) => {
            finish = resolve;
          }),
    );
    const pending = service.loadFromApi();
    session.setUser({ id: '2', role: 'student', fullName: 'Other', email: 'other@test' });
    TestBed.tick();
    expect(service.invoices()).toEqual([]);
    finish(page(items));
    await pending;
    expect(service.invoices()).toEqual([]);
    expect(service.summary().totalAmount).toBe(0);
  });
});
