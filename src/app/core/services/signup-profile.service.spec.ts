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
  afterEach(() => {
    sessionStorage.clear();
    document.cookie = 'campus_finance_food_preference=; Path=/; Max-Age=0';
  });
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

  it('does not save profile metadata without a signed-in student', () => {
    auth.currentUser.set(null);
    expect(service.save({ username: 'student', pictureDataUrl: '', cardLast4: '', foodPreference: 'regular' })).toBeFalse();
    expect(sessionStorage.getItem('campus-finance-signup-profile')).toBeNull();
  });

  it('does not expose the previous student profile after an account switch', () => {
    service.save({ username: 'student', pictureDataUrl: '', cardLast4: '1234', foodPreference: 'regular' });
    auth.currentUser.set({ id: '8', fullName: 'Another Student', email: 'other@example.test', role: 'student' });
    expect(service.getProfile()).toBeNull();
  });

  it('rejects invalid preferences and card suffixes', () => {
    expect(service.save({ username: 'student', pictureDataUrl: '', cardLast4: '12345', foodPreference: 'regular' })).toBeFalse();
    expect(service.save({ username: 'student', pictureDataUrl: '', cardLast4: '', foodPreference: 'invalid' })).toBeFalse();
    expect(sessionStorage.getItem('campus-finance-signup-profile')).toBeNull();
  });

  it('clears private metadata while retaining the non-sensitive preference cookie', () => {
    service.save({ username: 'student', pictureDataUrl: '', cardLast4: '1234', foodPreference: 'vegetarian' });
    service.clearPrivateSession();
    expect(service.getProfile()).toBeNull();
    expect(sessionStorage.getItem('campus-finance-signup-profile')).toBeNull();
    expect(service.getFoodPreference()).toBe('vegetarian');
  });
});
