import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Api } from './api';
import { Auth } from './auth';
import { FinanceService, financeAmount } from './finance.service';

describe('FinanceService', () => {
  let api: jasmine.SpyObj<Api>;
  let service: FinanceService;
  const user = signal({ id: '2', role: 'accounting' });
  const salary = { employeeId: 'e1', month: '2026-12', shiftAllowance: '0.20', deductions: '0.10' };
  const record = {
    kind: 'allocation' as const,
    category: 'Funding',
    amount: '100.25',
    date: '2026-12-12',
    description: 'Funding',
  };
  beforeEach(() => {
    user.set({ id: '2', role: 'accounting' });
    api = jasmine.createSpyObj<Api>('Api', ['get', 'post', 'put', 'delete']);
    api.post.and.resolveTo({ data: { id: 'record' } });
    TestBed.configureTestingModule({
      providers: [
        { provide: Api, useValue: api },
        { provide: Auth, useValue: { currentUser: user } },
      ],
    });
    service = TestBed.inject(FinanceService);
  });
  it('sends a UUID header for payroll generation', async () => {
    await service.generatePayroll(salary);
    const args = api.post.calls.mostRecent().args;
    expect(args.slice(0, 3)).toEqual(['payroll-records', salary, true]);
    expect(args[3]?.['Idempotency-Key']).toMatch(
      /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i,
    );
  });
  it('reuses the same key after an uncertain network failure', async () => {
    api.post.and.rejectWith(new Error('connection lost'));
    await service.generatePayroll(salary).catch(() => undefined);
    const key = api.post.calls.mostRecent().args[3]?.['Idempotency-Key'];
    api.post.and.resolveTo({ data: { id: 'record' } });
    await service.generatePayroll(salary);
    expect(api.post.calls.mostRecent().args[3]?.['Idempotency-Key']).toBe(key);
  });
  it('separates request keys for changed amounts, departments and users', async () => {
    api.post.and.rejectWith(new Error('offline'));
    const attempt = async (department: string, input = record) => {
      await service.addRecord(department, input).catch(() => undefined);
      return api.post.calls.mostRecent().args[3]?.['Idempotency-Key'];
    };
    const first = await attempt('d1');
    expect(await attempt('d1', { ...record, amount: '100.26' })).not.toBe(first);
    expect(await attempt('d2')).not.toBe(first);
    user.set({ id: '3', role: 'admin' });
    expect(await attempt('d1')).not.toBe(first);
  });
  it('uses a new key for an intentional new entry after success', async () => {
    await service.addRecord('d1', record);
    const key = api.post.calls.mostRecent().args[3]?.['Idempotency-Key'];
    await service.addRecord('d1', record);
    expect(api.post.calls.mostRecent().args[3]?.['Idempotency-Key']).not.toBe(key);
  });
  it('loads all department pages without treating page one as the whole catalog', async () => {
    api.get.and.callFake(async (path: string): Promise<any> =>
      path.endsWith('=1')
        ? { data: [{ id: 'd1' }], meta: { current_page: 1, last_page: 2 } }
        : { data: [{ id: 'd2' }], meta: { current_page: 2, last_page: 2 } },
    );
    expect((await service.departments()).map((d) => d.id)).toEqual(['d1', 'd2']);
    expect(api.get).toHaveBeenCalledWith('departments?page=2');
  });
  it('encodes filters and serializes boolean query flags as Laravel accepts them', async () => {
    api.get.and.resolveTo({ data: [], meta: { current_page: 2, last_page: 2, total: 0 } });
    await service.employees(2, 'A & B');
    await service.records('d/1', 2, '2026-12', true);
    expect(api.get).toHaveBeenCalledWith('employees?page=2&search=A+%26+B');
    expect(api.get).toHaveBeenCalledWith(
      'departments/d%2F1/records?page=2&month=2026-12&includeVoided=1',
    );
  });
  it('uses a payment state transition rather than adding a manual expense', async () => {
    await service.payPayroll('p1');
    expect(api.post).toHaveBeenCalledOnceWith('payroll-records/p1/pay', {});
  });
  it('rejects imprecise, negative, scientific and oversized amount input without rounding', () => {
    for (const amount of [0.001, -1, NaN, Infinity, 0, 100000000])
      expect(() => financeAmount(amount)).toThrow();
    expect(financeAmount(0, false)).toBe('0');
    expect(financeAmount(0.3)).toBe('0.3');
    expect(financeAmount(1000.25)).toBe('1000.25');
  });
});
