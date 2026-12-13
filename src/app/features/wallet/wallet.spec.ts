import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { Wallet } from './wallet';
import { Auth } from '../../core/services/auth';
import { WalletService } from '../../core/services/wallet.service';
describe('Wallet', () => {
  let wallet: any;
  beforeEach(async () => {
    wallet = {
      getWallet: async () => ({
        id: '1',
        studentId: '1',
        balance: 750,
        spent: 0,
        received: 0,
        weeklySpent: 0,
      }),
      getTotals: async () => ({ spent: 0, received: 0, weeklySpent: 0 }),
      getTransactions: async () => ({ items: [], page: 1, lastPage: 1 }),
      topUp: jasmine.createSpy().and.resolveTo(),
    };
    await TestBed.configureTestingModule({
      imports: [Wallet],
      providers: [
        {
          provide: Auth,
          useValue: {
            currentUser: signal({ id: '1', fullName: 'Student', email: 's@test', role: 'student' }),
          },
        },
        { provide: WalletService, useValue: wallet },
      ],
    }).compileComponents();
  });
  it('loads the wallet dashboard from its service', async () => {
    const fixture = TestBed.createComponent(Wallet);
    fixture.detectChanges();
    await fixture.whenStable();
    expect(fixture.componentInstance.balance).toBe(750);
    fixture.destroy();
  });
  it('submits top-up and refreshes the wallet', async () => {
    const fixture = TestBed.createComponent(Wallet);
    const component = fixture.componentInstance;
    component.topUpAmount.setValue(100);
    await component.addFunds();
    expect(wallet.topUp).toHaveBeenCalled();
    fixture.destroy();
  });
  it('renders a balance that arrives asynchronously without an extra user action', async () => {
    let finish!: (value: any) => void;
    wallet.getWallet = () =>
      new Promise((resolve) => {
        finish = resolve;
      });
    const fixture = TestBed.createComponent(Wallet);
    fixture.detectChanges();
    finish({ id: '1', studentId: '1', balance: 123.45, spent: 0, received: 0, weeklySpent: 0 });
    await new Promise((resolve) => setTimeout(resolve, 0));
    await fixture.whenStable();
    expect(fixture.nativeElement.querySelector('.balance').textContent).toContain('123.45');
    fixture.destroy();
  });
  it('accepts positive cents and rejects amounts the wallet API cannot accept', () => {
    const fixture = TestBed.createComponent(Wallet),
      amount = fixture.componentInstance.topUpAmount;
    amount.setValue(0.01);
    expect(amount.valid).toBeTrue();
    amount.setValue(0.001);
    expect(amount.valid).toBeFalse();
    amount.setValue(100000.01);
    expect(amount.valid).toBeFalse();
    fixture.destroy();
  });
  it('does not append the same wallet page twice on repeated load-older clicks', async () => {
    const fixture = TestBed.createComponent(Wallet);
    fixture.detectChanges();
    await new Promise((resolve) => setTimeout(resolve, 0));
    const page = fixture.componentInstance;
    page.lastTransactionPage = 2;
    const finishes: Array<(value: any) => void> = [];
    wallet.getTransactions = jasmine
      .createSpy()
      .and.callFake(() => new Promise((resolve) => finishes.push(resolve)));
    const one = page.loadMoreTransactions(),
      two = page.loadMoreTransactions();
    const data = {
      items: [
        {
          id: 'older',
          walletId: '1',
          amount: 1,
          type: 'top-up',
          description: 'Older funding',
          date: '2026-12-12T00:00:00Z',
        },
      ],
      page: 2,
      lastPage: 2,
    };
    finishes.forEach((finish) => finish(data));
    await Promise.all([one, two]);
    expect(page.transactions.length).toBe(1);
    fixture.destroy();
  });
});
