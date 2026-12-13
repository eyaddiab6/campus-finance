import { DatePipe, DecimalPipe } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { Auth } from '../../core/services/auth';
import { Invoices } from '../../core/services/invoices';
import { financeError } from '../../core/services/finance.service';
import { Invoice, InvoiceStatus, InvoiceType } from '../../core/models/campus.models';
import { InvoicePaymentMethod } from '../../core/models/payment.models';
import {
  InvoiceFilters,
  PaymentFilters,
  StudentLookup,
} from '../../core/models/student-finance.models';

@Component({
  selector: 'app-student-fees',
  imports: [DecimalPipe, DatePipe, ReactiveFormsModule, FormsModule, RouterLink],
  templateUrl: './student-fees.html',
  styleUrl: './student-fees.scss',
})
export class StudentFees {
  readonly auth = inject(Auth);
  readonly invoicesService = inject(Invoices);
  private readonly fb = inject(FormBuilder);
  readonly searchQuery = signal('');
  readonly statusFilter = signal<'all' | InvoiceStatus>('all');
  readonly typeFilter = signal<'all' | InvoiceType>('all');
  readonly successMessage = signal('');
  readonly invoiceError = signal('');
  readonly loading = signal(false);
  readonly historyLoading = signal(false);
  readonly studentsLoading = signal(false);
  readonly busy = signal(false);
  readonly editInvoiceId = signal<string | null>(null);
  readonly students = signal<StudentLookup[]>([]);
  readonly studentLastPage = signal(1);
  studentPage = 1;
  studentSearch = '';
  studentFilter = '';
  invoicePage = 1;
  historyPage = 1;
  historyFrom = '';
  historyTo = '';
  historySource: 'all' | 'invoice-payment' | 'meal-plan-wallet' = 'all';
  paymentMethod: InvoicePaymentMethod = 'demo-manual';
  externalReference = '';
  readonly invoiceForm = this.fb.nonNullable.group({
    studentId: ['', [Validators.required, Validators.pattern(/^[1-9][0-9]*$/)]],
    type: this.fb.nonNullable.control<InvoiceType>('tuition'),
    description: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(180)]],
    amount: [0, [Validators.required, Validators.min(0.01)]],
    dueDate: ['', Validators.required],
  });
  readonly editForm = this.fb.nonNullable.group({
    description: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(180)]],
    amount: [0, [Validators.required, Validators.min(0.01)]],
    dueDate: ['', Validators.required],
  });
  readonly canManageInvoices = computed(() =>
    ['accounting', 'admin'].includes(this.auth.currentUser()?.role ?? ''),
  );
  readonly studentInvoices = computed(() => {
    const user = this.auth.currentUser();
    return !user
      ? []
      : this.canManageInvoices()
        ? this.invoicesService.invoices()
        : this.invoicesService.getStudentInvoices(user.id);
  });
  readonly filteredInvoices = this.studentInvoices;
  readonly visiblePayments = computed(() => {
    const user = this.auth.currentUser();
    return !user
      ? []
      : this.canManageInvoices()
        ? this.invoicesService.payments()
        : this.invoicesService.getStudentPayments(user.id);
  });
  readonly totalAmount = computed(() =>
    this.auth.currentUser() ? this.invoicesService.summary().totalAmount : 0,
  );
  readonly paidAmount = computed(() =>
    this.auth.currentUser() ? this.invoicesService.summary().paidAmount : 0,
  );
  readonly unpaidAmount = computed(() =>
    this.auth.currentUser() ? this.invoicesService.summary().unpaidAmount : 0,
  );

  constructor() {
    void this.refreshAll().catch((error) => this.invoiceError.set(financeError(error)));
  }
  canChange(invoice: Invoice): boolean {
    return (
      this.canManageInvoices() &&
      invoice.status === 'unpaid' &&
      invoice.type === 'tuition' &&
      !invoice.protected
    );
  }
  updateSearch(event: Event): void {
    this.searchQuery.set((event.target as HTMLInputElement).value);
  }
  async updateStatus(event: Event): Promise<void> {
    const status = (event.target as HTMLSelectElement).value;
    if (status === 'all' || status === 'paid' || status === 'unpaid' || status === 'cancelled') {
      this.statusFilter.set(status);
      await this.applyFilters();
    }
  }
  async updateType(event: Event): Promise<void> {
    const type = (event.target as HTMLSelectElement).value;
    if (type === 'all' || type === 'tuition' || type === 'meal-plan') {
      this.typeFilter.set(type);
      await this.applyFilters();
    }
  }
  async applyFilters(): Promise<void> {
    if (this.pending()) return;
    this.invoicePage = this.historyPage = 1;
    await this.load(() =>
      Promise.all([this.loadInvoices(), this.loadHistory()]).then(() => undefined),
    );
  }
  async changeInvoicePage(page: number): Promise<void> {
    if (this.pending() || page < 1 || page > this.invoicesService.invoiceMeta().last_page) return;
    this.invoicePage = page;
    await this.load(() => this.loadInvoices());
  }
  async changeHistoryPage(page: number): Promise<void> {
    if (this.pending() || page < 1 || page > this.invoicesService.paymentMeta().last_page) return;
    this.historyPage = page;
    await this.load(() => this.loadHistory());
  }
  async applyHistoryFilters(): Promise<void> {
    if (this.pending()) return;
    this.historyPage = 1;
    await this.load(() => this.loadHistory());
  }
  async loadStudentLookup(page = 1): Promise<void> {
    if (!this.canManageInvoices() || this.studentsLoading() || page < 1) return;
    await this.load(() => this.loadStudents(page));
  }
  async addInvoice(): Promise<void> {
    if (!this.authorized('create invoices')) return;
    if (this.invoiceForm.invalid) {
      this.invoiceForm.markAllAsTouched();
      return;
    }
    await this.perform(async () => {
      const data = this.invoiceForm.getRawValue();
      const invoice = await this.invoicesService.addInvoice(
        data.studentId,
        data.type,
        data.description,
        data.amount,
        data.dueDate,
      );
      this.invoiceForm.reset();
      this.invoicePage = 1;
      return `Invoice ${invoice.id} created successfully.`;
    });
  }
  beginEdit(invoice: Invoice): void {
    if (this.pending() || !this.canChange(invoice)) return;
    this.editInvoiceId.set(invoice.id);
    this.editForm.reset({
      description: invoice.description,
      amount: invoice.amount,
      dueDate: invoice.dueDate,
    });
  }
  async saveInvoice(): Promise<void> {
    if (!this.authorized('edit invoices') || !this.editInvoiceId()) return;
    if (this.editForm.invalid) {
      this.editForm.markAllAsTouched();
      return;
    }
    await this.perform(async () => {
      const invoice = await this.invoicesService.updateInvoice(
        this.editInvoiceId()!,
        this.editForm.getRawValue(),
      );
      this.editInvoiceId.set(null);
      return `Invoice ${invoice.id} updated successfully.`;
    });
  }
  async cancelInvoice(id: string): Promise<void> {
    if (!this.authorized('cancel invoices')) return;
    await this.perform(async () => {
      await this.invoicesService.cancelInvoice(id);
      return `Invoice ${id} cancelled. Its history is retained.`;
    });
  }
  async markAsPaid(id: string): Promise<void> {
    if (!this.authorized('record payments')) return;
    await this.perform(async () => {
      const payment = await this.invoicesService.markAsPaid(
        id,
        this.paymentMethod,
        this.externalReference,
      );
      this.externalReference = '';
      return `Payment ${payment.id} confirmed: ${payment.amount.toFixed(2)} EGP. No wallet debit was made.`;
    });
  }
  private authorized(action: string): boolean {
    if (this.canManageInvoices()) return true;
    this.invoiceError.set(`You are not authorized to ${action}.`);
    return false;
  }
  private pending(): boolean {
    return this.busy() || this.loading() || this.historyLoading();
  }
  private invoiceFilters(): InvoiceFilters {
    return {
      page: this.invoicePage,
      status: this.statusFilter() === 'all' ? undefined : (this.statusFilter() as InvoiceStatus),
      type: this.typeFilter() === 'all' ? undefined : (this.typeFilter() as InvoiceType),
      studentId: this.canManageInvoices() ? this.studentFilter.trim() || undefined : undefined,
      search: this.searchQuery().trim() || undefined,
    };
  }
  private historyFilters(): PaymentFilters {
    return {
      page: this.historyPage,
      studentId: this.canManageInvoices() ? this.studentFilter.trim() || undefined : undefined,
      from: this.historyFrom || undefined,
      to: this.historyTo || undefined,
      source: this.historySource === 'all' ? undefined : this.historySource,
    };
  }
  private async loadInvoices(): Promise<void> {
    this.loading.set(true);
    try {
      await this.invoicesService.loadFromApi(this.invoiceFilters());
      const lastPage = this.invoicesService.invoiceMeta().last_page;
      if (this.auth.currentUser() && this.invoicePage > lastPage) {
        this.invoicePage = lastPage;
        await this.invoicesService.loadFromApi(this.invoiceFilters());
      }
    } finally {
      this.loading.set(false);
    }
  }
  private async loadHistory(): Promise<void> {
    this.historyLoading.set(true);
    try {
      await this.invoicesService.loadPayments(this.historyFilters());
    } finally {
      this.historyLoading.set(false);
    }
  }
  private async loadStudents(page = 1): Promise<void> {
    this.studentsLoading.set(true);
    const userId = this.auth.currentUser()?.id;
    try {
      const result = await this.invoicesService.lookupStudents(page, this.studentSearch);
      if (this.auth.currentUser()?.id === userId && this.canManageInvoices()) {
        this.students.set(result.data);
        this.studentPage = page;
        this.studentLastPage.set(result.meta.last_page);
      }
    } finally {
      this.studentsLoading.set(false);
    }
  }
  private async refreshAll(): Promise<void> {
    if (!this.auth.currentUser()) return;
    const results = await Promise.allSettled([
      this.loadInvoices(),
      this.loadHistory(),
      ...(this.canManageInvoices() ? [this.loadStudents()] : []),
    ]);
    const failed = results.find((result) => result.status === 'rejected');
    if (failed?.status === 'rejected') throw failed.reason;
  }
  private async load(action: () => Promise<void>): Promise<void> {
    this.invoiceError.set('');
    try {
      await action();
    } catch (error) {
      this.invoiceError.set(financeError(error));
    }
  }
  private async perform(action: () => Promise<string>): Promise<void> {
    if (this.pending()) return;
    this.busy.set(true);
    this.invoiceError.set('');
    this.successMessage.set('');
    try {
      this.successMessage.set(await action());
      try {
        await this.refreshAll();
      } catch {
        this.invoiceError.set(
          'The operation was saved, but the latest data could not be refreshed. Please reload.',
        );
      }
    } catch (error) {
      this.invoiceError.set(financeError(error));
    } finally {
      this.busy.set(false);
    }
  }
}
