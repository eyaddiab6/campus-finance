import { Injectable, effect, inject, signal } from '@angular/core';
import { Invoice, InvoiceType } from '../models/campus.models';
import { InvoicePaymentMethod, PaymentRecord } from '../models/payment.models';
import {
  InvoiceFilters,
  InvoiceSummary,
  PaymentFilters,
  StudentLookup,
} from '../models/student-finance.models';
import { FinancePage } from '../models/finance.models';
import { Api } from './api';
import { SessionState } from './session-state';
import { financeAmount } from './finance.service';

type Envelope<T> = { data: T };
const emptySummary = (): InvoiceSummary => ({
  totalAmount: 0,
  paidAmount: 0,
  unpaidAmount: 0,
  cancelledAmount: 0,
  recordCount: 0,
});
const emptyMeta = () => ({ current_page: 1, last_page: 1, total: 0 });

@Injectable({ providedIn: 'root' })
export class Invoices {
  private readonly api = inject(Api);
  private readonly session = inject(SessionState);
  private readonly invoiceState = signal<Invoice[]>([]);
  private readonly paymentState = signal<PaymentRecord[]>([]);
  readonly invoices = this.invoiceState.asReadonly();
  readonly payments = this.paymentState.asReadonly();
  readonly summary = signal<InvoiceSummary>(emptySummary());
  readonly invoiceMeta = signal(emptyMeta());
  readonly paymentMeta = signal(emptyMeta());
  private invoiceRequest = 0;
  private paymentRequest = 0;
  private readonly keys = new Map<string, string>();
  private context = this.contextKey();

  constructor() {
    effect(() => {
      this.synchronizeContext();
    });
  }
  private contextKey(): string {
    const user = this.session.user();
    return `${user?.id ?? 'guest'}:${user?.role ?? ''}`;
  }
  private synchronizeContext(): void {
    const context = this.contextKey();
    if (context !== this.context) {
      this.context = context;
      this.invoiceRequest++;
      this.paymentRequest++;
      this.keys.clear();
      this.invoiceState.set([]);
      this.paymentState.set([]);
      this.summary.set(emptySummary());
      this.invoiceMeta.set(emptyMeta());
      this.paymentMeta.set(emptyMeta());
    }
  }
  private path(path: string, filters: object): string {
    const query = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== '') query.set(key, String(value));
    });
    return path + (query.size ? `?${query}` : '');
  }
  async loadFromApi(filters: InvoiceFilters = {}): Promise<void> {
    this.synchronizeContext();
    const revision = this.session.revision,
      request = ++this.invoiceRequest;
    const { page = 1, ...scope } = filters;
    const [invoices, summary] = await Promise.all([
      this.api.get<FinancePage<Invoice>>(this.path('invoices', { page, ...scope })),
      this.api.get<Envelope<InvoiceSummary>>(this.path('invoices/summary', scope)),
    ]);
    if (revision !== this.session.revision || request !== this.invoiceRequest) return;
    this.invoiceState.set(invoices.data);
    this.invoiceMeta.set(invoices.meta);
    this.summary.set(summary.data);
  }
  async loadPayments(filters: PaymentFilters = {}): Promise<void> {
    this.synchronizeContext();
    const revision = this.session.revision,
      request = ++this.paymentRequest;
    const result = await this.api.get<FinancePage<PaymentRecord>>(
      this.path('payments', { page: 1, ...filters }),
    );
    if (revision !== this.session.revision || request !== this.paymentRequest) return;
    this.paymentState.set(result.data);
    this.paymentMeta.set(result.meta);
  }
  lookupStudents(page = 1, search = ''): Promise<FinancePage<StudentLookup>> {
    return this.api.get(this.path('students', { page, search }));
  }
  async details(id: string): Promise<Invoice> {
    return (await this.api.get<Envelope<Invoice>>(`invoices/${encodeURIComponent(id)}`)).data;
  }
  getStudentInvoices(studentId: string): Invoice[] {
    return this.invoices().filter((i) => i.studentId === studentId);
  }
  getStudentPayments(studentId: string): PaymentRecord[] {
    return this.payments().filter((p) => p.studentId === studentId);
  }

  async addInvoice(
    studentId: string,
    type: InvoiceType,
    description: string,
    amount: number,
    dueDate: string,
  ): Promise<Invoice> {
    if (
      !/^[1-9][0-9]*$/.test(studentId) ||
      type !== 'tuition' ||
      description.trim().length < 3 ||
      !validInvoiceDate(dueDate)
    ) {
      throw new Error('Select an actual student ID, tuition type, description and valid date.');
    }
    return this.postOnce<Invoice>('invoices', {
      studentId,
      type,
      description: description.trim(),
      amount: financeAmount(amount),
      dueDate,
    });
  }
  async updateInvoice(
    id: string,
    input: { description: string; amount: number; dueDate: string },
  ): Promise<Invoice> {
    this.assertUnpaid(id);
    if (input.description.trim().length < 3 || !validInvoiceDate(input.dueDate))
      throw new Error('Enter a description and valid date.');
    const result = await this.api.patch<Envelope<Invoice>>(`invoices/${encodeURIComponent(id)}`, {
      ...input,
      description: input.description.trim(),
      amount: financeAmount(input.amount),
    });
    this.replace(result.data);
    return result.data;
  }
  async cancelInvoice(id: string): Promise<Invoice> {
    this.assertUnpaid(id);
    const result = await this.api.post<Envelope<Invoice>>(
      `invoices/${encodeURIComponent(id)}/cancel`,
      {},
    );
    this.replace(result.data);
    return result.data;
  }
  async markAsPaid(
    id: string,
    method: InvoicePaymentMethod = 'demo-manual',
    reference: string | null = null,
  ): Promise<PaymentRecord> {
    this.assertUnpaid(id);
    const revision = this.session.revision;
    const payment = await this.postOnce<PaymentRecord>(
      `invoices/${encodeURIComponent(id)}/payments`,
      { method, reference: reference?.trim() || null },
    );
    if (revision === this.session.revision) {
      this.invoiceState.update((items) =>
        items.map((i) =>
          i.id === id
            ? { ...i, status: 'paid', canPay: false, canEdit: false, canCancel: false, payment }
            : i,
        ),
      );
    }
    return payment;
  }
  private assertUnpaid(id: string): void {
    const invoice = this.invoices().find((i) => i.id === id);
    if (!invoice || invoice.status !== 'unpaid' || invoice.type !== 'tuition' || invoice.protected)
      throw new Error('Only unpaid, unlinked tuition invoices can be changed or paid.');
  }
  private replace(invoice: Invoice): void {
    this.invoiceState.update((items) => items.map((i) => (i.id === invoice.id ? invoice : i)));
  }
  private async postOnce<T>(path: string, body: unknown): Promise<T> {
    const signature = JSON.stringify([this.session.user()?.id, path, body]);
    const key = this.keys.get(signature) ?? crypto.randomUUID();
    this.keys.set(signature, key);
    const result = await this.api.post<Envelope<T>>(path, body, true, { 'Idempotency-Key': key });
    this.keys.delete(signature);
    return result.data;
  }
}
export function validInvoiceDate(date: string): boolean {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(date)) return false;
  const [year, month, day] = date.split('-').map(Number);
  const parsed = new Date(Date.UTC(year, month - 1, day));
  return (
    parsed.getUTCFullYear() === year &&
    parsed.getUTCMonth() === month - 1 &&
    parsed.getUTCDate() === day
  );
}
