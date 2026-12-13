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
            getOrdersPage: async () => ({
              data: [],
              meta: { current_page: 1, last_page: 1, total: 0 },
            }),
            getOrderSummary: async () => ({
              totalOrders: 0,
              pendingOrders: 0,
              activeOrders: 0,
              completedRevenue: 0,
            }),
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
  it('uses complete server totals instead of the visible order count', async () => {
    const service = TestBed.inject(FoodStoreService);
    service.getOrdersPage = async () => ({
      data: [],
      meta: { current_page: 1, last_page: 2, total: 31 },
    });
    service.getOrderSummary = async () => ({
      totalOrders: 31,
      pendingOrders: 10,
      activeOrders: 1,
      completedRevenue: 0.3,
    });
    const fixture = TestBed.createComponent(CafeteriaOrders);
    fixture.detectChanges();
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(fixture.componentInstance.totalOrders).toBe(31);
    expect(fixture.componentInstance.completedRevenue).toBe(0.3);
    fixture.destroy();
  });
});
