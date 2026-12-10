import { CommonModule } from '@angular/common';
import { Component } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { FoodItem, FoodOrder, OrderStatus } from '../../core/models/campus.models';
import { FoodStoreService } from '../../core/services/food-store.service';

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

  readonly statuses: OrderStatus[] = ['pending', 'preparing', 'ready', 'completed', 'cancelled'];

  constructor(private readonly foodStore: FoodStoreService) {
    void this.refresh();
  }

  // Re-read shared service on change detection; checkout and staff use ONE ledger.
  get orders(): ManagedOrder[] {
    return this.orderState;
  }

  get filteredOrders(): ManagedOrder[] {
    const search = this.searchText.trim().toLowerCase();
    return this.orders.filter(
      (order) =>
        (this.selectedStatus === 'all' || order.status === this.selectedStatus) &&
        (!search ||
          order.id.toLowerCase().includes(search) ||
          order.studentId.toLowerCase().includes(search) ||
          order.studentName.toLowerCase().includes(search)),
    );
  }

  get totalOrders(): number {
    return this.orders.length;
  }
  get pendingOrders(): number {
    return this.orders.filter((order) => order.status === 'pending').length;
  }
  get activeOrders(): number {
    return this.orders.filter((order) => order.status === 'preparing' || order.status === 'ready')
      .length;
  }
  get completedRevenue(): number {
    return this.orders
      .filter((order) => order.status === 'completed')
      .reduce((sum, order) => sum + order.totalAmount, 0);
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
    try {
      await this.foodStore.updateOrderStatus(order.id, status);
      this.message = `Order ${order.id} updated to ${status}.`;
      await this.refresh();
    } catch {
      this.message = `Cannot change order ${order.id} from ${order.status} to ${status}.`;
    }
  }

  async cancelOrder(order: ManagedOrder): Promise<void> {
    try {
      await this.foodStore.updateOrderStatus(order.id, 'cancelled');
      this.message = `Order ${order.id} cancelled successfully.`;
      await this.refresh();
    } catch {
      this.message = `Order ${order.id} cannot be cancelled.`;
    }
  }

  private async refresh(): Promise<void> {
    try {
      this.foodItems = await this.foodStore.getCatalog();
      this.orderState = (await this.foodStore.getOrders()).map((order) => ({
        ...order,
        studentName: (order as FoodOrder & { studentName?: string }).studentName ?? order.studentId,
      }));
    } catch {
      this.message = 'Unable to load cafeteria orders.';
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
