import { Injectable } from '@angular/core';
import { MealPlan, MealSubscription, User } from '../models/campus.models';
import { Api } from './api';
import LogRocket from 'logrocket';
import { environment } from '../../../environments/environment';
interface Envelope<T> {
  data: T;
}
export type MealPlanResult =
  { success: true; subscription: MealSubscription } | { success: false; message: string };
@Injectable({ providedIn: 'root' })
export class MealPlanService {
  constructor(private readonly api: Api) {}
  async getPlans(): Promise<MealPlan[]> {
    return (await this.api.get<Envelope<MealPlan[]>>('meal-plans')).data;
  }
  async getSubscriptionHistory(): Promise<MealSubscription[]> {
    return (await this.api.get<Envelope<MealSubscription[]>>('meal-subscriptions')).data;
  }
  async activatePlan(user: User, id: string): Promise<MealPlanResult> {
    if (user.role !== 'student')
      return { success: false, message: 'Only students can activate a meal plan.' };
    const start = performance.now();
    try {
      const response = await this.api.post<Envelope<MealSubscription>>(
        `meal-plans/${encodeURIComponent(id)}/subscribe`,
        {},
      );
      if (environment.logRocketAppId)
        LogRocket.track('MealPlanActivationCompleted', {
          durationMs: Math.round(performance.now() - start),
          status: 'success',
        });
      return { success: true, subscription: response.data };
    } catch (e) {
      if (environment.logRocketAppId)
        LogRocket.track('MealPlanActivationCompleted', {
          durationMs: Math.round(performance.now() - start),
          status: 'error',
        });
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
