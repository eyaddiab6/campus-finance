import { InvoiceStatus, InvoiceType } from './campus.models';

export interface InvoiceFilters {
  page?: number;
  status?: InvoiceStatus;
  type?: InvoiceType;
  studentId?: string;
  search?: string;
}
export interface PaymentFilters {
  page?: number;
  studentId?: string;
  from?: string;
  to?: string;
  source?: 'invoice-payment' | 'meal-plan-wallet';
}
export interface InvoiceSummary {
  totalAmount: number;
  paidAmount: number;
  unpaidAmount: number;
  cancelledAmount: number;
  recordCount: number;
}
export interface StudentLookup {
  id: string;
  fullName: string;
}
