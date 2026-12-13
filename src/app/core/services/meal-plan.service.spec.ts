import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { MealPlanService } from './meal-plan.service';
import type { User } from '../models/campus.models';
describe('Meal plan API service', () => {
  let service: MealPlanService;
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
    service = TestBed.inject(MealPlanService);
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());
  it('loads available plans from the server', async () => {
    const p = service.getPlans();
    http.expectOne('http://localhost:8000/api/v1/meal-plans').flush({ data: [] });
    expect(await p).toEqual([]);
  });
  it('pays through the wallet with a UUID key and preserves the returned receipt', async () => {
    const p = service.activatePlan(user, 'PLAN001');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    const request = http.expectOne('http://localhost:8000/api/v1/meal-plans/PLAN001/subscribe');
    expect(request.request.headers.get('Idempotency-Key')).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i);
    expect(request.request.withCredentials).toBeTrue();
    request.flush({
        data: {
          id: 'sub',
          studentId: '1',
          mealPlanId: 'PLAN001',
          invoiceId: null,
          startDate: '2026-12-10',
          endDate: '2026-12-17',
          payment: { transactionId: 'tx1', walletId: '1', amount: 500.25, currency: 'EGP', method: 'wallet', paidAt: '2026-12-10T12:00:00.000000Z' },
        },
      });
    expect(await p).toEqual(jasmine.objectContaining({ success: true, subscription: jasmine.objectContaining({ invoiceId: null, payment: jasmine.objectContaining({ transactionId: 'tx1', amount: 500.25 }) }) }));
  });

  it('reuses the same payment key after a network failure so an uncertain charge can be replayed', async () => {
    const first = service.activatePlan(user, 'PLAN001');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    const firstRequest = http.expectOne('http://localhost:8000/api/v1/meal-plans/PLAN001/subscribe');
    const key = firstRequest.request.headers.get('Idempotency-Key');
    expect(key).toBeTruthy();
    firstRequest.error(new ProgressEvent('error'));
    expect((await first).success).toBeFalse();
    const retry = service.activatePlan(user, 'PLAN001');
    await new Promise((resolve) => setTimeout(resolve, 0));
    const retryRequest = http.expectOne('http://localhost:8000/api/v1/meal-plans/PLAN001/subscribe');
    expect(retryRequest.request.headers.get('Idempotency-Key')).toBe(key);
    retryRequest.flush({ data: { id: 'original', studentId: '1', mealPlanId: 'PLAN001', invoiceId: null, startDate: '2026-12-12', endDate: '2026-12-18', status: 'active', payment: null } });
    expect(await retry).toEqual(jasmine.objectContaining({ success: true, subscription: jasmine.objectContaining({ id: 'original' }) }));
  });

  it('keeps keys separate when a different plan or student is selected', async () => {
    const first = service.activatePlan(user, 'PLAN001');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    const firstRequest = http.expectOne('http://localhost:8000/api/v1/meal-plans/PLAN001/subscribe');
    const firstKey = firstRequest.request.headers.get('Idempotency-Key');
    firstRequest.flush({ message: 'Insufficient balance.' }, { status: 422, statusText: 'Unprocessable Entity' });
    await first;
    for (const [student, plan] of [[user, 'PLAN002'], [{ ...user, id: '2' }, 'PLAN001']] as const) {
      const result = service.activatePlan(student, plan);
      await new Promise((resolve) => setTimeout(resolve, 0));
      const request = http.expectOne(`http://localhost:8000/api/v1/meal-plans/${plan}/subscribe`);
      expect(request.request.headers.get('Idempotency-Key')).toBeTruthy();
      expect(request.request.headers.get('Idempotency-Key')).not.toBe(firstKey);
      request.flush({ message: 'Insufficient balance.' }, { status: 422, statusText: 'Unprocessable Entity' });
      await result;
    }
  });

  it('shows the insufficient balance response without reporting a successful activation', async () => {
    const result = service.activatePlan(user, 'PLAN001');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    http.expectOne('http://localhost:8000/api/v1/meal-plans/PLAN001/subscribe').flush(
      { message: 'Your wallet balance is insufficient for this meal plan.', code: 'INSUFFICIENT_WALLET_BALANCE' },
      { status: 422, statusText: 'Unprocessable Entity' },
    );
    expect(await result).toEqual({ success: false, message: 'Your wallet balance is insufficient for this meal plan.' });
  });

  it('does not submit a payment for a non-student account', async () => {
    expect((await service.activatePlan({ ...user, role: 'accounting' }, 'PLAN001')).success).toBeFalse();
    http.expectNone('http://localhost:8000/sanctum/csrf-cookie');
  });
});
