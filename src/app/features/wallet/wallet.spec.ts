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
});
