import { ChangeDetectorRef, Component, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { PayrollTable } from './payroll-table';
import { FormsModule } from '@angular/forms';
import { Auth } from '../../core/services/auth';
import {
  Department,
  FinanceEmployee,
  PayrollSummary,
  SalaryRecord,
} from '../../core/models/finance.models';
import {
  FinanceService,
  downloadFinanceReport,
  financeAmount,
  financeError,
} from '../../core/services/finance.service';

@Component({
  selector: 'app-payroll',
  imports: [PayrollTable, CommonModule, FormsModule],
  templateUrl: './payroll.html',
  styleUrl: './payroll.scss',
})
export class Payroll {
  private readonly finance = inject(FinanceService);
  private readonly auth = inject(Auth);
  private readonly changeDetector = inject(ChangeDetectorRef);
  employees: FinanceEmployee[] = [];
  departments: Department[] = [];
  records: SalaryRecord[] = [];
  summary: PayrollSummary = { totalPayroll: 0, paidPayroll: 0, pendingPayroll: 0, recordCount: 0 };
  selectedEmployeeId = '';
  selectedMonth = new Date().toISOString().slice(0, 7);
  filterMonth = this.selectedMonth;
  allowance = 0;
  deductions = 0;
  newBaseSalary = 0;
  employeeName = '';
  employeeDepartmentId = '';
  newEmployeeCode = '';
  newEmployeeName = '';
  newEmployeeDepartmentId = '';
  newEmployeeSalary = 0;
  searchText = '';
  message = '';
  errorMessage = '';
  loading = false;
  busy = false;
  employeePage = 1;
  employeeLastPage = 1;
  employeeCount = 0;
  recordsPage = 1;
  recordsLastPage = 1;

  constructor() {
    void this.loadInitial();
  }
  get canManage(): boolean {
    return ['accounting', 'admin'].includes(this.auth.currentUser()?.role ?? '');
  }
  get selectedEmployee(): FinanceEmployee | undefined {
    return this.employees.find((e) => e.id === this.selectedEmployeeId);
  }
  get filteredEmployees(): FinanceEmployee[] {
    return this.employees;
  }
  get filteredRecords(): SalaryRecord[] {
    return this.records;
  }
  get totalPayroll(): number {
    return this.summary.totalPayroll;
  }
  get pendingPayroll(): number {
    return this.summary.pendingPayroll;
  }
  get paidPayroll(): number {
    return this.summary.paidPayroll;
  }
  get activeDepartments(): Department[] {
    return this.departments.filter((d) => d.active);
  }
  get estimatedSalary(): number {
    try {
      const cents = (value: number) => {
        const [whole, fraction = ''] = financeAmount(value, false).split('.');
        return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
      };
      return (
        (cents(this.selectedEmployee?.baseSalary ?? 0) +
          cents(this.allowance) -
          cents(this.deductions)) /
        100
      );
    } catch {
      return 0;
    }
  }
  selectEmployee(employee: FinanceEmployee): void {
    this.selectedEmployeeId = employee.id;
    this.employeeName = employee.fullName;
    this.employeeDepartmentId = employee.departmentId;
    this.newBaseSalary = employee.baseSalary;
  }
  async createEmployee(): Promise<void> {
    if (
      !this.newEmployeeCode.trim() ||
      !this.newEmployeeName.trim() ||
      !this.newEmployeeDepartmentId
    ) {
      this.errorMessage = 'Enter an employee code, name, and department.';
      return;
    }
    await this.perform(async () => {
      await this.finance.createEmployee({
        code: this.newEmployeeCode.trim(),
        fullName: this.newEmployeeName.trim(),
        departmentId: this.newEmployeeDepartmentId,
        baseSalary: financeAmount(this.newEmployeeSalary),
      });
      this.newEmployeeCode = this.newEmployeeName = '';
      this.newEmployeeSalary = 0;
    }, 'Employee created successfully.');
  }
  async updateBaseSalary(): Promise<void> {
    if (!this.selectedEmployee) {
      this.errorMessage = 'Please select an employee first.';
      return;
    }
    if (!Number.isFinite(this.newBaseSalary) || this.newBaseSalary <= 0) {
      this.errorMessage = 'Please enter a valid base salary greater than zero.';
      return;
    }
    await this.perform(
      () =>
        this.finance.updateEmployee(this.selectedEmployeeId, {
          fullName: this.employeeName.trim(),
          departmentId: this.employeeDepartmentId,
          baseSalary: financeAmount(this.newBaseSalary),
        }),
      'Employee and base salary updated successfully.',
    );
  }
  async archiveEmployee(): Promise<void> {
    if (!this.selectedEmployee) return;
    await this.perform(
      () => this.finance.archiveEmployee(this.selectedEmployeeId),
      'Employee archived; salary history retained.',
    );
  }
  async generatePayroll(): Promise<void> {
    if (!this.selectedEmployee) {
      this.errorMessage = 'Please select an employee.';
      return;
    }
    if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(this.selectedMonth)) {
      this.errorMessage = 'Please select a payroll month.';
      return;
    }
    if (
      !Number.isFinite(this.allowance) ||
      !Number.isFinite(this.deductions) ||
      this.allowance < 0 ||
      this.deductions < 0
    ) {
      this.errorMessage = 'Allowances and deductions must be valid non-negative numbers.';
      return;
    }
    if (this.estimatedSalary < 0) {
      this.errorMessage = 'Deductions cannot exceed the employee total salary.';
      return;
    }
    await this.perform(async () => {
      await this.finance.generatePayroll({
        employeeId: this.selectedEmployeeId,
        month: this.selectedMonth,
        shiftAllowance: financeAmount(this.allowance, false),
        deductions: financeAmount(this.deductions, false),
      });
      this.allowance = this.deductions = 0;
      this.filterMonth = this.selectedMonth;
      this.recordsPage = 1;
    }, 'Payroll generated successfully.');
  }
  async markAsPaid(record: SalaryRecord): Promise<void> {
    if (record.status !== 'paid')
      await this.perform(() => this.finance.payPayroll(record.id), 'Payroll marked as paid.');
  }
  getEmployeeName(employeeId: string): string {
    return (
      this.records.find((r) => r.employeeId === employeeId)?.employeeName ??
      this.employees.find((e) => e.id === employeeId)?.fullName ??
      'Unknown employee'
    );
  }
  async downloadMonthlyReport(): Promise<void> {
    if (!this.filterMonth) {
      this.errorMessage = 'Please select a month for the report.';
      return;
    }
    await this.perform(
      async () => {
        downloadFinanceReport(
          await this.finance.payrollReport(this.filterMonth, this.searchText),
          `payroll-report-${this.filterMonth}.json`,
        );
      },
      'Monthly JSON report downloaded.',
      false,
    );
  }
  async applyFilters(): Promise<void> {
    if (this.loading || this.busy) return;
    this.employeePage = this.recordsPage = 1;
    await this.load(() => this.refresh());
  }
  async changeEmployeePage(page: number): Promise<void> {
    if (this.loading || this.busy || page < 1 || page > this.employeeLastPage) return;
    this.employeePage = page;
    await this.load(() => this.loadEmployees());
  }
  async changeRecordsPage(page: number): Promise<void> {
    if (this.loading || this.busy || page < 1 || page > this.recordsLastPage) return;
    this.recordsPage = page;
    await this.load(() => this.loadPayroll());
  }
  private async loadInitial(): Promise<void> {
    await this.load(async () => {
      const results = await Promise.allSettled([
        this.finance.departments().then((departments) => {
          this.departments = departments;
          this.newEmployeeDepartmentId = this.activeDepartments[0]?.id ?? '';
        }),
        this.refresh(),
      ]);
      const failed = results.find((r) => r.status === 'rejected');
      if (failed?.status === 'rejected') throw failed.reason;
    });
  }
  private async loadEmployees(): Promise<void> {
    const page = await this.finance.employees(this.employeePage, this.searchText);
    this.employees = page.data;
    this.employeeLastPage = page.meta.last_page;
    this.employeeCount = page.meta.total;
    const selected = this.selectedEmployee ?? this.employees[0];
    if (selected) this.selectEmployee(selected);
    else this.selectedEmployeeId = '';
  }
  private async loadPayroll(): Promise<void> {
    const [page, summary] = await Promise.all([
      this.finance.payroll(this.recordsPage, this.filterMonth, this.searchText),
      this.finance.payrollSummary(this.filterMonth, this.searchText),
    ]);
    this.records = page.data;
    this.recordsLastPage = page.meta.last_page;
    this.summary = summary;
  }
  private async refresh(): Promise<void> {
    const results = await Promise.allSettled([this.loadEmployees(), this.loadPayroll()]);
    const failed = results.find((r) => r.status === 'rejected');
    if (failed?.status === 'rejected') throw failed.reason;
  }
  private async load(action: () => Promise<void>): Promise<void> {
    if (this.loading || this.busy) return;
    if (!this.canManage) {
      this.errorMessage = 'Payroll access requires accounting or admin.';
      return;
    }
    this.loading = true;
    this.errorMessage = '';
    try {
      await action();
    } catch (error) {
      this.errorMessage = financeError(error);
    } finally {
      this.loading = false;
      this.changeDetector.markForCheck();
    }
  }
  private async perform(
    action: () => Promise<unknown>,
    success: string,
    refresh = true,
  ): Promise<void> {
    if (this.busy || this.loading || !this.canManage) return;
    this.busy = true;
    this.errorMessage = this.message = '';
    try {
      await action();
      this.message = success;
      if (refresh) {
        try {
          await this.refresh();
        } catch {
          this.errorMessage =
            'Saved successfully, but the latest data could not be refreshed. Please reload.';
        }
      }
    } catch (error) {
      this.errorMessage = financeError(error);
    } finally {
      this.busy = false;
      this.changeDetector.markForCheck();
    }
  }
}
