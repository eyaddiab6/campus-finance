import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter, Router } from '@angular/router';
import { Profile } from './profile';
import { Auth } from '../../../core/services/auth';

describe('Profile', () => {
  let auth: any;
  const original = {
    id: '1',
    username: 'student',
    fullName: 'Demo Student',
    email: 's@example.test',
    role: 'student',
  };
  beforeEach(async () => {
    auth = {
      currentUser: signal({ ...original }),
      logout: jasmine.createSpy().and.resolveTo(),
      deleteProfile: jasmine.createSpy().and.resolveTo(),
      updateProfile: jasmine
        .createSpy()
        .and.resolveTo({ ...original, fullName: 'Updated Student' }),
    };
    await TestBed.configureTestingModule({
      imports: [Profile],
      providers: [provideRouter([]), { provide: Auth, useValue: auth }],
    }).compileComponents();
  });
  it('renders the signed-in user profile', () => {
    const fixture = TestBed.createComponent(Profile);
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Demo Student');
    fixture.destroy();
  });
  it('deletes an unused account only after explicit password confirmation', async () => {
    const fixture = TestBed.createComponent(Profile);
    const component = fixture.componentInstance;
    const navigation = spyOn(TestBed.inject(Router), 'navigateByUrl').and.resolveTo(true);
    await component.deleteProfile();
    expect(auth.deleteProfile).not.toHaveBeenCalled();
    component.deletionPassword.set('Synthetic123!');
    await component.deleteProfile();
    expect(auth.deleteProfile).toHaveBeenCalledOnceWith('Synthetic123!');
    expect(navigation).toHaveBeenCalledWith('/signup');
    expect(component.deletionPassword()).toBe('');
    fixture.destroy();
  });
  it('retains the account and explains a financial retention conflict', async () => {
    auth.deleteProfile.and.rejectWith({ error: { message: 'Financial records must be retained.' } });
    const fixture = TestBed.createComponent(Profile);
    fixture.componentInstance.deletionPassword.set('Synthetic123!');
    await fixture.componentInstance.deleteProfile();
    expect(fixture.componentInstance.errorMessage()).toContain('Financial records must be retained.');
    expect(auth.currentUser().id).toBe('1');
    expect(fixture.componentInstance.deletionPassword()).toBe('');
    fixture.destroy();
  });
  it('provides a form for updating the server-owned profile', () => {
    const fixture = TestBed.createComponent(Profile);
    fixture.detectChanges();
    expect(fixture.nativeElement.querySelector('form')).not.toBeNull();
    fixture.destroy();
  });
  it('saves name, username and email through the authenticated profile API', async () => {
    const fixture = TestBed.createComponent(Profile);
    const component = fixture.componentInstance;
    component.profileForm.setValue({
      fullName: 'Updated Student',
      username: 'student',
      email: 's@example.test',
    });
    await component.saveProfile();
    expect(auth.updateProfile).toHaveBeenCalledWith({
      fullName: 'Updated Student',
      username: 'student',
      email: 's@example.test',
    });
    expect(component.successMessage()).toBe('Profile saved successfully.');
    expect(component.saving()).toBeFalse();
    fixture.destroy();
  });
  it('rejects invalid profile input before calling the API', async () => {
    const fixture = TestBed.createComponent(Profile);
    const component = fixture.componentInstance;
    component.profileForm.patchValue({ email: 'invalid', username: 'x' });
    await component.saveProfile();
    expect(auth.updateProfile).not.toHaveBeenCalled();
    fixture.destroy();
  });
  it('surfaces duplicate-field validation and restores the saving state', async () => {
    auth.updateProfile.and.rejectWith({
      error: { errors: { username: ['This username is already registered.'] } },
    });
    const fixture = TestBed.createComponent(Profile);
    const component = fixture.componentInstance;
    await component.saveProfile();
    expect(component.errorMessage()).toContain('already registered');
    expect(component.saving()).toBeFalse();
    expect(component.successMessage()).toBe('');
    fixture.destroy();
  });
  it('prevents duplicate profile submissions', async () => {
    let finish!: (value: unknown) => void;
    auth.updateProfile.and.returnValue(
      new Promise((resolve) => {
        finish = resolve;
      }),
    );
    const fixture = TestBed.createComponent(Profile);
    const component = fixture.componentInstance;
    const pending = component.saveProfile();
    await component.saveProfile();
    expect(auth.updateProfile).toHaveBeenCalledTimes(1);
    finish(original);
    await pending;
    expect(component.saving()).toBeFalse();
    fixture.destroy();
  });
  it('does not navigate away or erase local metadata if server logout fails', async () => {
    auth.logout.and.rejectWith(new Error('offline'));
    const navigation = spyOn(TestBed.inject(Router), 'navigateByUrl').and.resolveTo(true);
    const fixture = TestBed.createComponent(Profile);
    const component = fixture.componentInstance;
    const clear = spyOn(component.signupProfile, 'clearPrivateSession');
    await component.logout();
    expect(navigation).not.toHaveBeenCalled();
    expect(clear).not.toHaveBeenCalled();
    expect(component.errorMessage()).toContain('could not confirm');
    expect(component.loggingOut()).toBeFalse();
    fixture.destroy();
  });
});
