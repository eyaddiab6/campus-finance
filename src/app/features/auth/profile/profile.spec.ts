import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter } from '@angular/router';
import { Profile } from './profile';
import { Auth } from '../../../core/services/auth';
describe('Profile', () => {
  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [Profile],
      providers: [
        provideRouter([]),
        {
          provide: Auth,
          useValue: {
            currentUser: signal({
              id: '1',
              fullName: 'Demo Student',
              email: 's@test',
              role: 'student',
            }),
            logout: async () => {},
          },
        },
      ],
    }).compileComponents();
  });
  it('renders the signed-in user profile', () => {
    const f = TestBed.createComponent(Profile);
    f.detectChanges();
    expect(f.nativeElement.textContent).toContain('Demo Student');
    f.destroy();
  });
});
