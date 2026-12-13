import { Injectable } from '@angular/core';
import { Wallet, WalletTransaction } from '../models/campus.models';
import { Api } from './api';

interface Envelope<T> {
  data: T;
  meta?: { current_page: number; last_page: number };
}
export interface WalletTransactionPage {
  items: WalletTransaction[];
  page: number;
  lastPage: number;
}
@Injectable({ providedIn: 'root' })
export class WalletService {
  private pendingTopUp?: { studentId: string; amount: number; key: string };
  constructor(private readonly api: Api) {}
  async getWallet(
    studentId?: string,
  ): Promise<(Wallet & { spent: number; received: number; weeklySpent: number }) | undefined> {
    const response =
      await this.api.get<
        Envelope<Wallet & { spent: number; received: number; weeklySpent: number }>
      >('wallet');
    return response.data;
  }
  async getTransactions(
    _studentId?: string,
    filters: { type?: string; from?: string; to?: string; page?: number } = {},
  ): Promise<WalletTransactionPage> {
    const page = filters.page ?? 1;
    const params = new URLSearchParams(
      Object.entries({ ...filters, page }).filter(([, v]) => !!v) as [string, string][],
    ).toString();
    const result = await this.api.get<
      Envelope<WalletTransaction[]> & { meta: { current_page: number; last_page: number } }
    >(`wallet/transactions?${params}`);
    return { items: result.data, page: result.meta.current_page, lastPage: result.meta.last_page };
  }
  async topUp(studentId: string, amount: number): Promise<void> {
    if (
      !this.pendingTopUp ||
      this.pendingTopUp.studentId !== studentId ||
      this.pendingTopUp.amount !== amount
    ) {
      this.pendingTopUp = { studentId, amount, key: crypto.randomUUID() };
    }
    const request = this.pendingTopUp;
    await this.api.post('wallet/top-ups', { amount, idempotencyKey: request.key });
    if (this.pendingTopUp === request) this.pendingTopUp = undefined;
  }
  async getTotals(
    studentId?: string,
  ): Promise<{ spent: number; received: number; weeklySpent: number }> {
    const w = await this.getWallet(studentId);
    return { spent: w?.spent ?? 0, received: w?.received ?? 0, weeklySpent: w?.weeklySpent ?? 0 };
  }
}
