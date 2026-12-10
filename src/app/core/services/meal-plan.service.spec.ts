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
  it('creates a subscription using server billing', async () => {
    const p = service.activatePlan(user, 'PLAN001');
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    http
      .expectOne('http://localhost:8000/api/v1/meal-plans/PLAN001/subscribe')
      .flush({
        data: {
          id: 'sub',
          studentId: '1',
          mealPlanId: 'PLAN001',
          invoiceId: 'inv',
          startDate: '2026-12-10',
          endDate: '2026-12-17',
        },
      });
    expect((await p).success).toBeTrue();
  });
});
