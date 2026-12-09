import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';

const API_URL = 'http://127.0.0.1:8000/api';

// Laravel employee response
export interface ApiEmployee {
  id: number;
  employee_code: string;
  full_name: string;
  email: string | null;
  position: string;
  department: string;
  base_salary: string | number;
  employment_status: string;
}

// Laravel payroll response
export interface ApiPayrollRecord {
  id: number;
  employee_id: number;
  payroll_month: number;
  payroll_year: number;
  base_salary: string | number;
  allowances: string | number;
  deductions: string | number;
  net_salary: string | number;
  payment_status: 'pending' | 'paid';
}

// Laravel financial record response
export interface ApiFinancialRecord {
  id: number;
  department: string;
  type: 'income' | 'expense';
  category: string;
  description: string;
  amount: string | number;
  transaction_date: string;
}

export interface ApiFinancialRecordResponse {
  message: string;
  record: ApiFinancialRecord;
}

export interface ApiBudgetSummary {
  year: number;
  month: number;
  total_income: number;
  total_expenses: number;
  net_balance: number;
  department_summary: {
    department: string;
    total_income: number;
    total_expenses: number;
    balance: number;
  }[];
}

// Laravel cafeteria order response
export interface ApiFoodOrderItem {
  food_item_id: string;
  quantity: number;
  unit_price: string | number;
}

export interface ApiFoodOrder {
  id: number;
  student_id: string;
  items: ApiFoodOrderItem[];
  total_amount: string | number;
  status: 'pending' | 'preparing' | 'ready' | 'completed' | 'cancelled';
  created_at: string;
  updated_at: string;
}

export interface ApiFoodOrderResponse {
  message: string;
  order: ApiFoodOrder;
}

@Injectable({
  providedIn: 'root'
})
export class FinanceApiService {
  constructor(private http: HttpClient) {}

  // Employees
  getEmployees(): Observable<ApiEmployee[]> {
    return this.http.get<ApiEmployee[]>(`${API_URL}/employees`);
  }

  updateEmployee(id: string, data: Partial<ApiEmployee>) {
    return this.http.put<ApiEmployee>(
      `${API_URL}/employees/${id}`,
      data
    );
  }

  // Payroll
  getPayrollRecords(): Observable<ApiPayrollRecord[]> {
    return this.http.get<ApiPayrollRecord[]>(
      `${API_URL}/payroll-records`
    );
  }

  createPayroll(data: {
    employee_id: number;
    payroll_month: number;
    payroll_year: number;
    allowances: number;
    deductions: number;
    payment_status: 'pending';
  }) {
    return this.http.post<ApiPayrollRecord>(
      `${API_URL}/payroll-records`,
      data
    );
  }

  updatePayroll(id: string, data: {
    payment_status: 'paid' | 'pending';
  }) {
    return this.http.patch<ApiPayrollRecord>(
      `${API_URL}/payroll-records/${id}`,
      data
    );
  }

  getPayrollReport(year: number, month: number): Observable<any> {
    return this.http.get(
      `${API_URL}/payroll-records/report/${year}/${month}`
    );
  }

  // Department Budget
  getFinancialRecords(): Observable<ApiFinancialRecord[]> {
    return this.http.get<ApiFinancialRecord[]>(
      `${API_URL}/financial-records`
    );
  }

  createFinancialRecord(data: {
    department: string;
    type: 'income' | 'expense';
    category: string;
    description: string;
    amount: number;
    transaction_date: string;
  }): Observable<ApiFinancialRecordResponse> {
    return this.http.post<ApiFinancialRecordResponse>(
      `${API_URL}/financial-records`,
      data
    );
  }

  deleteFinancialRecord(id: string): Observable<{ message: string }> {
    return this.http.delete<{ message: string }>(
      `${API_URL}/financial-records/${id}`
    );
  }

  getBudgetSummary(year: number, month: number): Observable<ApiBudgetSummary> {
    return this.http.get<ApiBudgetSummary>(
      `${API_URL}/financial-records/summary/${year}/${month}`
    );
  }

  // Cafeteria Orders
  getFoodOrders(): Observable<ApiFoodOrder[]> {
    return this.http.get<ApiFoodOrder[]>(`${API_URL}/food-orders`);
  }

  createFoodOrder(data: {
    student_id: string;
    items: {
      food_item_id: string;
      quantity: number;
      unit_price: number;
    }[];
  }): Observable<ApiFoodOrderResponse> {
    return this.http.post<ApiFoodOrderResponse>(
      `${API_URL}/food-orders`,
      data
    );
  }

  updateFoodOrderStatus(
    id: string,
    status: ApiFoodOrder['status']
  ): Observable<ApiFoodOrderResponse> {
    return this.http.patch<ApiFoodOrderResponse>(
      `${API_URL}/food-orders/${id}/status`,
      { status }
    );
  }
}
