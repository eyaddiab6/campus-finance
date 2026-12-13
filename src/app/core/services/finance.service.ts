import { Injectable, inject } from '@angular/core';
import { Api } from './api';
import { Auth } from './auth';
import {
  BudgetInput,
  BudgetRecord,
  BudgetSummary,
  Department,
  EmployeeInput,
  FinanceEmployee,
  FinancePage,
  FinanceReport,
  PayrollInput,
  PayrollSummary,
  SalaryRecord,
} from '../models/finance.models';

type Envelope<T> = { data: T };
@Injectable({ providedIn: 'root' })
export class FinanceService {
  private readonly api = inject(Api);
  private readonly auth = inject(Auth);
  private readonly pendingKeys = new Map<string, string>();

  private path(
    path: string,
    filters: Record<string, string | number | boolean | undefined> = {},
  ): string {
    const params = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => {
      if (value !== undefined && value !== '')
        params.set(key, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
    });
    return path + (params.size ? `?${params}` : '');
  }
  async departments(): Promise<Department[]> {
    const departments: Department[] = [];
    let page = 1;
    let result: FinancePage<Department>;
    do {
      result = await this.api.get<FinancePage<Department>>(`departments?page=${page++}`);
      departments.push(...result.data);
    } while (result.meta.current_page < result.meta.last_page);
    return departments;
  }
  employees(page = 1, search = ''): Promise<FinancePage<FinanceEmployee>> {
    return this.api.get(this.path('employees', { page, search }));
  }
  async createEmployee(input: EmployeeInput): Promise<FinanceEmployee> {
    return (await this.api.post<Envelope<FinanceEmployee>>('employees', input)).data;
  }
  async updateEmployee(id: string, input: Partial<EmployeeInput>): Promise<FinanceEmployee> {
    return (
      await this.api.put<Envelope<FinanceEmployee>>(`employees/${encodeURIComponent(id)}`, input)
    ).data;
  }
  archiveEmployee(id: string): Promise<void> {
    return this.api.delete(`employees/${encodeURIComponent(id)}`);
  }
  async createDepartment(code: string, name: string): Promise<Department> {
    return (await this.api.post<Envelope<Department>>('departments', { code, name })).data;
  }
  async updateDepartment(
    id: string,
    input: { name?: string; active?: boolean },
  ): Promise<Department> {
    return (
      await this.api.put<Envelope<Department>>(`departments/${encodeURIComponent(id)}`, input)
    ).data;
  }
  payroll(page = 1, month = '', search = ''): Promise<FinancePage<SalaryRecord>> {
    return this.api.get(this.path('payroll-records', { page, month, search }));
  }
  async payrollSummary(month = '', search = ''): Promise<PayrollSummary> {
    return (
      await this.api.get<Envelope<PayrollSummary>>(this.path('payroll/summary', { month, search }))
    ).data;
  }
  async generatePayroll(input: PayrollInput): Promise<SalaryRecord> {
    return this.postOnce('payroll-records', input);
  }
  async payPayroll(id: string): Promise<SalaryRecord> {
    return (
      await this.api.post<Envelope<SalaryRecord>>(
        `payroll-records/${encodeURIComponent(id)}/pay`,
        {},
      )
    ).data;
  }
  async payrollReport(
    month: string,
    search = '',
  ): Promise<FinanceReport<SalaryRecord, PayrollSummary>> {
    return (
      await this.api.get<Envelope<FinanceReport<SalaryRecord, PayrollSummary>>>(
        this.path('payroll/report', { month, search }),
      )
    ).data;
  }
  records(
    department: string,
    page = 1,
    month = '',
    includeVoided = false,
  ): Promise<FinancePage<BudgetRecord>> {
    return this.api.get(
      this.path(`departments/${encodeURIComponent(department)}/records`, {
        page,
        month,
        includeVoided,
      }),
    );
  }
  async budgetSummary(department: string, month = ''): Promise<BudgetSummary> {
    return (
      await this.api.get<Envelope<BudgetSummary>>(
        this.path(`departments/${encodeURIComponent(department)}/summary`, { month }),
      )
    ).data;
  }
  async addRecord(department: string, input: BudgetInput): Promise<BudgetRecord> {
    return this.postOnce(`departments/${encodeURIComponent(department)}/records`, input);
  }
  voidRecord(department: string, id: string): Promise<void> {
    return this.api.delete(
      `departments/${encodeURIComponent(department)}/records/${encodeURIComponent(id)}`,
    );
  }
  async budgetReport(
    department: string,
    month = '',
  ): Promise<FinanceReport<BudgetRecord, BudgetSummary>> {
    return (
      await this.api.get<Envelope<FinanceReport<BudgetRecord, BudgetSummary>>>(
        this.path(`departments/${encodeURIComponent(department)}/report`, { month }),
      )
    ).data;
  }
  private async postOnce<T>(path: string, input: unknown): Promise<T> {
    const signature = JSON.stringify([this.auth.currentUser()?.id, path, input]);
    const key = this.pendingKeys.get(signature) ?? crypto.randomUUID();
    this.pendingKeys.set(signature, key);
    const result = await this.api.post<Envelope<T>>(path, input, true, { 'Idempotency-Key': key });
    this.pendingKeys.delete(signature);
    return result.data;
  }
}

export function financeAmount(value: number, positive = true): string {
  const text = String(value);
  if (
    !Number.isFinite(value) ||
    value < 0 ||
    (positive && value === 0) ||
    !/^(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?$/.test(text)
  ) {
    throw new Error('Enter a valid amount with at most two decimal places.');
  }
  return text;
}
export function financeError(error: unknown): string {
  const failure = error as {
    error?: { message?: string; errors?: Record<string, string[]> };
    message?: string;
  };
  return (
    Object.values(failure.error?.errors ?? {})[0]?.[0] ??
    failure.error?.message ??
    failure.message ??
    'The request could not be completed. Please retry.'
  );
}
export function downloadFinanceReport(report: unknown, filename: string): void {
  const url = URL.createObjectURL(
    new Blob([JSON.stringify(report, null, 2)], { type: 'application/json' }),
  );
  const link = document.createElement('a');
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}
