import { CommonModule } from '@angular/common';
import { Component, inject } from '@angular/core';
import { Auth } from '../../core/services/auth';
import { MealPlan, MealSubscription, User } from '../../core/models/campus.models';
import { MealPlanService } from '../../core/services/meal-plan.service';

@Component({
  selector: 'app-meal-plans',
  imports: [CommonModule],
  templateUrl: './meal-plans.html',
  styleUrl: './meal-plans.scss',
})
export class MealPlans {
  private readonly auth = inject(Auth);

  get currentUser(): User | undefined {
    const user = this.auth.currentUser();
    return user?.role === 'student' ? user : undefined;
  }
  plans: MealPlan[] = [];

  currentSubscription: MealSubscription | undefined;
  subscriptionHistory: MealSubscription[] = [];
  message = '';
  error = '';

  constructor(private readonly mealPlanService: MealPlanService) {
    void this.load();
  }

  get currentPlan(): MealPlan | undefined {
    return this.plans.find((plan) => plan.id === this.currentSubscription?.mealPlanId);
  }

  async activate(plan: MealPlan): Promise<void> {
    this.message = '';
    this.error = '';

    if (!this.currentUser) {
      this.error = 'The demo student account could not be found.';
      return;
    }

    const result = await this.mealPlanService.activatePlan(this.currentUser, plan.id);

    if ('message' in result) {
      this.error = result.message;
      return;
    }

    this.message = `${plan.name} activated successfully.`;
    await this.refreshSubscriptions();
  }

  getPlanName(mealPlanId: string): string {
    return this.plans.find((plan) => plan.id === mealPlanId)?.name ?? 'Unknown meal plan';
  }

  async cancel(subscription: MealSubscription): Promise<void> {
    try {
      await this.mealPlanService.cancel(subscription.id);
      this.message = 'Subscription cancelled.';
      await this.refreshSubscriptions();
    } catch {
      this.error = 'Could not cancel the subscription.';
    }
  }
  private async load(): Promise<void> {
    try {
      this.plans = await this.mealPlanService.getPlans();
      await this.refreshSubscriptions();
    } catch {
      this.error = 'Unable to load meal plans.';
    }
  }
  private async refreshSubscriptions(): Promise<void> {
    if (!this.currentUser) return;
    this.subscriptionHistory = await this.mealPlanService.getSubscriptionHistory();
    this.currentSubscription = this.subscriptionHistory.find((s) => s.status === 'active');
  }
}
