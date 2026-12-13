import { CommonModule } from '@angular/common';
import { ChangeDetectorRef, Component, inject } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { FoodItem, FoodOrder, OrderStatus } from '../../core/models/campus.models';
import { FoodStoreService } from '../../core/services/food-store.service';
import { emptyPageMeta } from '../../core/models/pagination.models';
import { financeError } from '../../core/services/finance.service';

interface ManagedOrder extends FoodOrder {
  studentName: string;
}

@Component({
  selector: 'app-cafeteria-orders',
  imports: [CommonModule, FormsModule],
  templateUrl: './cafeteria-orders.html',
  styleUrl: './cafeteria-orders.scss',
})
export class CafeteriaOrders {
  foodItems: FoodItem[] = [];
  private orderState: ManagedOrder[] = [];
  searchText = '';
  selectedStatus = 'all';
  message = '';
  error = '';
  loading = true;
  busy = false;
  meta = emptyPageMeta();
  private readonly changeDetector = inject(ChangeDetectorRef);
  private summary = { totalOrders: 0, pendingOrders: 0, activeOrders: 0, completedRevenue: 0 };

  readonly statuses: OrderStatus[] = ['pending', 'preparing', 'ready', 'completed', 'cancelled'];

  constructor(private readonly foodStore: FoodStoreService) {
    void this.refresh();
  }

  // Re-read shared service on change detection; checkout and staff use ONE ledger.
  get orders(): ManagedOrder[] {
    return this.orderState;
  }

  get filteredOrders(): ManagedOrder[] {
    return this.orders;
  }

  get totalOrders(): number {
    return this.summary.totalOrders;
  }
  get pendingOrders(): number {
    return this.summary.pendingOrders;
  }
  get activeOrders(): number {
    return this.summary.activeOrders;
  }
  get completedRevenue(): number {
    return this.summary.completedRevenue;
  }

  getFoodName(foodItemId: string): string {
    return this.foodItems.find((item) => item.id === foodItemId)?.name ?? foodItemId;
  }

  getOrderItems(order: ManagedOrder): string {
    return order.items
      .map((item) => `${item.name ?? this.getFoodName(item.foodItemId)} × ${item.quantity}`)
      .join(', ');
  }

  async updateStatus(order: ManagedOrder, status: OrderStatus): Promise<void> {
    if (this.busy || this.loading) return;
    this.busy = true;
    this.error = '';
    this.message = '';
    try {
      await this.foodStore.updateOrderStatus(order.id, status);
      this.message = `Order ${order.id} updated to ${status}.`;
      await this.refresh();
    } catch (error) {
      this.error = financeError(error);
    } finally {
      this.busy = false;
      this.changeDetector.markForCheck();
    }
  }

  async cancelOrder(order: ManagedOrder): Promise<void> {
    await this.updateStatus(order, 'cancelled');
  }
  async applyFilters(): Promise<void> {
    if (this.loading || this.busy) return;
    await this.refresh(1);
  }
  async changePage(page: number): Promise<void> {
    if (this.loading || this.busy || page < 1 || page > this.meta.last_page) return;
    await this.refresh(page);
  }
  private async refresh(page = this.meta.current_page): Promise<void> {
    this.loading = true;
    this.error = '';
    try {
      const filters = {
        search: this.searchText.trim() || undefined,
        status: this.selectedStatus === 'all' ? undefined : this.selectedStatus,
      };
      const [result, summary] = await Promise.all([
        this.foodStore.getOrdersPage(page, filters),
        this.foodStore.getOrderSummary(filters),
      ]);
      this.meta = result.meta;
      this.summary = summary;
      this.orderState = result.data.map((order) => ({
        ...order,
        studentName: (order as FoodOrder & { studentName?: string }).studentName ?? order.studentId,
      }));
      if (page > result.meta.last_page) {
        await this.refresh(result.meta.last_page);
      }
    } catch (error) {
      this.error = this.message
        ? 'Order update is confirmed, but the queue could not be refreshed. Please reload.'
        : financeError(error);
    } finally {
      this.loading = false;
      this.changeDetector.markForCheck();
    }
  }

  getNextStatus(status: OrderStatus): OrderStatus | null {
    const transitions: Record<OrderStatus, OrderStatus | null> = {
      pending: 'preparing',
      preparing: 'ready',
      ready: 'completed',
      completed: null,
      cancelled: null,
    };
    return transitions[status];
  }
}
