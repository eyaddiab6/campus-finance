import { Component, OnInit } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';

import {
  FoodItem,
  FoodOrder,
  OrderStatus
} from '../../core/models/campus.models';

import { MockData } from '../../core/services/mock-data';

import {
  ApiFoodOrder,
  FinanceApiService
} from '../../core/services/finance-api.service';

interface ManagedOrder extends FoodOrder {
  studentName: string;
}

@Component({
  selector: 'app-cafeteria-orders',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './cafeteria-orders.html',
  styleUrl: './cafeteria-orders.scss'
})
export class CafeteriaOrders implements OnInit {
  orders: ManagedOrder[] = [];
  foodItems: FoodItem[] = [];

  searchText = '';
  selectedStatus = 'all';

  message = '';
  errorMessage = '';
  isLoading = false;

  readonly statuses: OrderStatus[] = [
    'pending',
    'preparing',
    'ready',
    'completed',
    'cancelled'
  ];

  constructor(
    private mockData: MockData,
    private financeApi: FinanceApiService
  ) {
    this.foodItems = [...this.mockData.foodItems];
  }

  ngOnInit(): void {
    this.loadOrders();
  }

  private mapOrder(order: ApiFoodOrder): ManagedOrder {
    const student = this.mockData.users.find(
      user => user.id === order.student_id
    );

    return {
      id: String(order.id),
      studentId: order.student_id,
      studentName: student?.fullName ?? `Student ${order.student_id}`,
      items: order.items.map(item => ({
        foodItemId: item.food_item_id,
        quantity: Number(item.quantity),
        unitPrice: Number(item.unit_price)
      })),
      totalAmount: Number(order.total_amount),
      status: order.status,
      createdAt: order.created_at
    };
  }

  loadOrders(): void {
    this.isLoading = true;
    this.errorMessage = '';

    this.financeApi.getFoodOrders().subscribe({
      next: data => {
        this.orders = data.map(order => this.mapOrder(order));
        this.isLoading = false;
      },
      error: error => {
        console.error('Could not load cafeteria orders:', error);

        this.errorMessage =
          error.error?.message ??
          'Could not load orders. Check that the Laravel server is running.';

        this.isLoading = false;
      }
    });
  }

  get filteredOrders(): ManagedOrder[] {
    const search = this.searchText.toLowerCase().trim();

    return this.orders.filter(order => {
      const matchesStatus =
        this.selectedStatus === 'all' ||
        order.status === this.selectedStatus;

      const matchesSearch =
        !search ||
        order.id.toLowerCase().includes(search) ||
        order.studentId.toLowerCase().includes(search) ||
        order.studentName.toLowerCase().includes(search);

      return matchesStatus && matchesSearch;
    });
  }

  get totalOrders(): number {
    return this.orders.length;
  }

  get pendingOrders(): number {
    return this.orders.filter(
      order => order.status === 'pending'
    ).length;
  }

  get activeOrders(): number {
    return this.orders.filter(
      order => order.status === 'preparing' || order.status === 'ready'
    ).length;
  }

  get completedRevenue(): number {
    return this.orders
      .filter(order => order.status === 'completed')
      .reduce((total, order) => total + order.totalAmount, 0);
  }

  getFoodName(foodItemId: string): string {
    return this.foodItems.find(
      item => item.id === foodItemId
    )?.name ?? foodItemId;
  }

  getOrderItems(order: ManagedOrder): string {
    return order.items
      .map(item =>
        `${this.getFoodName(item.foodItemId)} × ${item.quantity}`
      )
      .join(', ');
  }

  getNextStatus(status: OrderStatus): OrderStatus | null {
    const nextStatuses: Record<OrderStatus, OrderStatus | null> = {
      pending: 'preparing',
      preparing: 'ready',
      ready: 'completed',
      completed: null,
      cancelled: null
    };

    return nextStatuses[status];
  }

  updateStatus(order: ManagedOrder, nextStatus: OrderStatus): void {
    this.message = '';
    this.errorMessage = '';

    if (!this.getNextStatus(order.status)) {
      return;
    }

    this.isLoading = true;

    this.financeApi.updateFoodOrderStatus(
      order.id,
      nextStatus
    ).subscribe({
      next: response => {
        const updatedOrder = this.mapOrder(response.order);

        this.orders = this.orders.map(item =>
          item.id === order.id ? updatedOrder : item
        );

        this.message = response.message;
        this.isLoading = false;
      },
      error: error => {
        console.error('Could not update order status:', error);

        this.errorMessage =
          error.error?.message ??
          'Could not update this order. Please try again.';

        this.isLoading = false;
      }
    });
  }

  cancelOrder(order: ManagedOrder): void {
    if (
      order.status === 'completed' ||
      order.status === 'cancelled'
    ) {
      return;
    }

    if (!confirm(`Are you sure you want to cancel order #${order.id}?`)) {
      return;
    }

    this.updateStatus(order, 'cancelled');
  }
}
