import { signal } from '@angular/core';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Payroll } from './payroll';
import { Api } from '../../core/services/api';
import { Auth } from '../../core/services/auth';
import { FinanceEmployee, SalaryRecord } from '../../core/models/finance.models';

describe('Payroll', () => {
  let component: Payroll;
  let fixture: ComponentFixture<Payroll>;
  let api: jasmine.SpyObj<Api>;
  const employee: FinanceEmployee = {
    id: 'e1',
    code: 'EMP01',
    fullName: 'Ali Employee',
    baseSalary: 1000.1,
    departmentId: 'd1',
    departmentName: 'Science',
    active: true,
    archived: false,
  };
  const salary: SalaryRecord = {
    id: 'p1',
    employeeId: 'e1',
    employeeName: 'Original Name',
    employeeCode: 'EMP01',
    departmentId: 'd1',
    departmentName: 'Science',
    month: '2026-11',
    baseSalary: 900,
    shiftAllowance: 100,
    deductions: 10,
    netSalary: 990,
    status: 'pending',
    paidAt: null,
    paidBy: null,
  };
  let employees: FinanceEmployee[];
  let records: SalaryRecord[];
  let role: ReturnType<typeof signal<string>>;
  const page = (data: unknown[], total = data.length, last = 1) => ({
    data,
    meta: { current_page: 1, last_page: last, total },
  });
  beforeEach(async () => {
    employees = [{ ...employee }];
    records = [];
    role = signal('accounting');
    api = jasmine.createSpyObj<Api>('Api', ['get', 'post', 'put', 'delete']);
    api.get.and.callFake(async (path: string): Promise<any> => {
      if (path.startsWith('departments'))
        return page([{ id: 'd1', code: 'SCIENCE', name: 'Science', active: true }]);
      if (path.startsWith('employees')) return page(employees, 28, 2);
      if (path.startsWith('payroll/summary'))
        return {
          data: { totalPayroll: 12300, pendingPayroll: 6100, paidPayroll: 6200, recordCount: 26 },
        };
      return page(records, 26, 2);
    });
    api.post.and.resolveTo({ data: salary });
    api.put.and.resolveTo({ data: employee });
    api.delete.and.resolveTo(undefined);
    await TestBed.configureTestingModule({
      imports: [Payroll],
      providers: [
        { provide: Api, useValue: api },
        { provide: Auth, useValue: { currentUser: () => ({ id: '2', role: role() }) } },
      ],
    }).compileComponents();
    fixture = TestBed.createComponent(Payroll);
    component = fixture.componentInstance;
    await fixture.whenStable();
    component.selectedMonth = component.filterMonth = '2026-11';
  });
  afterEach(() => fixture.destroy());

  it('creates the page and loads actual API employees', () => {
    expect(component).toBeTruthy();
    expect(component.employees).toEqual([employee]);
    expect(component.selectedEmployee?.id).toBe('e1');
    expect(api.get).toHaveBeenCalledWith('employees?page=1');
  });
  it('applies employee name/code searches on the server', async () => {
    component.searchText = 'EMP01';
    await component.applyFilters();
    expect(api.get).toHaveBeenCalledWith('employees?page=1&search=EMP01');
    expect(api.get).toHaveBeenCalledWith('payroll-records?page=1&month=2026-11&search=EMP01');
  });
  it('updates an employee through the API and refreshes salary', async () => {
    employees = [{ ...employee, baseSalary: 6500 }];
    component.newBaseSalary = 6500;
    await component.updateBaseSalary();
    expect(api.put).toHaveBeenCalledWith('employees/e1', {
      fullName: employee.fullName,
      departmentId: 'd1',
      baseSalary: '6500',
    });
    expect(component.selectedEmployee?.baseSalary).toBe(6500);
    expect(component.message).toContain('updated successfully');
  });
  it('rejects an invalid base salary', async () => {
    component.newBaseSalary = -100;
    await component.updateBaseSalary();
    expect(component.errorMessage).toBe('Please enter a valid base salary greater than zero.');
    expect(api.put).not.toHaveBeenCalled();
  });
  it('generates payroll with decimal strings and displays the server calculation', async () => {
    records = [salary];
    component.allowance = 100;
    component.deductions = 10;
    await component.generatePayroll();
    expect(api.post).toHaveBeenCalledWith(
      'payroll-records',
      { employeeId: 'e1', month: '2026-11', shiftAllowance: '100', deductions: '10' },
      true,
      jasmine.objectContaining({ 'Idempotency-Key': jasmine.any(String) }),
    );
    expect(component.records[0].netSalary).toBe(990);
    expect(component.records[0].status).toBe('pending');
    expect(component.message).toBe('Payroll generated successfully.');
  });
  it('rejects negative allowances', async () => {
    component.allowance = -100;
    await component.generatePayroll();
    expect(component.errorMessage).toContain('non-negative numbers');
    expect(api.post).not.toHaveBeenCalled();
  });
  it('rejects deductions above the estimated gross salary', async () => {
    component.deductions = 1001;
    await component.generatePayroll();
    expect(component.errorMessage).toBe('Deductions cannot exceed the employee total salary.');
    expect(api.post).not.toHaveBeenCalled();
  });
  it('shows duplicate payroll conflicts without creating a browser record', async () => {
    api.post.and.rejectWith({
      error: { message: 'Payroll for this employee and month already exists.' },
    });
    await component.generatePayroll();
    expect(component.records).toEqual([]);
    expect(component.errorMessage).toContain('already exists');
    expect(component.busy).toBeFalse();
  });
  it('marks a salary as paid through Laravel and refreshes its status', async () => {
    records = [{ ...salary, status: 'paid' }];
    await component.markAsPaid(salary);
    expect(api.post).toHaveBeenCalledWith('payroll-records/p1/pay', {});
    expect(component.records[0].status).toBe('paid');
    expect(component.message).toBe('Payroll marked as paid.');
  });
  it('uses whole-filter server totals rather than the visible page', () => {
    expect(component.totalPayroll).toBe(12300);
    expect(component.pendingPayroll).toBe(6100);
    expect(component.paidPayroll).toBe(6200);
    expect(component.records.length).toBe(0);
    expect(component.employeeCount).toBe(28);
  });
  it('returns the employee name with an unknown fallback', () => {
    expect(component.getEmployeeName('e1')).toBe(employee.fullName);
    expect(component.getEmployeeName('INVALID')).toBe('Unknown employee');
  });
  it('keeps historical names and base salaries from payroll snapshots', async () => {
    records = [salary];
    await component.applyFilters();
    fixture.detectChanges();
    expect(component.getEmployeeName('e1')).toBe('Original Name');
    expect(fixture.nativeElement.textContent).toContain('900.00');
  });
  it('never persists generated financial operations in localStorage', async () => {
    const save = spyOn(localStorage, 'setItem');
    await component.generatePayroll();
    expect(save).not.toHaveBeenCalled();
  });
  it('creates and archives employee records', async () => {
    component.newEmployeeCode = 'EMP02';
    component.newEmployeeName = 'New Staff';
    component.newEmployeeSalary = 1500;
    await component.createEmployee();
    expect(api.post).toHaveBeenCalledWith('employees', {
      code: 'EMP02',
      fullName: 'New Staff',
      departmentId: 'd1',
      baseSalary: '1500',
    });
    await component.archiveEmployee();
    expect(api.delete).toHaveBeenCalledWith('employees/e1');
  });
  it('rejects amounts with excess decimal places', async () => {
    component.allowance = 0.001;
    await component.generatePayroll();
    expect(component.errorMessage).toContain('two decimal places');
    expect(api.post).not.toHaveBeenCalled();
  });
  it('prevents duplicate submissions and exposes a pending state', async () => {
    let finish!: (value: unknown) => void;
    api.post.and.returnValue(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const first = component.generatePayroll();
    expect(component.busy).toBeTrue();
    await component.generatePayroll();
    expect(api.post).toHaveBeenCalledTimes(1);
    finish({ data: salary });
    await first;
    expect(component.busy).toBeFalse();
  });
  it('paginates employees and payroll independently', async () => {
    await component.changeEmployeePage(2);
    await component.changeRecordsPage(2);
    expect(api.get).toHaveBeenCalledWith('employees?page=2');
    expect(api.get).toHaveBeenCalledWith('payroll-records?page=2&month=2026-11');
  });
  it('shows errors from salary payment without altering a pending record', async () => {
    records = [salary];
    await component.applyFilters();
    api.post.and.rejectWith({
      error: { message: 'Insufficient department funds to pay this salary.' },
    });
    await component.markAsPaid(salary);
    expect(component.records[0].status).toBe('pending');
    expect(component.errorMessage).toContain('Insufficient');
  });
  it('retains success feedback if only the subsequent refresh fails', async () => {
    api.get.and.rejectWith(new Error('offline'));
    await component.generatePayroll();
    expect(component.message).toBe('Payroll generated successfully.');
    expect(component.errorMessage).toContain('Saved successfully');
  });
  it('downloads the complete server report and handles missing report months', async () => {
    const blob = spyOn(URL, 'createObjectURL').and.returnValue('blob:report');
    spyOn(URL, 'revokeObjectURL');
    spyOn(HTMLAnchorElement.prototype, 'click');
    await component.downloadMonthlyReport();
    expect(api.get).toHaveBeenCalledWith('payroll/report?month=2026-11');
    expect(blob).toHaveBeenCalled();
    component.filterMonth = '';
    await component.downloadMonthlyReport();
    expect(component.errorMessage).toContain('select a month');
  });
  it('hides financial controls from students and does not submit', async () => {
    role.set('student');
    fixture.detectChanges();
    await component.generatePayroll();
    expect(api.post).not.toHaveBeenCalled();
    expect(fixture.nativeElement.querySelector('fieldset')).toBeNull();
    expect(fixture.nativeElement.textContent).toContain('accounting or admin');
  });
});
