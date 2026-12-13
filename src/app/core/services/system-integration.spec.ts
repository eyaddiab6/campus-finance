import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { FoodStoreService } from './food-store.service';
import { MealPlanService } from './meal-plan.service';
import { WalletService } from './wallet.service';
import { User } from '../models/campus.models';
import { Api } from './api';
import { SessionState } from './session-state';

describe('Shared system API integration', () => {
  let http: HttpTestingController;
  const base = 'http://localhost:8000/api/v1/';
  const user: User = { id: '1', role: 'student', email: 'one@test', fullName: 'One Student' };
  const turn = () => new Promise<void>((resolve) => setTimeout(resolve, 0));
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());

  for (const target of ['catalog', 'orders', 'subscriptions'] as const) {
    it(`does not silently truncate ${target} after the first Laravel page`, async () => {
      const food = TestBed.inject(FoodStoreService),
        meals = TestBed.inject(MealPlanService);
      const promise =
        target === 'catalog'
          ? food.getCatalog('meal')
          : target === 'orders'
            ? food.getOrders()
            : meals.getSubscriptionHistory();
      const route =
        target === 'catalog'
          ? 'food-items?search=meal'
          : target === 'orders'
            ? 'orders'
            : 'meal-subscriptions';
      http
        .expectOne(base + route)
        .flush({ data: [{ id: 'first' }], meta: { current_page: 1, last_page: 2, total: 2 } });
      await turn();
      const second = http.match(base + route + (route.includes('?') ? '&' : '?') + 'page=2');
      second.forEach((req) =>
        req.flush({ data: [{ id: 'second' }], meta: { current_page: 2, last_page: 2, total: 2 } }),
      );
      expect((await promise).map((row) => row.id)).toEqual(['first', 'second']);
    });
  }

  it('does not carry an uncertain top-up key into a different student session', async () => {
    const wallet = TestBed.inject(WalletService);
    const first = wallet.topUp('1', 100);
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await turn();
    const one = http.expectOne(base + 'wallet/top-ups'),
      key = one.request.body.idempotencyKey;
    one.error(new ProgressEvent('error'));
    await expectAsync(first).toBeRejected();
    const next = wallet.topUp('2', 100);
    await turn();
    const two = http.expectOne(base + 'wallet/top-ups');
    expect(two.request.body.idempotencyKey).not.toBe(key);
    two.flush({ data: {} });
    await next;
  });

  it('does not carry an uncertain checkout key into a different student session', async () => {
    const food = TestBed.inject(FoodStoreService);
    const first = food.checkout(user);
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await turn();
    const one = http.expectOne(base + 'orders/checkout'),
      key = one.request.headers.get('Idempotency-Key');
    one.error(new ProgressEvent('error'));
    await first;
    const next = food.checkout({ ...user, id: '2' });
    await turn();
    const two = http.expectOne(base + 'orders/checkout');
    expect(two.request.headers.get('Idempotency-Key')).not.toBe(key);
    two.flush({
      data: {
        id: 'second',
        items: [],
        studentId: '2',
        totalAmount: 1,
        status: 'pending',
        createdAt: '2026-12-12T00:00:00Z',
      },
    });
    await next;
  });
  it('refuses to combine paginated records from different authenticated sessions', async () => {
    const session = TestBed.inject(SessionState),
      api = TestBed.inject(Api);
    session.setUser(user);
    const promise = api.getAll<{ id: string }>('orders');
    http
      .expectOne(base + 'orders')
      .flush({ data: [{ id: 'old-first' }], meta: { current_page: 1, last_page: 2 } });
    await turn();
    session.setUser({ ...user, id: '2' });
    http
      .expectOne(base + 'orders?page=2')
      .flush({ data: [{ id: 'old-second' }], meta: { current_page: 2, last_page: 2 } });
    await expectAsync(promise).toBeRejectedWithError(/account changed/);
  });
});
