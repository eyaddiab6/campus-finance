import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { FoodStoreService } from './food-store.service';
import type { User } from '../models/campus.models';
describe('Food store API service', () => {
  let service: FoodStoreService;
  let http: HttpTestingController;
  const user: User = {
    id: '1',
    fullName: 'Test Student',
    email: 's@example.test',
    role: 'student',
  };
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(FoodStoreService);
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());
  it('searches the server catalog', async () => {
    const promise = service.getCatalog('sandwich', 'All');
    http
      .expectOne('http://localhost:8000/api/v1/food-items?search=sandwich')
      .flush({
        data: [{ id: '1', name: 'Sandwich', category: 'Meals', price: 85, available: true }],
      });
    expect((await promise)[0].name).toBe('Sandwich');
  });
  it('submits checkout with an idempotency key', async () => {
    const promise = service.checkout(user);
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise<void>((resolve) => setTimeout(resolve, 0));
    const req = http.expectOne('http://localhost:8000/api/v1/orders/checkout');
    expect(req.request.headers.has('Idempotency-Key')).toBeTrue();
    req.flush({
      data: {
        id: 'uuid',
        studentId: '1',
        items: [],
        totalAmount: 0,
        status: 'pending',
        createdAt: new Date().toISOString(),
      },
    });
    expect((await promise).success).toBeTrue();
  });
});
