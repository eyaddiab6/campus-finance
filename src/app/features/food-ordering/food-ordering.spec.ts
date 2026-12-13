import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { FoodOrdering } from './food-ordering';
import { Auth } from '../../core/services/auth';
import { FoodStoreService } from '../../core/services/food-store.service';
describe('FoodOrdering', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [FoodOrdering],
      providers: [
        {
          provide: Auth,
          useValue: {
            currentUser: signal({ id: '1', fullName: 'Student', email: 's@test', role: 'student' }),
          },
        },
        {
          provide: FoodStoreService,
          useValue: {
            getCatalog: async () => [
              { id: '1', name: 'Sandwich', category: 'Meals', price: 85, available: true },
            ],
            getCatalogPage: async () => ({
              data: [{ id: '1', name: 'Sandwich', category: 'Meals', price: 85, available: true }],
              meta: { current_page: 1, last_page: 1, total: 1, categories: ['Meals'] },
            }),
            getCartState: async () => ({ items: [], total: 0 }),
            getOrdersPage: async () => ({
              data: [],
              meta: { current_page: 1, last_page: 1, total: 0 },
            }),
            getCart: async () => [],
            getOrders: async () => [],
            addToCart: async () => true,
            setQuantity: async () => true,
            removeFromCart: async () => {},
            checkout: async () => ({ success: false, message: 'No cart' }),
          },
        },
      ],
    }).compileComponents();
  });
  it('loads the menu from the API service', async () => {
    const fixture = TestBed.createComponent(FoodOrdering);
    fixture.detectChanges();
    await fixture.whenStable();
    expect(fixture.componentInstance.catalog[0].name).toBe('Sandwich');
    fixture.destroy();
  });
  it('displays the authoritative cart total instead of floating-point multiplication', async () => {
    const service = TestBed.inject(FoodStoreService);
    const lines = [
      {
        foodItem: { id: '1', name: 'One', category: 'Meals', price: 0.1, available: true },
        quantity: 1,
      },
      {
        foodItem: { id: '2', name: 'Two', category: 'Meals', price: 0.2, available: true },
        quantity: 1,
      },
    ];
    service.getCart = async () => lines;
    (service as any).getCartState = async () => ({ items: lines, total: 0.3 });
    const fixture = TestBed.createComponent(FoodOrdering);
    fixture.detectChanges();
    await fixture.whenStable();
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(fixture.componentInstance.cartTotal).toBe(0.3);
    fixture.destroy();
  });
  it('does not show a stale search error after the latest menu search succeeds', async () => {
    const service = TestBed.inject(FoodStoreService),
      fixture = TestBed.createComponent(FoodOrdering);
    fixture.detectChanges();
    await new Promise((resolve) => setTimeout(resolve, 0));
    let rejectOld!: (error: Error) => void;
    service.getCatalogPage = (_page, search) =>
      search === 'old'
        ? new Promise((_resolve, reject) => {
            rejectOld = reject;
          })
        : Promise.resolve({
            data: [],
            meta: { current_page: 1, last_page: 1, total: 0, categories: ['Meals'] },
          });
    const old = fixture.componentInstance.setSearch('old');
    await fixture.componentInstance.setSearch('new');
    rejectOld(new Error('Old request failed'));
    await old;
    expect(fixture.componentInstance.error).toBe('');
    fixture.destroy();
  });
  it('keeps an order confirmation when refreshing the cart fails', async () => {
    const service = TestBed.inject(FoodStoreService),
      fixture = TestBed.createComponent(FoodOrdering);
    fixture.detectChanges();
    await new Promise((resolve) => setTimeout(resolve, 0));
    service.checkout = async () => ({
      success: true,
      order: {
        id: 'confirmed',
        studentId: '1',
        items: [],
        totalAmount: 0.3,
        status: 'pending',
        createdAt: '2026-12-12T00:00:00Z',
      },
    });
    service.getCartState = async () => {
      throw new Error('Offline');
    };
    await expectAsync(fixture.componentInstance.checkout()).toBeResolved();
    expect(fixture.componentInstance.message).toContain('confirmed');
    expect(fixture.componentInstance.error).toContain('could not be refreshed');
    fixture.destroy();
  });
  it('keeps checkout locked until its post-payment refresh finishes', async () => {
    const service = TestBed.inject(FoodStoreService),
      fixture = TestBed.createComponent(FoodOrdering);
    fixture.detectChanges();
    await new Promise((resolve) => setTimeout(resolve, 0));
    service.checkout = jasmine
      .createSpy()
      .and.resolveTo({ success: true, order: { id: 'confirmed' } });
    let finish!: (value: any) => void;
    service.getCartState = () => new Promise((resolve) => (finish = resolve));
    const one = fixture.componentInstance.checkout();
    await new Promise((resolve) => setTimeout(resolve, 0));
    await fixture.componentInstance.checkout();
    expect(service.checkout).toHaveBeenCalledTimes(1);
    finish({ items: [], total: 0 });
    await one;
    fixture.destroy();
  });
});
