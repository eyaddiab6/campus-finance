import { Injectable } from '@angular/core';
import { MealPlan, MealSubscription, User } from '../models/campus.models';
import { Api } from './api';
import { monitoring } from './monitoring';
import { environment } from '../../../environments/environment';
import { ApiPage } from '../models/pagination.models';
export type SubscriptionPage = ApiPage<MealSubscription> & {
  currentSubscription: MealSubscription | null;
};
interface Envelope<T> {
  data: T;
}
export type MealPlanResult =
  { success: true; subscription: MealSubscription } | { success: false; message: string };
@Injectable({ providedIn: 'root' })
export class MealPlanService {
  private pendingActivation?: { studentId: string; planId: string; key: string };
  constructor(private readonly api: Api) {}
  async getPlans(): Promise<MealPlan[]> {
    return (await this.api.get<Envelope<MealPlan[]>>('meal-plans')).data;
  }
  async getSubscriptionHistory(): Promise<MealSubscription[]> {
    return this.api.getAll<MealSubscription>('meal-subscriptions');
  }
  getSubscriptionPage(page = 1): Promise<SubscriptionPage> {
    return this.api.get(`meal-subscriptions?page=${page}`);
  }
  async activatePlan(user: User, id: string): Promise<MealPlanResult> {
    if (user.role !== 'student')
      return { success: false, message: 'Only students can activate a meal plan.' };
    if (this.pendingActivation?.studentId !== user.id || this.pendingActivation.planId !== id) {
      this.pendingActivation = { studentId: user.id, planId: id, key: crypto.randomUUID() };
    }
    const request = this.pendingActivation;
    const start = performance.now();
    try {
      const response = await this.api.post<Envelope<MealSubscription>>(
        `meal-plans/${encodeURIComponent(id)}/subscribe`,
        {},
        true,
        { 'Idempotency-Key': request.key },
      );
      if (this.pendingActivation === request) this.pendingActivation = undefined;
      monitoring.duration('MealPlanActivationCompleted', performance.now() - start, 'success');
      return { success: true, subscription: response.data };
    } catch (e) {
      monitoring.duration('MealPlanActivationCompleted', performance.now() - start, 'error');
      return {
        success: false,
        message:
          (e as { error?: { message?: string } }).error?.message ?? 'Could not activate plan.',
      };
    }
  }
  async cancel(id: string): Promise<void> {
    await this.api.delete(`meal-subscriptions/${encodeURIComponent(id)}`);
  }
}
