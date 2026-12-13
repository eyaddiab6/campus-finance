import { TestBed } from '@angular/core/testing';
import { PayrollTable } from './payroll-table';

describe('PayrollTable presentation', () => {
  it('emits the original salary record and prevents duplicate payment while busy', () => {
    const fixture = TestBed.createComponent(PayrollTable);
    const record = { id: 'salary', employeeName: 'Synthetic Employee', employeeCode: 'DEMO', departmentName: 'Demo Department', month: '2026-12', baseSalary: 100, shiftAllowance: 0.1, deductions: 0, netSalary: 100.1, status: 'pending' };
    fixture.componentRef.setInput('records', [record]); fixture.detectChanges();
    const paid = spyOn(fixture.componentInstance.paid, 'emit');
    fixture.nativeElement.querySelector('button').click();
    expect(paid).toHaveBeenCalledOnceWith(jasmine.objectContaining({ id: 'salary', netSalary: 100.1 }));
    fixture.componentRef.setInput('busy', true); fixture.detectChanges();
    fixture.nativeElement.querySelector('button').click(); expect(paid.calls.count()).toBe(1);
    fixture.destroy();
  });
});
