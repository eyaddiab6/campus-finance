import { Employee, FinancialRecord, PayrollRecord } from './campus.models';

export interface Department {
  id: string;
  code: string;
  name: string;
  active: boolean;
}
export interface FinanceEmployee extends Employee {
  code: string;
  departmentId: string;
  departmentName: string;
  active: boolean;
  archived: boolean;
}
export interface SalaryRecord extends PayrollRecord {
  employeeName: string;
  employeeCode: string;
  departmentId: string;
  departmentName: string;
  baseSalary: number;
  status: 'pending' | 'paid';
  paidAt: string | null;
  paidBy: string | null;
}
export interface BudgetRecord extends FinancialRecord {
  departmentId: string;
  kind: 'allocation' | 'income' | 'expense';
  source: 'allocation' | 'manual' | 'cafeteria-sale' | 'payroll';
  readOnly: boolean;
  status: 'posted' | 'voided';
}
export interface FinancePage<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page?: number };
}
export interface PayrollSummary {
  totalPayroll: number;
  pendingPayroll: number;
  paidPayroll: number;
  recordCount: number;
}
export interface BudgetSummary {
  totalIncome: number;
  totalExpenses: number;
  remainingBalance: number;
  incomeCount: number;
  expenseCount: number;
  expensesByCategory: Record<string, number>;
}
export interface EmployeeInput {
  code: string;
  fullName: string;
  departmentId: string;
  baseSalary: string;
  active?: boolean;
}
export interface PayrollInput {
  employeeId: string;
  month: string;
  shiftAllowance: string;
  deductions: string;
}
export interface BudgetInput {
  kind: 'allocation' | 'income' | 'expense';
  category: string;
  amount: string;
  date: string;
  description: string;
}
export interface FinanceReport<T, S> {
  month: string | null;
  generatedAt: string;
  summary: S;
  records: T[];
}
