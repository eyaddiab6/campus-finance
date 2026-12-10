import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { Auth } from './auth';
import { SignupProfileService } from './signup-profile.service';
describe('SignupProfileService', () => {
  let service: SignupProfileService;
  let auth: Auth;
  beforeEach(() => {
    sessionStorage.clear();
    TestBed.configureTestingModule({ providers: [provideHttpClient()] });
    service = TestBed.inject(SignupProfileService);
    auth = TestBed.inject(Auth);
    auth.currentUser.set({
      id: '7',
      fullName: 'Demo Student',
      email: 'student@example.test',
      role: 'student',
    });
  });
  afterEach(() => sessionStorage.clear());
  it('stores profile preferences without storing credentials', () => {
    expect(
      service.save({
        username: 'demo_student',
        pictureDataUrl: '',
        cardLast4: '1234',
        foodPreference: 'vegetarian',
      }),
    ).toBeTrue();
    expect(sessionStorage.getItem('campus-finance-signup-profile')).toContain('1234');
    expect(sessionStorage.getItem('campus-finance-signup-profile')).not.toContain('password');
  });
});
