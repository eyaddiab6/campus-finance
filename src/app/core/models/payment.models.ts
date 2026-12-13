/** Read-only receipt from the permanent invoice ledger or original meal wallet purchase. */
export type InvoicePaymentMethod = 'demo-manual' | 'cash' | 'bank-transfer';
export interface PaymentRecord {
  id: string;
  source: 'invoice-payment' | 'meal-plan-wallet';
  invoiceId: string | null;
  studentId: string;
  amount: number;
  description: string;
  currency: 'EGP';
  paidAt: string;
  recordedBy: string | null;
  method: InvoicePaymentMethod | 'wallet';
  reference: string | null;
  subscriptionId: string | null;
  planId: string | null;
  planName: string | null;
}
