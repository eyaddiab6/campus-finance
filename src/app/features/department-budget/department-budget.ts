
import {
  AfterViewInit,
  Component,
  ElementRef,
  OnDestroy,
  OnInit,
  ViewChild
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Chart, registerables } from 'chart.js';

import {
  FinanceApiService,
  ApiFinancialRecord
} from '../../core/services/finance-api.service';

Chart.register(...registerables);

interface BudgetRecord {
  id: string;
  department: string;
  type: 'income' | 'expense';
  category: string;
  amount: number;
  date: string;
  description: string;
}

@Component({
  selector: 'app-department-budget',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './department-budget.html',
  styleUrl: './department-budget.scss'
})
export class DepartmentBudgetComponent
  implements OnInit, AfterViewInit, OnDestroy {

  @ViewChild('incomeExpenseCanvas')
  incomeExpenseCanvas?: ElementRef<HTMLCanvasElement>;

  @ViewChild('expenseCategoryCanvas')
  expenseCategoryCanvas?: ElementRef<HTMLCanvasElement>;

  records: BudgetRecord[] = [];

  recordType: 'income' | 'expense' = 'income';
  department = '';
  category = '';
  amount = 0;
  date = new Date().toISOString().slice(0, 10);
  description = '';

  selectedMonth = new Date().toISOString().slice(0, 7);

  successMessage = '';
  errorMessage = '';
  isLoading = false;

  private incomeExpenseChart?: Chart;
  private expenseCategoryChart?: Chart;
  private viewReady = false;

  constructor(private financeApi: FinanceApiService) {}

  ngOnInit(): void {
    this.loadRecords();
  }

  ngAfterViewInit(): void {
    this.viewReady = true;
    this.updateCharts();
  }

  ngOnDestroy(): void {
    this.incomeExpenseChart?.destroy();
    this.expenseCategoryChart?.destroy();
  }

  private mapRecord(record: ApiFinancialRecord): BudgetRecord {
    return {
      id: String(record.id),
      department: record.department,
      type: record.type,
      category: record.category,
      amount: Number(record.amount),
      date: record.transaction_date,
      description: record.description
    };
  }

  loadRecords(): void {
    this.isLoading = true;
    this.errorMessage = '';

    this.financeApi.getFinancialRecords().subscribe({
      next: (data) => {
        this.records = data.map(record => this.mapRecord(record));
        this.isLoading = false;
        this.updateCharts();
      },
      error: (error) => {
        console.error('Could not load financial records:', error);

        this.errorMessage =
          error.error?.message ??
          'Could not load financial records. Check that the Laravel server is running.';

        this.isLoading = false;
      }
    });
  }

  get filteredRecords(): BudgetRecord[] {
    return this.records
      .filter(record => record.date.startsWith(this.selectedMonth))
      .sort((a, b) => b.date.localeCompare(a.date));
  }

  get totalIncome(): number {
    return this.filteredRecords
      .filter(record => record.type === 'income')
      .reduce((total, record) => total + record.amount, 0);
  }

  get totalExpenses(): number {
    return this.filteredRecords
      .filter(record => record.type === 'expense')
      .reduce((total, record) => total + record.amount, 0);
  }

  get balance(): number {
    return this.totalIncome - this.totalExpenses;
  }

  get incomeCount(): number {
    return this.filteredRecords
      .filter(record => record.type === 'income').length;
  }

  get expenseCount(): number {
    return this.filteredRecords
      .filter(record => record.type === 'expense').length;
  }

  addRecord(): void {
    this.successMessage = '';
    this.errorMessage = '';

    if (!this.department.trim()) {
      this.errorMessage = 'Please enter a department.';
      return;
    }

    if (!this.category.trim()) {
      this.errorMessage = 'Please enter a category.';
      return;
    }

    if (!this.description.trim()) {
      this.errorMessage = 'Please enter a description.';
      return;
    }

    if (
      !this.date ||
      !Number.isFinite(Number(this.amount)) ||
      Number(this.amount) <= 0
    ) {
      this.errorMessage =
        'Please enter a valid date and an amount greater than zero.';
      return;
    }

    this.isLoading = true;

    this.financeApi.createFinancialRecord({
      department: this.department.trim(),
      type: this.recordType,
      category: this.category.trim(),
      description: this.description.trim(),
      amount: Number(this.amount),
      transaction_date: this.date
    }).subscribe({
      next: (response) => {
        // Laravel returns the created record inside response.record.
        const createdRecord = this.mapRecord(response.record);

        this.records = [createdRecord, ...this.records];

        this.department = '';
        this.category = '';
        this.amount = 0;
        this.description = '';
        this.date = new Date().toISOString().slice(0, 10);

        this.successMessage =
          response.message || 'Financial record added successfully.';

        this.errorMessage = '';
        this.isLoading = false;
        this.updateCharts();
      },
      error: (error) => {
        console.error('Could not add financial record:', error);

        this.errorMessage =
          error.error?.message ??
          'Could not add the record. Please check your information and try again.';

        this.isLoading = false;
      }
    });
  }

  deleteRecord(id: string): void {
    this.successMessage = '';
    this.errorMessage = '';

    if (!confirm('Are you sure you want to delete this financial record?')) {
      return;
    }

    this.isLoading = true;

    this.financeApi.deleteFinancialRecord(id).subscribe({
      next: (response) => {
        this.records = this.records.filter(record => record.id !== id);

        this.successMessage =
          response.message || 'Financial record deleted successfully.';

        this.errorMessage = '';
        this.isLoading = false;
        this.updateCharts();
      },
      error: (error) => {
        console.error('Could not delete financial record:', error);

        this.errorMessage =
          error.error?.message ??
          'Could not delete this record. Please try again.';

        this.isLoading = false;
      }
    });
  }

  changeMonth(): void {
    this.updateCharts();
  }

  downloadReport(): void {
    const report = {
      month: this.selectedMonth,
      total_income: this.totalIncome,
      total_expenses: this.totalExpenses,
      net_balance: this.balance,
      records: this.filteredRecords
    };

    const blob = new Blob(
      [JSON.stringify(report, null, 2)],
      { type: 'application/json' }
    );

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');

    link.href = url;
    link.download = `department-budget-${this.selectedMonth}.json`;
    link.click();

    URL.revokeObjectURL(url);
  }

  private updateCharts(): void {
    if (!this.viewReady) {
      return;
    }

    this.updateIncomeExpenseChart();
    this.updateExpenseCategoryChart();
  }

  private updateIncomeExpenseChart(): void {
    const canvas = this.incomeExpenseCanvas?.nativeElement;

    if (!canvas) {
      return;
    }

    this.incomeExpenseChart?.destroy();

    this.incomeExpenseChart = new Chart(canvas, {
      type: 'doughnut',
      data: {
        labels: ['Income', 'Expenses'],
        datasets: [{
          data: [this.totalIncome, this.totalExpenses]
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false
      }
    });
  }

  private updateExpenseCategoryChart(): void {
    const canvas = this.expenseCategoryCanvas?.nativeElement;

    if (!canvas) {
      return;
    }

    this.expenseCategoryChart?.destroy();

    const expenses = this.filteredRecords.filter(
      record => record.type === 'expense'
    );

    const totalsByCategory: { [category: string]: number } = {};

    expenses.forEach(record => {
      totalsByCategory[record.category] =
        (totalsByCategory[record.category] || 0) + record.amount;
    });

    this.expenseCategoryChart = new Chart(canvas, {
      type: 'bar',
      data: {
        labels: Object.keys(totalsByCategory),
        datasets: [{
          label: 'Expenses (EGP)',
          data: Object.values(totalsByCategory)
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
          y: {
            beginAtZero: true
          }
        }
      }
    });
  }
}
