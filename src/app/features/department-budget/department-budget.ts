import {
  AfterViewInit,
  ChangeDetectorRef,
  Component,
  ElementRef,
  OnDestroy,
  ViewChild,
  inject,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { Chart, registerables } from 'chart.js';
import { Auth } from '../../core/services/auth';
import {
  BudgetInput,
  BudgetRecord,
  BudgetSummary,
  Department,
} from '../../core/models/finance.models';
import {
  FinanceService,
  downloadFinanceReport,
  financeAmount,
  financeError,
} from '../../core/services/finance.service';
Chart.register(...registerables);

@Component({
  selector: 'app-department-budget',
  imports: [CommonModule, FormsModule],
  templateUrl: './department-budget.html',
  styleUrl: './department-budget.scss',
})
export class DepartmentBudget implements AfterViewInit, OnDestroy {
  @ViewChild('incomeExpenseCanvas') incomeExpenseCanvas!: ElementRef<HTMLCanvasElement>;
  @ViewChild('categoryCanvas') categoryCanvas!: ElementRef<HTMLCanvasElement>;
  private readonly finance = inject(FinanceService);
  private readonly auth = inject(Auth);
  private readonly changeDetector = inject(ChangeDetectorRef);
  records: BudgetRecord[] = [];
  departments: Department[] = [];
  departmentId = '';
  departmentCode = '';
  departmentName = '';
  editedDepartmentName = '';
  recordType: BudgetInput['kind'] = 'allocation';
  category = '';
  amount = 0;
  date = new Date().toISOString().slice(0, 10);
  description = '';
  selectedMonth = new Date().toISOString().slice(0, 7);
  summary: BudgetSummary = {
    totalIncome: 0,
    totalExpenses: 0,
    remainingBalance: 0,
    incomeCount: 0,
    expenseCount: 0,
    expensesByCategory: {},
  };
  message = '';
  errorMessage = '';
  loading = false;
  busy = false;
  includeVoided = false;
  page = 1;
  lastPage = 1;
  recordCount = 0;
  private destroyed = false;
  private incomeExpenseChart?: Chart;
  private categoryChart?: Chart;

  constructor() {
    void this.loadInitial();
  }
  get canManage(): boolean {
    return ['accounting', 'admin'].includes(this.auth.currentUser()?.role ?? '');
  }
  get selectedDepartment(): Department | undefined {
    return this.departments.find((d) => d.id === this.departmentId);
  }
  get filteredRecords(): BudgetRecord[] {
    return this.records;
  }
  get totalIncome(): number {
    return this.summary.totalIncome;
  }
  get totalExpenses(): number {
    return this.summary.totalExpenses;
  }
  get remainingBalance(): number {
    return this.summary.remainingBalance;
  }
  get incomeCount(): number {
    return this.summary.incomeCount;
  }
  get expenseCount(): number {
    return this.summary.expenseCount;
  }
  ngAfterViewInit(): void {
    this.updateCharts();
  }
  ngOnDestroy(): void {
    this.destroyed = true;
    this.incomeExpenseChart?.destroy();
    this.categoryChart?.destroy();
  }

  async createDepartment(): Promise<void> {
    if (!this.departmentCode.trim() || !this.departmentName.trim()) {
      this.errorMessage = 'Enter a department code and name.';
      return;
    }
    await this.perform(async () => {
      const department = await this.finance.createDepartment(
        this.departmentCode.trim(),
        this.departmentName.trim(),
      );
      this.departmentId = department.id;
      this.departmentCode = this.departmentName = '';
      this.page = 1;
      this.departments = [...this.departments, department];
      this.editedDepartmentName = department.name;
    }, 'Department created successfully.');
  }
  async updateDepartment(active = this.selectedDepartment?.active ?? true): Promise<void> {
    if (!this.selectedDepartment) return;
    await this.perform(async () => {
      const department = await this.finance.updateDepartment(this.departmentId, {
        name: this.editedDepartmentName.trim(),
        active,
      });
      this.departments = this.departments.map((d) => (d.id === department.id ? department : d));
    }, 'Department updated successfully.');
  }
  async addRecord(): Promise<void> {
    if (!this.category.trim()) {
      this.errorMessage = 'Please enter a category.';
      return;
    }
    if (!Number.isFinite(this.amount) || this.amount <= 0) {
      this.errorMessage = 'Please enter an amount greater than zero.';
      return;
    }
    if (!this.date) {
      this.errorMessage = 'Please select a date.';
      return;
    }
    if (!this.description.trim()) {
      this.errorMessage = 'Please enter a description.';
      return;
    }
    if (!this.selectedDepartment?.active) {
      this.errorMessage = 'Select an active department.';
      return;
    }
    await this.perform(async () => {
      await this.finance.addRecord(this.departmentId, {
        kind: this.recordType,
        category: this.category.trim(),
        amount: financeAmount(this.amount),
        date: this.date,
        description: this.description.trim(),
      });
      this.category = this.description = '';
      this.amount = 0;
      this.page = 1;
    }, 'Financial record added successfully.');
  }
  async deleteRecord(recordId: string): Promise<void> {
    const record = this.records.find((r) => r.id === recordId);
    if (!record || record.readOnly || record.status === 'voided') return;
    await this.perform(
      () => this.finance.voidRecord(this.departmentId, recordId),
      'Financial record voided; history retained.',
    );
  }
  async changeMonth(): Promise<void> {
    if (this.loading || this.busy) return;
    this.page = 1;
    await this.load(() => this.refresh());
  }
  async changeDepartment(): Promise<void> {
    this.editedDepartmentName = this.selectedDepartment?.name ?? '';
    await this.changeMonth();
  }
  async changePage(page: number): Promise<void> {
    if (this.loading || this.busy || page < 1 || page > this.lastPage) return;
    this.page = page;
    await this.load(() => this.refresh());
  }
  async downloadReport(): Promise<void> {
    if (!this.departmentId) {
      this.errorMessage = 'Select a department first.';
      return;
    }
    await this.perform(
      async () => {
        downloadFinanceReport(
          await this.finance.budgetReport(this.departmentId, this.selectedMonth),
          `department-budget-${this.selectedMonth || 'all'}.json`,
        );
      },
      'Department JSON report downloaded.',
      false,
    );
  }
  private async loadInitial(): Promise<void> {
    await this.load(async () => {
      this.departments = await this.finance.departments();
      this.departmentId = this.departments[0]?.id ?? '';
      this.editedDepartmentName = this.selectedDepartment?.name ?? '';
      await this.refresh();
    });
  }
  private async refresh(): Promise<void> {
    if (!this.departmentId) return;
    const [page, summary] = await Promise.all([
      this.finance.records(this.departmentId, this.page, this.selectedMonth, this.includeVoided),
      this.finance.budgetSummary(this.departmentId, this.selectedMonth),
    ]);
    this.records = page.data;
    this.lastPage = page.meta.last_page;
    this.recordCount = page.meta.total;
    this.summary = summary;
    this.updateCharts();
  }
  private async load(action: () => Promise<void>): Promise<void> {
    if (this.loading || this.busy) return;
    if (!this.canManage) {
      this.errorMessage = 'Budget access requires accounting or admin.';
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
      if (!this.destroyed) this.changeDetector.markForCheck();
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
      if (!this.destroyed) this.changeDetector.markForCheck();
    }
  }

  private updateCharts(): void {
    if (this.destroyed || !this.incomeExpenseCanvas || !this.categoryCanvas) {
      return;
    }

    this.incomeExpenseChart?.destroy();
    this.categoryChart?.destroy();

    this.incomeExpenseChart = new Chart(this.incomeExpenseCanvas.nativeElement, {
      type: 'doughnut',
      data: {
        labels: ['Income', 'Expenses'],
        datasets: [
          {
            data: [this.totalIncome, this.totalExpenses],
            backgroundColor: ['#258b69', '#e16b62'],
            borderWidth: 0,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            position: 'bottom',
          },
        },
      },
    });

    const categoryTotals = new Map(Object.entries(this.summary.expensesByCategory));

    this.categoryChart = new Chart(this.categoryCanvas.nativeElement, {
      type: 'bar',
      data: {
        labels: Array.from(categoryTotals.keys()),
        datasets: [
          {
            label: 'Expenses (EGP)',
            data: Array.from(categoryTotals.values()),
            backgroundColor: '#315b91',
            borderRadius: 6,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: {
            display: false,
          },
        },
        scales: {
          y: {
            beginAtZero: true,
          },
        },
      },
    });
  }
}
