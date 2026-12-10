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
});
