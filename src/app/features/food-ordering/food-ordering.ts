import { CommonModule } from '@angular/common';
import { FoodCart } from './food-cart';
import { ChangeDetectorRef, Component, inject } from '@angular/core';
import { Auth } from '../../core/services/auth';
import { FoodItem, User } from '../../core/models/campus.models';
import { CartLine, FoodStoreService } from '../../core/services/food-store.service';
import { emptyPageMeta } from '../../core/models/pagination.models';
import { financeError } from '../../core/services/finance.service';

@Component({
  selector: 'app-food-ordering',
  imports: [FoodCart, CommonModule],
  templateUrl: './food-ordering.html',
  styleUrl: './food-ordering.scss',
})
export class FoodOrdering {
  private readonly auth = inject(Auth);
  private readonly changeDetector = inject(ChangeDetectorRef);
  catalogMeta = emptyPageMeta();
  orderMeta = emptyPageMeta();
  categoryOptions: string[] = [];
  loading = true;
  catalogLoading = false;
  ordersLoading = false;
  cartBusy = false;
  private catalogRequest = 0;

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
    return ['All', ...this.categoryOptions];
  }

  get filteredItems(): FoodItem[] {
    return this.catalog;
  }

  async setSearch(value: string): Promise<void> {
    this.searchTerm = value;
    await this.changeCatalogPage(1);
  }

  async setCategory(value: string): Promise<void> {
    this.selectedCategory = value;
    await this.changeCatalogPage(1);
  }

  async addItem(item: FoodItem): Promise<void> {
    if (this.cartBusy || this.checkoutInProgress || this.loading) return;
    this.cartBusy = true;
    this.message = '';
    this.error = '';

    try {
      await this.foodStore.addToCart(item.id);
      await this.refreshCart();
    } catch (error) {
      this.error = financeError(error);
    } finally {
      this.cartBusy = false;
      this.changeDetector.markForCheck();
    }
  }

  async changeQuantity(foodItemId: string, quantity: number): Promise<void> {
    if (this.cartBusy || this.checkoutInProgress || this.loading) return;
    this.cartBusy = true;
    this.message = '';
    this.error = '';

    try {
      await this.foodStore.setQuantity(foodItemId, quantity);
      await this.refreshCart();
    } catch (error) {
      this.error = financeError(error);
    } finally {
      this.cartBusy = false;
      this.changeDetector.markForCheck();
    }
  }

  async removeItem(foodItemId: string): Promise<void> {
    if (this.cartBusy || this.checkoutInProgress || this.loading) return;
    this.cartBusy = true;
    this.error = '';
    try {
      await this.foodStore.removeFromCart(foodItemId);
      await this.refreshCart();
    } catch (error) {
      this.error = financeError(error);
    } finally {
      this.cartBusy = false;
      this.changeDetector.markForCheck();
    }
  }

  async checkout(): Promise<void> {
    if (this.checkoutInProgress || this.cartBusy || this.loading) return;
    this.message = '';
    this.error = '';

    if (!this.currentUser) {
      this.error = 'Please sign in with a student account.';
      return;
    }

    this.checkoutInProgress = true;
    try {
      const result = await this.foodStore.checkout(this.currentUser);
      if (result.success === false) {
        this.error = result.message;
        return;
      }
      this.message = `Order ${result.order.id} placed successfully.`;
      const refreshes = await Promise.allSettled([this.refreshCart(), this.refreshOrders(1)]);
      if (refreshes.some((result) => result.status === 'rejected'))
        this.error = 'Order is confirmed, but some details could not be refreshed. Please reload.';
    } catch (error) {
      this.error = financeError(error);
    } finally {
      this.checkoutInProgress = false;
      this.changeDetector.markForCheck();
    }
  }

  private async load(): Promise<void> {
    try {
      const results = await Promise.allSettled([
        this.loadCatalog(),
        this.refreshCart(),
        this.refreshOrders(),
      ]);
      if (results.some((result) => result.status === 'rejected'))
        this.error = 'Unable to load cafeteria details. Please retry.';
    } catch {
      this.error = 'Unable to load the cafeteria menu.';
    } finally {
      this.loading = false;
      this.changeDetector.markForCheck();
    }
  }
  async changeCatalogPage(page: number): Promise<void> {
    if (page < 1) return;
    try {
      await this.loadCatalog(page);
    } catch (error) {
      this.error = financeError(error);
      this.changeDetector.markForCheck();
    }
  }
  async changeOrderPage(page: number): Promise<void> {
    if (this.ordersLoading || page < 1 || page > this.orderMeta.last_page) return;
    try {
      await this.refreshOrders(page);
    } catch (error) {
      this.error = financeError(error);
      this.changeDetector.markForCheck();
    }
  }
  private async loadCatalog(page = 1): Promise<void> {
    const request = ++this.catalogRequest;
    this.catalogLoading = true;
    try {
      const result = await this.foodStore.getCatalogPage(
        page,
        this.searchTerm.trim(),
        this.selectedCategory,
      );
      if (request !== this.catalogRequest) return;
      this.catalog = result.data;
      this.catalogMeta = result.meta;
      this.categoryOptions = result.meta.categories ?? [];
    } catch (error) {
      if (request === this.catalogRequest) throw error;
    } finally {
      if (request === this.catalogRequest) {
        this.catalogLoading = false;
        this.changeDetector.markForCheck();
      }
    }
  }
  private async refreshCart(): Promise<void> {
    const result = await this.foodStore.getCartState();
    this.cart = result.items;
    this.cartTotal = result.total;
  }
  private async refreshOrders(page = 1): Promise<void> {
    this.ordersLoading = true;
    try {
      const result = await this.foodStore.getOrdersPage(page);
      this.orders = result.data;
      this.orderMeta = result.meta;
    } finally {
      this.ordersLoading = false;
      this.changeDetector.markForCheck();
    }
  }
}
