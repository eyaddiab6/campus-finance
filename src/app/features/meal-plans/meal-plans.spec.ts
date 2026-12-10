import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { MealPlans } from './meal-plans';
import { Auth } from '../../core/services/auth';
import { MealPlanService } from '../../core/services/meal-plan.service';
describe('MealPlans', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [MealPlans],
      providers: [
        {
          provide: Auth,
          useValue: {
            currentUser: signal({ id: '1', fullName: 'Student', email: 's@test', role: 'student' }),
          },
        },
        {
          provide: MealPlanService,
          useValue: {
            getPlans: async () => [],
            getSubscriptionHistory: async () => [],
            activatePlan: async () => ({ success: false, message: 'x' }),
            cancel: async () => {},
          },
        },
      ],
    }).compileComponents();
  });
  it('loads the server meal plan list', async () => {
    const fixture = TestBed.createComponent(MealPlans);
    fixture.detectChanges();
    await fixture.whenStable();
    expect(fixture.componentInstance.plans).toEqual([]);
    fixture.destroy();
  });
});
