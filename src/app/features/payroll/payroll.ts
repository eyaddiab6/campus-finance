import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Employee, PayrollRecord } from '../../core/models/campus.models';
import {
  FinanceApiService,
  ApiEmployee,
  ApiPayrollRecord
} from '../../core/services/finance-api.service';

interface PayrollEntry extends PayrollRecord {
  status: 'pending' | 'paid';
}

@Component({
  selector: 'app-payroll',
  imports: [CommonModule, FormsModule],
  templateUrl: './payroll.html',
  styleUrl: './payroll.scss',
})
export class Payroll implements OnInit {
  employees: Employee[] = [];
  records: PayrollEntry[] = [];

  selectedEmployeeId = '';
  selectedMonth = new Date().toISOString().slice(0, 7);
  allowance = 0;
  deductions = 0;
  newBaseSalary = 0;

  searchText = '';
  filterMonth = new Date().toISOString().slice(0, 7);
  message = '';
  errorMessage = '';
  loading = false;

  constructor(private financeApi: FinanceApiService) {}

  ngOnInit(): void {
    this.loadData();
  }

  private loadData(): void {
    this.loading = true;
    this.errorMessage = '';

    this.financeApi.getEmployees().subscribe({
      next: (data: ApiEmployee[]) => {
        this.employees = data.map(employee => ({
          id: String(employee.id),
          fullName: employee.full_name,
          baseSalary: Number(employee.base_salary)
        }));

        if (this.employees.length > 0) {
          const selected = this.employees.find(
            employee => employee.id === this.selectedEmployeeId
          ) ?? this.employees[0];

          this.selectedEmployeeId = selected.id;
          this.newBaseSalary = selected.baseSalary;
        }

        this.loadPayrollRecords();
      },
      error: error => {
        this.loading = false;
        this.errorMessage =
          error.error?.message ?? 'Could not load employees from the server.';
      }
    });
  }

  private loadPayrollRecords(): void {
    this.financeApi.getPayrollRecords().subscribe({
      next: (data: ApiPayrollRecord[]) => {
        this.records = data.map(record => this.mapPayrollRecord(record));
        this.loading = false;
      },
      error: error => {
        this.loading = false;
        this.errorMessage =
          error.error?.message ?? 'Could not load payroll records.';
      }
    });
  }

  private mapPayrollRecord(record: ApiPayrollRecord): PayrollEntry {
    const month = String(record.payroll_month).padStart(2, '0');

    return {
      id: String(record.id),
      employeeId: String(record.employee_id),
      month: `${record.payroll_year}-${month}`,
      shiftAllowance: Number(record.allowances),
      deductions: Number(record.deductions),
      netSalary: Number(record.net_salary),
      status: record.payment_status
    };
  }

  get selectedEmployee(): Employee | undefined {
    return this.employees.find(
      employee => employee.id === this.selectedEmployeeId
    );
  }

  get filteredEmployees(): Employee[] {
    const search = this.searchText.toLowerCase().trim();

    return this.employees.filter(employee =>
      employee.fullName.toLowerCase().includes(search) ||
      employee.id.toLowerCase().includes(search)
    );
  }

  get filteredRecords(): PayrollEntry[] {
    return this.records.filter(record => {
      const employee = this.employees.find(
        item => item.id === record.employeeId
      );

      const matchesMonth =
        !this.filterMonth || record.month === this.filterMonth;

      const search = this.searchText.toLowerCase().trim();

      const matchesSearch =
        !search ||
        employee?.fullName.toLowerCase().includes(search) ||
        record.employeeId.toLowerCase().includes(search);

      return matchesMonth && matchesSearch;
    });
  }

  get totalPayroll(): number {
    return this.filteredRecords.reduce(
      (total, record) => total + record.netSalary,
      0
    );
  }

  get pendingPayroll(): number {
    return this.filteredRecords
      .filter(record => record.status === 'pending')
      .reduce((total, record) => total + record.netSalary, 0);
  }

  get paidPayroll(): number {
    return this.filteredRecords
      .filter(record => record.status === 'paid')
      .reduce((total, record) => total + record.netSalary, 0);
  }

