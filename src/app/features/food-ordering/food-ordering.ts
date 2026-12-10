import { CommonModule } from '@angular/common';
import { Component, inject } from '@angular/core';
import { Auth } from '../../core/services/auth';
import { FoodItem, User } from '../../core/models/campus.models';
import { CartLine, FoodStoreService } from '../../core/services/food-store.service';

@Component({
  selector: 'app-food-ordering',
  imports: [CommonModule],
  templateUrl: './food-ordering.html',
  styleUrl: './food-ordering.scss',
})
export class FoodOrdering {
  private readonly auth = inject(Auth);

  catalog: FoodItem[] = [];
  get currentUser(): User | undefined {
    const user = this.auth.currentUser();
    return user?.role === 'student' ? user : undefined;
  }

  searchTerm = '';
  selectedCategory = 'All';
  cart: CartLine[] = [];
  cartTotal = 0;
  message = '';
  error = '';
  orders: import('../../core/models/campus.models').FoodOrder[] = [];
  checkoutInProgress = false;

  constructor(private readonly foodStore: FoodStoreService) {
    void this.load();
  }

  get categories(): string[] {
    return ['All', ...new Set(this.catalog.map((item) => item.category))];
  }

  get filteredItems(): FoodItem[] {
    const normalizedSearch = this.searchTerm.trim().toLowerCase();

    return this.catalog.filter((item) => {
      const matchesCategory =
        this.selectedCategory === 'All' || item.category === this.selectedCategory;
      const matchesSearch =
        normalizedSearch.length === 0 ||
        item.name.toLowerCase().includes(normalizedSearch) ||
        item.category.toLowerCase().includes(normalizedSearch);

      return matchesCategory && matchesSearch;
    });
  }

  async setSearch(value: string): Promise<void> {
    this.searchTerm = value;
    await this.loadCatalog();
  }

  async setCategory(value: string): Promise<void> {
    this.selectedCategory = value;
    await this.loadCatalog();
  }

  async addItem(item: FoodItem): Promise<void> {
    this.message = '';
    this.error = '';

    try {
      await this.foodStore.addToCart(item.id);
    } catch {
      this.error = `${item.name} is currently unavailable.`;
      return;
    }

    await this.refreshCart();
  }

  async changeQuantity(foodItemId: string, quantity: number): Promise<void> {
    this.message = '';
    this.error = '';

    try {
      await this.foodStore.setQuantity(foodItemId, quantity);
    } catch {
      this.error = 'The quantity could not be updated.';
      await this.refreshCart();
      return;
    }

    await this.refreshCart();
  }

  async removeItem(foodItemId: string): Promise<void> {
    await this.foodStore.removeFromCart(foodItemId);
    await this.refreshCart();
  }

  async checkout(): Promise<void> {
    if (this.checkoutInProgress) return;
    this.message = '';
    this.error = '';

    if (!this.currentUser) {
      this.error = 'The demo student account could not be found.';
      return;
    }

    this.checkoutInProgress = true;
    let result;
    try {
      result = await this.foodStore.checkout(this.currentUser);
    } finally {
      this.checkoutInProgress = false;
    }

    if (result.success === false) {
      this.error = result.message;
      return;
    }

    this.message = `Order ${result.order.id} placed successfully.`;
    await this.refreshCart();
    await this.refreshOrders();
  }

  private async load(): Promise<void> {
    try {
      await this.loadCatalog();
      await this.refreshCart();
      await this.refreshOrders();
    } catch {
      this.error = 'Unable to load the cafeteria menu.';
    }
  }
  private async loadCatalog(): Promise<void> {
    this.catalog = await this.foodStore.getCatalog(this.searchTerm, this.selectedCategory);
  }
  private async refreshCart(): Promise<void> {
    this.cart = await this.foodStore.getCart();
    this.cartTotal = this.cart.reduce((sum, line) => sum + line.foodItem.price * line.quantity, 0);
  }
  private async refreshOrders(): Promise<void> {
    this.orders = await this.foodStore.getOrders();
  }
}
