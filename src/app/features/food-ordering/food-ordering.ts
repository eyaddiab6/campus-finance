import { Component } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';

import { FoodItem, User } from '../../core/models/campus.models';
import { MockData } from '../../core/services/mock-data';
import { FinanceApiService } from '../../core/services/finance-api.service';

interface CartItem {
  foodItem: FoodItem;
  quantity: number;
}

@Component({
  selector: 'app-food-ordering',
  standalone: true,
  imports: [CommonModule, FormsModule],
  templateUrl: './food-ordering.html',
  styleUrl: './food-ordering.scss'
})
export class FoodOrdering {
  students: User[] = [];
  foodItems: FoodItem[] = [];
  cart: CartItem[] = [];

  selectedStudentId = '';
  message = '';
  errorMessage = '';
  isSubmitting = false;

  constructor(
    private mockData: MockData,
    private financeApi: FinanceApiService
  ) {
    this.students = this.mockData.users.filter(
      user => user.role === 'student'
    );

    this.foodItems = [...this.mockData.foodItems];

    if (this.students.length > 0) {
      this.selectedStudentId = this.students[0].id;
    }
  }

  get selectedStudent(): User | undefined {
    return this.students.find(
      student => student.id === this.selectedStudentId
    );
  }

  get cartCount(): number {
    return this.cart.reduce(
      (total, item) => total + item.quantity,
      0
    );
  }

  get cartTotal(): number {
    return this.cart.reduce(
      (total, item) => total + item.foodItem.price * item.quantity,
      0
    );
  }

  getQuantity(foodItemId: string): number {
    return this.cart.find(
      item => item.foodItem.id === foodItemId
    )?.quantity ?? 0;
  }

  addToCart(foodItem: FoodItem): void {
    this.message = '';
    this.errorMessage = '';

    if (!foodItem.available) {
      this.errorMessage = 'This food item is currently unavailable.';
      return;
    }

    const existingItem = this.cart.find(
      item => item.foodItem.id === foodItem.id
    );

    if (existingItem) {
      existingItem.quantity++;
    } else {
      this.cart.push({
        foodItem,
        quantity: 1
      });
    }
  }

  removeFromCart(foodItemId: string): void {
    const existingItem = this.cart.find(
      item => item.foodItem.id === foodItemId
    );

    if (!existingItem) {
      return;
    }

    existingItem.quantity--;

    if (existingItem.quantity <= 0) {
      this.cart = this.cart.filter(
        item => item.foodItem.id !== foodItemId
      );
    }
  }

  clearCart(): void {
    this.cart = [];
    this.message = '';
    this.errorMessage = '';
  }

  placeOrder(): void {
    this.message = '';
    this.errorMessage = '';

    if (!this.selectedStudentId) {
      this.errorMessage = 'Please select a student.';
      return;
    }

    if (this.cart.length === 0) {
      this.errorMessage = 'Your cart is empty.';
      return;
    }

    this.isSubmitting = true;

    this.financeApi.createFoodOrder({
      student_id: this.selectedStudentId,
      items: this.cart.map(item => ({
        food_item_id: item.foodItem.id,
        quantity: item.quantity,
        unit_price: item.foodItem.price
      }))
    }).subscribe({
      next: response => {
        this.message =
          `Order #${response.order.id} placed successfully! ` +
          'The cafeteria can now see your order.';

        this.cart = [];
        this.isSubmitting = false;
      },
      error: error => {
        console.error('Could not place food order:', error);

        this.errorMessage =
          error.error?.message ??
          'Could not place your order. Please check that the server is running.';

        this.isSubmitting = false;
      }
    });
  }
}
