import { Injectable } from '@angular/core';
import { FoodItem, FoodOrder, OrderStatus, User } from '../models/campus.models';
import { Api } from './api';
import { monitoring } from './monitoring';
import { environment } from '../../../environments/environment';
import { ApiPage } from '../models/pagination.models';

export interface OrderFilters {
  status?: string;
  search?: string;
  from?: string;
  to?: string;
}
export interface OrderSummary {
  totalOrders: number;
  pendingOrders: number;
  activeOrders: number;
  completedRevenue: number;
}
export interface CartState {
  items: CartLine[];
  total: number;
}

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
  private pendingCheckout?: { studentId: string; key: string };
  constructor(private readonly api: Api) {}
  async getCatalog(search = '', category = 'All'): Promise<FoodItem[]> {
    const q = new URLSearchParams();
    if (search) q.set('search', search);
    if (category !== 'All') q.set('category', category);
    return this.api.getAll<FoodItem>(`food-items?${q}`);
  }
  getCatalogPage(page = 1, search = '', category = 'All'): Promise<ApiPage<FoodItem>> {
    const query = new URLSearchParams({ page: String(page) });
    if (search) query.set('search', search);
    if (category !== 'All') query.set('category', category);
    return this.api.get(`food-items?${query}`);
  }
  async getCartState(): Promise<CartState> {
    return (await this.api.get<Envelope<CartState>>('cart')).data;
  }
  async getCart(): Promise<CartLine[]> {
    return (await this.api.get<Envelope<{ items: CartLine[]; total: number }>>('cart')).data.items;
  }
  async getCartTotal(): Promise<number> {
    return (await this.api.get<Envelope<{ items: CartLine[]; total: number }>>('cart')).data.total;
  }
  async addToCart(id: string, quantity = 1): Promise<boolean> {
    await this.api.post(`cart/items/${encodeURIComponent(id)}`, { quantity });
    this.pendingCheckout = undefined;
    return true;
  }
  async setQuantity(id: string, quantity: number): Promise<boolean> {
    await this.api.put(`cart/items/${encodeURIComponent(id)}`, { quantity });
    this.pendingCheckout = undefined;
    return true;
  }
  async removeFromCart(id: string): Promise<void> {
    await this.api.delete(`cart/items/${encodeURIComponent(id)}`);
    this.pendingCheckout = undefined;
  }
  async checkout(user: User): Promise<CheckoutResult> {
    if (user.role !== 'student')
      return { success: false, message: 'Only students can place cafeteria orders.' };
    const start = performance.now();
    if (this.pendingCheckout?.studentId !== user.id)
      this.pendingCheckout = { studentId: user.id, key: crypto.randomUUID() };
    const request = this.pendingCheckout;
    try {
      const r = await this.api.post<Envelope<FoodOrder>>('orders/checkout', {}, true, {
        'Idempotency-Key': request.key,
      });
      if (this.pendingCheckout === request) this.pendingCheckout = undefined;
      monitoring.duration('CheckoutCompleted', performance.now() - start, 'success');
      return { success: true, order: r.data };
    } catch (e) {
      monitoring.duration('CheckoutCompleted', performance.now() - start, 'error');
      const error = e as { error?: { message?: string } };
      return { success: false, message: error.error?.message ?? 'Checkout failed.' };
    }
  }
  async getOrders(): Promise<FoodOrder[]> {
    return this.api.getAll<FoodOrder>('orders');
  }
  getOrdersPage(page = 1, filters: OrderFilters = {}): Promise<ApiPage<FoodOrder>> {
    return this.api.get(this.orderPath('orders', { page, ...filters }));
  }
  async getOrderSummary(filters: OrderFilters = {}): Promise<OrderSummary> {
    return (await this.api.get<Envelope<OrderSummary>>(this.orderPath('orders/summary', filters)))
      .data;
  }
  private orderPath(path: string, filters: object): string {
    const query = new URLSearchParams();
    Object.entries(filters).forEach(([key, value]) => {
      if (value !== undefined && value !== '') query.set(key, String(value));
    });
    return path + (query.size ? '?' + query : '');
  }
  async updateOrderStatus(orderId: string, status: OrderStatus): Promise<void> {
    await this.api.patch(`orders/${encodeURIComponent(orderId)}/status`, { status });
  }
}
