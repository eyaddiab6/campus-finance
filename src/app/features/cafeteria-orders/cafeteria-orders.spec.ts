import { TestBed } from '@angular/core/testing';
import { CafeteriaOrders } from './cafeteria-orders';
import { FoodStoreService } from '../../core/services/food-store.service';
import { MockData } from '../../core/services/mock-data';
describe('CafeteriaOrders', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [CafeteriaOrders],
      providers: [
        {
          provide: FoodStoreService,
          useValue: {
            getCatalog: async () => [],
            getOrders: async () => [],
            updateOrderStatus: async () => {},
          },
        },
        MockData,
      ],
    }).compileComponents();
  });
  it('loads the shared orders page', async () => {
    const fixture = TestBed.createComponent(CafeteriaOrders);
    fixture.detectChanges();
    await fixture.whenStable();
    expect(fixture.componentInstance.orders).toEqual([]);
    fixture.destroy();
  });
});
