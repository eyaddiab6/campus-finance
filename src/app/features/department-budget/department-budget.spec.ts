import { signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { DepartmentBudget } from './department-budget';
import { Api } from '../../core/services/api';
import { Auth } from '../../core/services/auth';
import { BudgetRecord } from '../../core/models/finance.models';

describe('DepartmentBudget', () => {
  let component: DepartmentBudget;
  let fixture: ComponentFixture<DepartmentBudget>;
  let api: jasmine.SpyObj<Api>;
  let records: BudgetRecord[];
  let role: ReturnType<typeof signal<string>>;
  const month = new Date().toISOString().slice(0, 7);
  const record: BudgetRecord = {
    id: 'f1',
    departmentId: 'd1',
    kind: 'income',
    type: 'income',
    category: 'Donations',
    amount: 1000,
    date: `${month}-01`,
    description: 'Donation',
    source: 'manual',
    status: 'posted',
    readOnly: false,
  };
  const summary = {
    totalIncome: 33500,
    totalExpenses: 6950,
    remainingBalance: 26550,
    incomeCount: 2,
    expenseCount: 3,
    expensesByCategory: { Equipment: 4200, Maintenance: 1800, Supplies: 950 },
  };
  const page = (data: unknown[]) => ({ data, meta: { current_page: 1, last_page: 2, total: 28 } });
  beforeEach(async () => {
    role = signal('accounting');
    records = [record];
    api = jasmine.createSpyObj<Api>('Api', ['get', 'post', 'put', 'delete']);
    api.get.and.callFake(async (path: string): Promise<any> => {
      if (path === 'departments?page=1')
        return {
          data: [{ id: 'd1', code: 'SCIENCE', name: 'Science', active: true }],
          meta: { current_page: 1, last_page: 1, total: 1 },
        };
      if (path.includes('/summary')) return { data: summary };
      if (path.includes('/report')) return { data: { records: [record], summary } };
      return page(records);
    });
    api.post.and.resolveTo({ data: record });
    api.delete.and.resolveTo(undefined);
    api.put.and.resolveTo({ data: { id: 'd1', code: 'SCIENCE', name: 'New Name', active: true } });
    await TestBed.configureTestingModule({
      imports: [DepartmentBudget],
      providers: [
        { provide: Api, useValue: api },
        { provide: Auth, useValue: { currentUser: () => ({ id: '2', role: role() }) } },
      ],
    }).compileComponents();
    fixture = TestBed.createComponent(DepartmentBudget);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });
  afterEach(() => fixture.destroy());
  it('does not recreate charts when a pending refresh finishes after navigation away', async () => {
    let finish!: (value: unknown) => void;
    api.get.and.callFake(async (path: string): Promise<any> => {
      if (path.includes('/records'))
        return new Promise((resolve) => {
          finish = resolve;
        });
      return { data: summary };
    });
    const pending = component.changeMonth();
    const context = spyOn(HTMLCanvasElement.prototype, 'getContext').and.callThrough();
    fixture.destroy();
    finish(page(records));
    await pending;
    expect(context).not.toHaveBeenCalled();
  });
  function validInput(): void {
    component.category = 'Donations';
    component.amount = 1000;
    component.description = 'Donation';
    component.recordType = 'income';
  }
  it('creates the component with API records and no sample data', () => {
    expect(component).toBeTruthy();
    expect(component.records).toEqual([record]);
    expect(api.get).toHaveBeenCalledWith('departments?page=1');
  });
  it('uses the server income total across all matching pages', () => {
    expect(component.totalIncome).toBe(33500);
    expect(component.records.length).toBe(1);
  });
  it('uses the server expense total', () => expect(component.totalExpenses).toBe(6950));
  it('uses the server period net balance', () => expect(component.remainingBalance).toBe(26550));
  it('uses the server counts across the whole period', () => {
    expect(component.incomeCount).toBe(2);
    expect(component.expenseCount).toBe(3);
  });
  it('adds an income through the API and refreshes', async () => {
    validInput();
    await component.addRecord();
    expect(api.post).toHaveBeenCalledWith(
      'departments/d1/records',
      jasmine.objectContaining({ kind: 'income', amount: '1000', category: 'Donations' }),
      true,
      jasmine.objectContaining({ 'Idempotency-Key': jasmine.any(String) }),
    );
    expect(component.message).toBe('Financial record added successfully.');
    expect(component.category).toBe('');
  });
  it('adds an expense through the shared API', async () => {
    validInput();
    component.recordType = 'expense';
    await component.addRecord();
    expect(api.post.calls.mostRecent().args[1]).toEqual(
      jasmine.objectContaining({ kind: 'expense', amount: '1000' }),
    );
  });
  it('supports explicit budget allocations', async () => {
    validInput();
    component.recordType = 'allocation';
    await component.addRecord();
    expect(api.post.calls.mostRecent().args[1]).toEqual(
      jasmine.objectContaining({ kind: 'allocation' }),
    );
  });
  it('rejects missing categories', async () => {
    validInput();
    component.category = '';
    await component.addRecord();
    expect(component.errorMessage).toBe('Please enter a category.');
    expect(api.post).not.toHaveBeenCalled();
  });
  it('rejects invalid amounts', async () => {
    validInput();
    component.amount = -100;
    await component.addRecord();
    expect(component.errorMessage).toBe('Please enter an amount greater than zero.');
    expect(api.post).not.toHaveBeenCalled();
  });
  it('rejects a missing date', async () => {
    validInput();
    component.date = '';
    await component.addRecord();
    expect(component.errorMessage).toBe('Please select a date.');
    expect(api.post).not.toHaveBeenCalled();
  });
  it('rejects a missing description', async () => {
    validInput();
    component.description = '';
    await component.addRecord();
    expect(component.errorMessage).toBe('Please enter a description.');
    expect(api.post).not.toHaveBeenCalled();
  });
  it('voids a manual financial record instead of deleting its history', async () => {
    records = [];
    await component.deleteRecord('f1');
    expect(api.delete).toHaveBeenCalledWith('departments/d1/records/f1');
    expect(component.records).toEqual([]);
    expect(component.message).toContain('history retained');
  });
  it('never writes department finances to localStorage', async () => {
    const save = spyOn(localStorage, 'setItem');
    validInput();
    await component.addRecord();
    expect(save).not.toHaveBeenCalled();
  });
  it('applies month filters on the server and resets pagination', async () => {
    component.selectedMonth = '2026-10';
    component.page = 2;
    await component.changeMonth();
    expect(component.page).toBe(1);
    expect(api.get).toHaveBeenCalledWith(
      'departments/d1/records?page=1&month=2026-10&includeVoided=0',
    );
    expect(api.get).toHaveBeenCalledWith('departments/d1/summary?month=2026-10');
  });
  it('protects cafeteria sales and payroll source records from manual voiding', async () => {
    records = [{ ...record, readOnly: true, source: 'cafeteria-sale' }];
    await component.changeMonth();
    await component.deleteRecord('f1');
    expect(api.delete).not.toHaveBeenCalled();
  });
  it('shows insufficient funds and validation errors without inventing a financial record', async () => {
    validInput();
    api.post.and.rejectWith({ error: { errors: { amount: ['Insufficient department funds.'] } } });
    await component.addRecord();
    expect(component.errorMessage).toBe('Insufficient department funds.');
    expect(component.records).toEqual([record]);
    expect(component.busy).toBeFalse();
  });
  it('prevents repeated submissions while a request is pending', async () => {
    validInput();
    let finish!: (value: unknown) => void;
    api.post.and.returnValue(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const pending = component.addRecord();
    expect(component.busy).toBeTrue();
    await component.addRecord();
    expect(api.post).toHaveBeenCalledTimes(1);
    finish({ data: record });
    await pending;
    expect(component.busy).toBeFalse();
  });
  it('paginates and can include voided history', async () => {
    await component.changePage(2);
    expect(api.get).toHaveBeenCalledWith(
      `departments/d1/records?page=2&month=${month}&includeVoided=0`,
    );
    component.includeVoided = true;
    await component.changeMonth();
    expect(api.get).toHaveBeenCalledWith(
      `departments/d1/records?page=1&month=${month}&includeVoided=1`,
    );
  });
  it('updates a department name through Laravel', async () => {
    component.editedDepartmentName = 'New Name';
    await component.updateDepartment();
    expect(api.put).toHaveBeenCalledWith('departments/d1', { name: 'New Name', active: true });
    expect(component.selectedDepartment?.name).toBe('New Name');
  });
  it('downloads the complete report from Laravel', async () => {
    const blob = spyOn(URL, 'createObjectURL').and.returnValue('blob:report');
    spyOn(URL, 'revokeObjectURL');
    spyOn(HTMLAnchorElement.prototype, 'click');
    await component.downloadReport();
    expect(api.get).toHaveBeenCalledWith(`departments/d1/report?month=${month}`);
    expect(blob).toHaveBeenCalled();
  });
  it('preserves the success result when only refreshing fails', async () => {
    validInput();
    api.get.and.rejectWith(new Error('offline'));
    await component.addRecord();
    expect(component.message).toBe('Financial record added successfully.');
    expect(component.errorMessage).toContain('Saved successfully');
  });
  it('hides financial controls from students', async () => {
    role.set('student');
    fixture.detectChanges();
    validInput();
    await component.addRecord();
    expect(api.post).not.toHaveBeenCalled();
    expect(fixture.nativeElement.querySelector('fieldset')).toBeNull();
  });
});
