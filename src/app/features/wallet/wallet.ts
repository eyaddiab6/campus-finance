import { CommonModule } from '@angular/common';
import { ChangeDetectorRef, Component, inject } from '@angular/core';
import { Auth } from '../../core/services/auth';
import { FormControl, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { WalletTransaction } from '../../core/models/campus.models';
import { WalletService } from '../../core/services/wallet.service';

@Component({
  selector: 'app-wallet',
  imports: [CommonModule, FormsModule, ReactiveFormsModule],
  templateUrl: './wallet.html',
  styleUrl: './wallet.scss',
})
export class Wallet {
  private readonly auth = inject(Auth);
  private readonly changeDetector = inject(ChangeDetectorRef);
  historyLoading = false;

  private get studentId(): string {
    const user = this.auth.currentUser();
    return user?.role === 'student' ? user.id : '';
  }

  readonly topUpAmount = new FormControl<number | null>(null, [
    Validators.required,
    Validators.min(0.01),
    Validators.max(100000),
    Validators.pattern(/^\d+(\.\d{1,2})?$/),
  ]);

  balance = 0;
  spent = 0;
  received = 0;
  weeklySpent = 0;
  transactions: WalletTransaction[] = [];
  transactionPage = 1;
  lastTransactionPage = 1;
  dateFrom = '';
  dateTo = '';
  transactionType = '';
  message = '';
  error = '';
  topUpInProgress = false;

  constructor(private readonly walletService: WalletService) {
    void this.refresh();
  }

  async addFunds(): Promise<void> {
    if (this.topUpInProgress) return;
    this.message = '';
    this.error = '';

    if (this.topUpAmount.invalid || this.topUpAmount.value === null) {
      this.topUpAmount.markAsTouched();
      this.error = 'Enter an amount greater than zero.';
      return;
    }

    this.topUpInProgress = true;
    try {
      await this.walletService.topUp(this.studentId, this.topUpAmount.value);
    } catch {
      this.error = 'We could not add funds to this wallet.';
      return;
    } finally {
      this.topUpInProgress = false;
    }

    this.message = 'Funds added successfully.';
    this.topUpAmount.reset();
    await this.refresh();
  }

  private async refresh(): Promise<void> {
    this.historyLoading = true;
    try {
      const wallet = await this.walletService.getWallet(this.studentId);
      this.balance = wallet?.balance ?? 0;
      const totals = await this.walletService.getTotals(this.studentId);
      this.spent = totals.spent;
      this.received = totals.received;
      this.weeklySpent = totals.weeklySpent;
      const result = await this.walletService.getTransactions(this.studentId, this.filters());
      this.transactions = result.items;
      this.transactionPage = result.page;
      this.lastTransactionPage = result.lastPage;
    } catch {
      this.error = 'Unable to load wallet details. Please sign in again.';
    } finally {
      this.historyLoading = false;
      this.changeDetector.markForCheck();
    }
  }
  async applyFilters(): Promise<void> {
    if (this.historyLoading) return;
    if (this.dateFrom && this.dateTo && this.dateFrom > this.dateTo) {
      this.error = 'Start date must be before end date.';
      return;
    }
    this.historyLoading = true;
    try {
      const result = await this.walletService.getTransactions(this.studentId, this.filters());
      this.transactions = result.items;
      this.transactionPage = result.page;
      this.lastTransactionPage = result.lastPage;
      this.error = '';
    } catch {
      this.error = 'Unable to filter wallet transactions.';
    } finally {
      this.historyLoading = false;
      this.changeDetector.markForCheck();
    }
  }
  async loadMoreTransactions(): Promise<void> {
    if (this.historyLoading || this.transactionPage >= this.lastTransactionPage) return;
    this.historyLoading = true;
    try {
      const result = await this.walletService.getTransactions(this.studentId, {
        ...this.filters(),
        page: this.transactionPage + 1,
      });
      this.transactions = [...this.transactions, ...result.items];
      this.transactionPage = result.page;
    } catch {
      this.error = 'Unable to load older transactions.';
    } finally {
      this.historyLoading = false;
      this.changeDetector.markForCheck();
    }
  }
  private filters(): { type?: string; from?: string; to?: string } {
    return {
      type: this.transactionType || undefined,
      from: this.dateFrom || undefined,
      to: this.dateTo || undefined,
    };
  }
}
