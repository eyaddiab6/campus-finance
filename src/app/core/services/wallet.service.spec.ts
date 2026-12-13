import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { WalletService } from './wallet.service';
import type { WalletTransaction } from '../models/campus.models';
describe('Wallet API service', () => {
  let service: WalletService;
  let http: HttpTestingController;
  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(WalletService);
    http = TestBed.inject(HttpTestingController);
  });
  afterEach(() => http.verify());
  it('loads the server balance summary', async () => {
    const promise = service.getWallet();
    http.expectOne('http://localhost:8000/api/v1/wallet').flush({
      data: { id: '1', studentId: '1', balance: 750, spent: 0, received: 0, weeklySpent: 0 },
    });
    expect((await promise)?.balance).toBe(750);
  });
  it('submits a top-up with an idempotency key', async () => {
    const promise = service.topUp('1', 100);
    http.expectOne('http://localhost:8000/sanctum/csrf-cookie').flush(null);
    await new Promise((resolve) => setTimeout(resolve, 0));
    const request = http.expectOne('http://localhost:8000/api/v1/wallet/top-ups');
    expect(request.request.body.amount).toBe(100);
    expect(request.request.body.idempotencyKey).toBeTruthy();
    request.flush({ data: {} });
    await promise;
  });

  it('maps a filtered history page using the Laravel resource pagination contract', async () => {
    const promise = service.getTransactions(undefined, {
      type: 'purchase', from: '2026-12-01', to: '2026-12-10', page: 2,
    });
    const request = http.expectOne(
      'http://localhost:8000/api/v1/wallet/transactions?type=purchase&from=2026-12-01&to=2026-12-10&page=2',
    );
    expect(request.request.withCredentials).toBeTrue();
    const transaction: WalletTransaction = {
      id: '7', walletId: '1', type: 'purchase', amount: 85,
      date: '2026-12-10T12:00:00.000000Z', description: 'Cafeteria order',
    };
    request.flush({
      data: [transaction],
      links: { first: '?page=1', last: '?page=3', prev: '?page=1', next: '?page=3' },
      meta: { current_page: 2, from: 26, last_page: 3, links: [], path: 'http://localhost:8000/api/v1/wallet/transactions', per_page: 25, to: 26, total: 51 },
    });
    expect(await promise).toEqual({ items: [transaction], page: 2, lastPage: 3 });
  });

  it('returns an empty history page without losing pagination metadata', async () => {
    const promise = service.getTransactions();
    http.expectOne('http://localhost:8000/api/v1/wallet/transactions?page=1').flush({
      data: [],
      links: { first: '?page=1', last: '?page=1', prev: null, next: null },
      meta: { current_page: 1, from: null, last_page: 1, links: [], path: 'http://localhost:8000/api/v1/wallet/transactions', per_page: 25, to: null, total: 0 },
    });
    expect(await promise).toEqual({ items: [], page: 1, lastPage: 1 });
  });
});
