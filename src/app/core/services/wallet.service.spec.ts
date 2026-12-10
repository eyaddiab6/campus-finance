import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { WalletService } from './wallet.service';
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
});
