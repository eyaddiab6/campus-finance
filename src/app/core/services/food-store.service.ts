import { Injectable } from '@angular/core';
import { FoodItem, FoodOrder, OrderStatus, User } from '../models/campus.models';
import { Api } from './api';
import LogRocket from 'logrocket';
import { environment } from '../../../environments/environment';

export interface CartLine {
  foodItem: FoodItem;
  quantity: number;
}
export type CheckoutResult =
  { success: true; order: FoodOrder } | { success: false; message: string };
interface Envelope<T> {
  data: T;
}
@Injectable({ providedIn: 'root' })
export class FoodStoreService {
  private pendingCheckoutKey?: string;
  constructor(private readonly api: Api) {}
  async getCatalog(search = '', category = 'All'): Promise<FoodItem[]> {
    const q = new URLSearchParams();
    if (search) q.set('search', search);
    if (category !== 'All') q.set('category', category);
    return (await this.api.get<Envelope<FoodItem[]>>(`food-items?${q}`)).data;
  }
  async getCart(): Promise<CartLine[]> {
    return (await this.api.get<Envelope<{ items: CartLine[]; total: number }>>('cart')).data.items;
  }
  async getCartTotal(): Promise<number> {
    return (await this.api.get<Envelope<{ items: CartLine[]; total: number }>>('cart')).data.total;
  }
  async addToCart(id: string, quantity = 1): Promise<boolean> {
    await this.api.post(`cart/items/${encodeURIComponent(id)}`, { quantity });
    this.pendingCheckoutKey = undefined;
    return true;
  }
  async setQuantity(id: string, quantity: number): Promise<boolean> {
    await this.api.put(`cart/items/${encodeURIComponent(id)}`, { quantity });
    this.pendingCheckoutKey = undefined;
    return true;
  }
  async removeFromCart(id: string): Promise<void> {
    await this.api.delete(`cart/items/${encodeURIComponent(id)}`);
    this.pendingCheckoutKey = undefined;
  }
  async checkout(user: User): Promise<CheckoutResult> {
    if (user.role !== 'student')
      return { success: false, message: 'Only students can place cafeteria orders.' };
    const start = performance.now();
    this.pendingCheckoutKey ??= crypto.randomUUID();
    try {
      const r = await this.api.post<Envelope<FoodOrder>>('orders/checkout', {}, true, {
        'Idempotency-Key': this.pendingCheckoutKey,
      });
      this.pendingCheckoutKey = undefined;
      if (environment.logRocketAppId)
        LogRocket.track('CheckoutCompleted', {
          durationMs: Math.round(performance.now() - start),
          status: 'success',
        });
      return { success: true, order: r.data };
    } catch (e) {
      if (environment.logRocketAppId)
        LogRocket.track('CheckoutCompleted', {
          durationMs: Math.round(performance.now() - start),
          status: 'error',
        });
      const error = e as { error?: { message?: string } };
      return { success: false, message: error.error?.message ?? 'Checkout failed.' };
    }
  }
  async getOrders(): Promise<FoodOrder[]> {
    return (await this.api.get<Envelope<FoodOrder[]>>('orders')).data;
  }
  async updateOrderStatus(orderId: string, status: OrderStatus): Promise<void> {
    await this.api.patch(`orders/${encodeURIComponent(orderId)}/status`, { status });
  }
}