  getBaseSalary(employeeId: string): number {
    return this.employees.find(employee => employee.id === employeeId)
      ?.baseSalary ?? 0;
  }

  selectEmployee(employee: Employee): void {
    this.selectedEmployeeId = employee.id;
    this.newBaseSalary = employee.baseSalary;
    this.message = '';
    this.errorMessage = '';
  }

  updateBaseSalary(): void {
    if (!Number.isFinite(this.newBaseSalary) || this.newBaseSalary <= 0) {
      this.errorMessage =
        'Please enter a valid base salary greater than zero.';
      this.message = '';
      return;
    }

    const employee = this.selectedEmployee;

    if (!employee) {
      this.errorMessage = 'Please select an employee first.';
      return;
    }

    this.financeApi.updateEmployee(employee.id, {
      base_salary: Number(this.newBaseSalary)
    }).subscribe({
      next: () => {
        employee.baseSalary = Number(this.newBaseSalary);
        this.message = 'Base salary updated successfully.';
        this.errorMessage = '';
      },
      error: error => {
        this.errorMessage =
          error.error?.message ?? 'Could not update the employee salary.';
        this.message = '';
      }
    });
  }

  generatePayroll(): void {
    const employee = this.selectedEmployee;

    if (!employee) {
      this.errorMessage = 'Please select an employee.';
      return;
    }

    if (!this.selectedMonth) {
      this.errorMessage = 'Please select a payroll month.';
      return;
    }

    if (
      !Number.isFinite(this.allowance) ||
      !Number.isFinite(this.deductions) ||
      this.allowance < 0 ||
      this.deductions < 0
    ) {
      this.errorMessage =
        'Allowances and deductions must be valid non-negative numbers.';
      return;
    }

    const netSalary =
      employee.baseSalary + Number(this.allowance) - Number(this.deductions);

    if (netSalary < 0) {
      this.errorMessage =
        'Deductions cannot exceed the employee total salary.';
      return;
    }

    const [year, month] = this.selectedMonth.split('-').map(Number);

    this.financeApi.createPayroll({
      employee_id: Number(employee.id),
      payroll_month: month,
      payroll_year: year,
      allowances: Number(this.allowance),
      deductions: Number(this.deductions),
      payment_status: 'pending'
    }).subscribe({
      next: () => {
        this.allowance = 0;
        this.deductions = 0;
        this.filterMonth = this.selectedMonth;

        this.message = 'Payroll generated successfully.';
        this.errorMessage = '';

        this.loadPayrollRecords();
      },
      error: error => {
        this.errorMessage =
          error.error?.message ??
          'Could not generate payroll. Check the employee and selected month.';
        this.message = '';
      }
    });
  }

  markAsPaid(record: PayrollEntry): void {
    this.financeApi.updatePayroll(record.id, {
      payment_status: 'paid'
    }).subscribe({
      next: () => {
        record.status = 'paid';
        this.message = 'Payroll marked as paid.';
        this.errorMessage = '';
      },
      error: error => {
        this.errorMessage =
          error.error?.message ?? 'Could not update the payment status.';
        this.message = '';
      }
    });
  }

  getEmployeeName(employeeId: string): string {
    return this.employees.find(employee => employee.id === employeeId)
      ?.fullName ?? 'Unknown employee';
  }

  downloadMonthlyReport(): void {
    if (!this.filterMonth) {
      this.errorMessage = 'Please select a month for the report.';
      return;
    }

    const [year, month] = this.filterMonth.split('-').map(Number);

    this.financeApi.getPayrollReport(year, month).subscribe({
      next: report => {
        const blob = new Blob(
          [JSON.stringify(report, null, 2)],
          { type: 'application/json' }
        );

        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');

        link.href = url;
        link.download = `payroll-report-${this.filterMonth}.json`;
        link.click();

        URL.revokeObjectURL(url);

        this.message = 'Monthly JSON report downloaded.';
        this.errorMessage = '';
      },
      error: error => {
        this.errorMessage =
          error.error?.message ?? 'Could not download the monthly report.';
        this.message = '';
      }
    });
  }
}
