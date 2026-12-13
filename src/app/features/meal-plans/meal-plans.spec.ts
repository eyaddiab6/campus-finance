import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { MealPlans } from './meal-plans';
import { Auth } from '../../core/services/auth';
import { MealPlanService } from '../../core/services/meal-plan.service';
import { WalletService } from '../../core/services/wallet.service';
describe('MealPlans', () => {
  let plans: any;
  let wallet: any;
  const plan = {
    id: 'PLAN001',
    name: 'Weekly Plan',
    price: 500.25,
    durationDays: 7,
    mealsIncluded: 5,
  };
  const subscription = {
    id: 'sub1',
    studentId: '1',
    mealPlanId: 'PLAN001',
    invoiceId: null,
    startDate: '2026-12-12',
    endDate: '2026-12-18',
    status: 'active',
    payment: {
      transactionId: 'tx1',
      walletId: '1',
      amount: 500.25,
      currency: 'EGP',
      method: 'wallet',
      paidAt: '2026-12-12T12:00:00.000000Z',
    },
  };
  beforeEach(async () => {
    plans = {
      getPlans: jasmine.createSpy().and.resolveTo([]),
      getSubscriptionPage: jasmine
        .createSpy()
        .and.resolveTo({
          data: [],
          currentSubscription: null,
          meta: { current_page: 1, last_page: 1, total: 0 },
        }),
      activatePlan: jasmine.createSpy().and.resolveTo({ success: false, message: 'x' }),
      cancel: jasmine.createSpy().and.resolveTo(),
    };
    wallet = {
      getWallet: jasmine
        .createSpy()
        .and.resolveTo({
          id: '1',
          studentId: '1',
          balance: 1000,
          spent: 0,
          received: 1000,
          weeklySpent: 0,
        }),
      getTransactions: jasmine.createSpy().and.resolveTo({ items: [], page: 1, lastPage: 1 }),
    };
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
          useValue: plans,
        },
        { provide: WalletService, useValue: wallet },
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
  it('keeps the active subscription separate from a later history page', async () => {
    plans.getSubscriptionPage = jasmine
      .createSpy()
      .and.resolveTo({
        data: [],
        currentSubscription: subscription,
        meta: { current_page: 1, last_page: 2, total: 26 },
      });
    const fixture = TestBed.createComponent(MealPlans);
    fixture.detectChanges();
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(fixture.componentInstance.currentSubscription?.id).toBe('sub1');
    plans.getSubscriptionPage.and.resolveTo({
      data: [{ ...subscription, id: 'older', status: 'cancelled' }],
      currentSubscription: subscription,
      meta: { current_page: 2, last_page: 2, total: 26 },
    });
    await fixture.componentInstance.changeHistoryPage(2);
    expect(fixture.componentInstance.currentSubscription?.id).toBe('sub1');
    expect(fixture.componentInstance.subscriptionHistory[0].id).toBe('older');
    fixture.destroy();
  });

  it('confirms wallet payment and refreshes the balance, transactions and subscriptions', async () => {
    plans.getPlans.and.resolveTo([plan]);
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    plans.activatePlan.and.callFake(async () => {
      wallet.getWallet.and.resolveTo({
        id: '1',
        studentId: '1',
        balance: 499.75,
        spent: 500.25,
        received: 1000,
        weeklySpent: 500.25,
      });
      wallet.getTransactions.and.resolveTo({
        items: [
          {
            id: 'tx1',
            walletId: '1',
            type: 'purchase',
            amount: 500.25,
            date: subscription.payment.paidAt,
            description: 'Meal plan subscription sub1',
          },
        ],
        page: 1,
        lastPage: 1,
      });
      plans.getSubscriptionPage.and.resolveTo({
        data: [subscription],
        currentSubscription: subscription,
        meta: { current_page: 1, last_page: 1, total: 1 },
      });
      return { success: true, subscription };
    });
    await fixture.componentInstance.activate(plan);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Wallet payment completed');
    expect(fixture.nativeElement.textContent).toContain('499.75');
    expect(fixture.nativeElement.textContent).toContain('Meal plan subscription sub1');
    expect(fixture.componentInstance.currentSubscription?.id).toBe('sub1');
    expect(wallet.getWallet).toHaveBeenCalledTimes(2);
    expect(wallet.getTransactions).toHaveBeenCalledTimes(2);
    expect(plans.getSubscriptionPage).toHaveBeenCalledTimes(2);
    fixture.destroy();
  });

  it('shows insufficient funds without inventing a successful subscription or refreshing a payment', async () => {
    plans.getPlans.and.resolveTo([plan]);
    plans.activatePlan.and.resolveTo({
      success: false,
      message: 'Your wallet balance is insufficient for this meal plan.',
    });
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    await fixture.componentInstance.activate(plan);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('[role="alert"]').textContent).toContain(
      'insufficient',
    );
    expect(fixture.componentInstance.currentSubscription).toBeUndefined();
    expect(wallet.getWallet).toHaveBeenCalledTimes(1);
    fixture.destroy();
  });

  it('disables payment while pending and ignores repeated submissions', async () => {
    plans.getPlans.and.resolveTo([plan]);
    let finish!: (result: any) => void;
    plans.activatePlan.and.returnValue(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    const first = fixture.componentInstance.activate(plan);
    const duplicate = fixture.componentInstance.activate(plan);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('.plan-card button').disabled).toBeTrue();
    expect(plans.activatePlan).toHaveBeenCalledTimes(1);
    finish({ success: false, message: 'Insufficient balance.' });
    await Promise.all([first, duplicate]);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('.plan-card button').disabled).toBeFalse();
    fixture.destroy();
  });

  it('keeps the successful receipt if refreshing details fails after payment', async () => {
    plans.getPlans.and.resolveTo([plan]);
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    plans.activatePlan.and.callFake(async () => {
      plans.getSubscriptionPage.and.rejectWith(new Error('Offline'));
      wallet.getWallet.and.rejectWith(new Error('Offline'));
      return { success: true, subscription };
    });
    await expectAsync(fixture.componentInstance.activate(plan)).toBeResolved();
    fixture.detectChanges();
    expect(fixture.componentInstance.currentSubscription?.id).toBe('sub1');
    expect(fixture.nativeElement.textContent).toContain('Wallet payment completed');
    expect(fixture.nativeElement.textContent).toContain('could not be refreshed');
    fixture.destroy();
  });

  it('handles an unexpected request error and re-enables payment', async () => {
    plans.getPlans.and.resolveTo([plan]);
    plans.activatePlan.and.rejectWith(new Error('Offline'));
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    await expectAsync(fixture.componentInstance.activate(plan)).toBeResolved();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('could not be confirmed');
    expect(fixture.nativeElement.querySelector('.plan-card button').disabled).toBeFalse();
    fixture.destroy();
  });

  it('allows renewal when the server reports an expired historical subscription', async () => {
    plans.getPlans.and.resolveTo([plan]);
    plans.getSubscriptionPage.and.resolveTo({
      data: [
        {
          ...subscription,
          status: 'expired',
          startDate: '2000-01-01',
          endDate: '2000-01-07',
          payment: null,
        },
      ],
      currentSubscription: null,
      meta: { current_page: 1, last_page: 1, total: 1 },
    });
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    fixture.detectChanges();
    expect(fixture.componentInstance.currentSubscription).toBeUndefined();
    expect(fixture.nativeElement.querySelector('.plan-card button').disabled).toBeFalse();
    expect(fixture.nativeElement.textContent).toContain('Expired');
    fixture.destroy();
  });

  it('still renders plans that arrive after an initial wallet load error', async () => {
    let finishPlans!: (value: any[]) => void;
    plans.getPlans.and.returnValue(
      new Promise((resolve) => {
        finishPlans = resolve;
      }),
    );
    wallet.getWallet.and.rejectWith(new Error('Offline'));
    const fixture = TestBed.createComponent(MealPlans);
    await new Promise((resolve) => setTimeout(resolve, 0));
    finishPlans([plan]);
    await new Promise((resolve) => setTimeout(resolve, 0));
    await fixture.whenStable();
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Weekly Plan');
    expect(fixture.nativeElement.textContent).toContain('Unable to load');
    fixture.destroy();
  });

  it('does not claim that a replayed cancelled subscription is active', async () => {
    plans.getPlans.and.resolveTo([plan]);
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    const cancelled = { ...subscription, status: 'cancelled' };
    plans.activatePlan.and.resolveTo({ success: true, subscription: cancelled });
    plans.getSubscriptionPage.and.resolveTo({
      data: [cancelled],
      currentSubscription: null,
      meta: { current_page: 1, last_page: 1, total: 1 },
    });
    await fixture.componentInstance.activate(plan);
    fixture.detectChanges();
    expect(fixture.componentInstance.currentSubscription).toBeUndefined();
    expect(fixture.nativeElement.textContent).toContain('previous wallet payment');
    expect(fixture.nativeElement.textContent).not.toContain('Weekly Plan is active');
    fixture.destroy();
  });

  it('keeps the paid plan name visible when it is no longer in the available catalog', async () => {
    plans.getPlans.and.resolveTo([]);
    plans.getSubscriptionPage.and.resolveTo({
      data: [{ ...subscription, plan }],
      currentSubscription: { ...subscription, plan },
      meta: { current_page: 1, last_page: 1, total: 1 },
    });
    const fixture = TestBed.createComponent(MealPlans);
    await fixture.whenStable();
    fixture.detectChanges();
    expect(fixture.componentInstance.currentPlan?.id).toBe('PLAN001');
    expect(fixture.nativeElement.textContent).toContain('Weekly Plan');
    fixture.destroy();
  });
});
