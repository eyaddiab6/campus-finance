import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { Auth } from '../../../core/services/auth';
import { SignupProfileService } from '../../../core/services/signup-profile.service';

@Component({
  selector: 'app-profile',
  imports: [RouterLink, ReactiveFormsModule],
  templateUrl: './profile.html',
  styleUrl: './profile.scss',
})
export class Profile {
  readonly auth = inject(Auth);
  readonly signupProfile = inject(SignupProfileService);
  private readonly router = inject(Router);
  private readonly fb = inject(FormBuilder);
  readonly saving = signal(false);
  readonly loggingOut = signal(false);
  readonly errorMessage = signal('');
  readonly successMessage = signal('');
  readonly deletionPassword = signal('');
  readonly profileForm = this.fb.nonNullable.group({
    fullName: [
      this.auth.currentUser()?.fullName ?? '',
      [Validators.required, Validators.minLength(3), Validators.maxLength(120)],
    ],
    username: [
      this.auth.currentUser()?.username ?? '',
      [Validators.required, Validators.pattern(/^[A-Za-z0-9_-]{3,32}$/)],
    ],
    email: [
      this.auth.currentUser()?.email ?? '',
      [Validators.required, Validators.email, Validators.maxLength(255)],
    ],
  });

  async saveProfile(): Promise<void> {
    if (this.saving() || this.loggingOut()) return;
    this.errorMessage.set('');
    this.successMessage.set('');
    if (this.profileForm.invalid) {
      this.profileForm.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    try {
      const user = await this.auth.updateProfile(this.profileForm.getRawValue());
      this.profileForm.reset({
        fullName: user.fullName,
        username: user.username ?? '',
        email: user.email,
      });
      this.successMessage.set('Profile saved successfully.');
    } catch (error) {
      this.errorMessage.set(this.message(error));
    } finally {
      this.saving.set(false);
    }
  }
  async deleteProfile(): Promise<void> {
    if (this.saving() || this.loggingOut() || !this.deletionPassword()) return;
    this.errorMessage.set('');
    this.successMessage.set('');
    this.saving.set(true);
    try {
      await this.auth.deleteProfile(this.deletionPassword());
      this.signupProfile.clearPrivateSession();
      await this.router.navigateByUrl('/signup');
    } catch (error) {
      this.errorMessage.set(this.message(error));
    } finally {
      this.deletionPassword.set('');
      this.saving.set(false);
    }
  }
  async logout(): Promise<void> {
    if (this.loggingOut() || this.saving()) return;
    this.errorMessage.set('');
    this.loggingOut.set(true);
    try {
      await this.auth.logout();
      this.signupProfile.clearPrivateSession();
      await this.router.navigateByUrl('/login');
    } catch (error) {
      this.errorMessage.set(this.message(error));
    } finally {
      this.loggingOut.set(false);
    }
  }
  private message(error: unknown): string {
    const failure = error as { error?: { message?: string; errors?: Record<string, string[]> } };
    return (
      Object.values(failure.error?.errors ?? {})[0]?.[0] ??
      failure.error?.message ??
      'The server could not confirm this request. Please retry.'
    );
  }
}
