import { Component, computed, inject, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { Auth } from '../../core/services/auth';
import { SignupProfileService } from '../../core/services/signup-profile.service';
import { moduleLinks } from '../../core/navigation';

@Component({
  selector: 'app-home',
  imports: [RouterLink],
  templateUrl: './home.html',
  styleUrl: './home.scss',
})
export class Home {
  readonly auth = inject(Auth);
  private readonly router = inject(Router);
  private readonly signupProfile = inject(SignupProfileService);
  readonly loggingOut = signal(false);
  readonly logoutError = signal('');

  readonly links = moduleLinks;

  readonly availableLinks = computed(() => {
    const role = this.auth.currentUser()?.role;
    return role ? this.links.filter((link) => link.roles.includes(role)) : [];
  });

  async logout(): Promise<void> {
    if (this.loggingOut()) return;
    this.loggingOut.set(true);
    this.logoutError.set('');
    try {
      await this.auth.logout();
      this.signupProfile.clearPrivateSession();
      await this.router.navigateByUrl('/login');
    } catch {
      this.logoutError.set('The server could not confirm logout. Please retry.');
    } finally {
      this.loggingOut.set(false);
    }
  }
}
