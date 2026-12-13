import { CommonModule } from '@angular/common';
import { ChangeDetectorRef, Component, inject } from '@angular/core';
import { Auth } from '../../core/services/auth';
import {
  MealPlan,
  MealSubscription,
  User,
  WalletTransaction,
} from '../../core/models/campus.models';
import { MealPlanService } from '../../core/services/meal-plan.service';
import { WalletService } from '../../core/services/wallet.service';
import { emptyPageMeta } from '../../core/models/pagination.models';

@Component({
  selector: 'app-meal-plans',
  imports: [CommonModule],
  templateUrl: './meal-plans.html',
  styleUrl: './meal-plans.scss',
})
export class MealPlans {
  private readonly auth = inject(Auth);
  private readonly walletService = inject(WalletService);
  private readonly changeDetector = inject(ChangeDetectorRef);

  get currentUser(): User | undefined {
    const user = this.auth.currentUser();
    return user?.role === 'student' ? user : undefined;
  }
  plans: MealPlan[] = [];

  currentSubscription: MealSubscription | undefined;
  subscriptionHistory: MealSubscription[] = [];
  message = '';
  error = '';
  loading = true;
  paymentInProgress = false;
  cancellationInProgress = false;
  walletBalance: number | null = null;
  walletTransactions: WalletTransaction[] = [];
  historyMeta = emptyPageMeta();
  historyLoading = false;

  constructor(private readonly mealPlanService: MealPlanService) {
    void this.load();
  }

  get currentPlan(): MealPlan | undefined {
    return (
      this.currentSubscription?.plan ??
      this.plans.find((plan) => plan.id === this.currentSubscription?.mealPlanId)
    );
  }

  async activate(plan: MealPlan): Promise<void> {
    if (
      this.loading ||
      this.paymentInProgress ||
      this.cancellationInProgress ||
      this.currentSubscription
    )
      return;
    this.message = '';
    this.error = '';

    if (!this.currentUser) {
      this.error = 'Please sign in with a student account.';
      this.changeDetector.markForCheck();
      return;
    }

    this.paymentInProgress = true;
    this.changeDetector.markForCheck();
    try {
      const result = await this.mealPlanService.activatePlan(this.currentUser, plan.id);
      if (result.success === false) {
        this.error = result.message;
        return;
      }
      const subscription = result.subscription;
      this.currentSubscription = subscription.status === 'active' ? subscription : undefined;
      this.subscriptionHistory = [
        subscription,
        ...this.subscriptionHistory.filter((item) => item.id !== subscription.id),
      ];
      this.message =
        subscription.status === 'active'
          ? `Wallet payment completed. ${plan.name} is active.`
          : 'Your previous wallet payment is confirmed. This subscription has ended; review its history before renewing.';
      const refreshes = await Promise.allSettled([
        this.refreshSubscriptions(1),
        this.refreshWallet(),
      ]);
      if (refreshes.some((refresh) => refresh.status === 'rejected')) {
        this.error =
          'Payment is confirmed, but some details could not be refreshed. Please reload the page.';
      }
    } catch {
      this.error =
        'Payment could not be confirmed. Please retry the same plan to check the existing request.';
    } finally {
      this.paymentInProgress = false;
      this.changeDetector.markForCheck();
    }
  }

  getPlanName(mealPlanId: string): string {
    return (
      this.subscriptionHistory.find(
        (subscription) => subscription.mealPlanId === mealPlanId && subscription.plan,
      )?.plan?.name ??
      this.plans.find((plan) => plan.id === mealPlanId)?.name ??
      'Unknown meal plan'
    );
  }

  async cancel(subscription: MealSubscription): Promise<void> {
    if (this.paymentInProgress || this.cancellationInProgress) return;
    this.error = '';
    this.cancellationInProgress = true;
    this.changeDetector.markForCheck();
    try {
      await this.mealPlanService.cancel(subscription.id);
      this.message = 'Subscription cancelled.';
      if (this.currentSubscription?.id === subscription.id) this.currentSubscription = undefined;
      try {
        await this.refreshSubscriptions();
      } catch {
        this.error =
          'Cancellation is confirmed, but history could not be refreshed. Please reload.';
      }
    } catch {
      this.error = 'Could not cancel the subscription.';
    } finally {
      this.cancellationInProgress = false;
      this.changeDetector.markForCheck();
    }
  }
  private async load(): Promise<void> {
    try {
      const results = await Promise.allSettled([
        this.mealPlanService.getPlans().then((plans) => {
          this.plans = plans;
        }),
        this.refreshSubscriptions(),
        this.refreshWallet(),
      ]);
      if (results.some((result) => result.status === 'rejected')) {
        this.error = 'Unable to load meal plans or wallet details.';
      }
    } catch {
      this.error = 'Unable to load meal plans or wallet details.';
    } finally {
      this.loading = false;
      this.changeDetector.markForCheck();
    }
  }
  async changeHistoryPage(page: number): Promise<void> {
    if (
      this.loading ||
      this.historyLoading ||
      this.paymentInProgress ||
      this.cancellationInProgress ||
      page < 1 ||
      page > this.historyMeta.last_page
    )
      return;
    this.error = '';
    try {
      await this.refreshSubscriptions(page);
    } catch {
      this.error = 'Unable to load subscription history.';
      this.changeDetector.markForCheck();
    }
  }
  private async refreshSubscriptions(page = this.historyMeta.current_page): Promise<void> {
    if (!this.currentUser) return;
    this.historyLoading = true;
    try {
      const result = await this.mealPlanService.getSubscriptionPage(page);
      this.subscriptionHistory = result.data;
      this.historyMeta = result.meta;
      this.currentSubscription = result.currentSubscription ?? undefined;
    } finally {
      this.historyLoading = false;
      this.changeDetector.markForCheck();
    }
  }

  private async refreshWallet(): Promise<void> {
    if (!this.currentUser) return;
    const [wallet, transactions] = await Promise.all([
      this.walletService.getWallet(this.currentUser.id),
      this.walletService.getTransactions(this.currentUser.id),
    ]);
    this.walletBalance = wallet?.balance ?? null;
    this.walletTransactions = transactions.items;
  }
}
