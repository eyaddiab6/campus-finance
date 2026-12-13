import { Component, computed, effect, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { Auth } from './core/services/auth';
import { moduleLinks } from './core/navigation';

@Component({
  selector: 'app-root',
  imports: [RouterLink, RouterLinkActive, RouterOutlet],
  templateUrl: './app.html',
  styleUrl: './app.scss',
})
export class App {
  readonly auth = inject(Auth);
  private readonly router = inject(Router);
  readonly links = computed(() =>
    moduleLinks.filter((link) => link.roles.includes(this.auth.currentUser()?.role!)),
  );
  private previouslyAuthenticated = false;
  constructor() {
    effect(() => {
      const user = this.auth.currentUser();
      if (
        this.previouslyAuthenticated &&
        !user &&
        !['/', '/login', '/signup'].includes(this.router.url.split('?')[0])
      )
        void this.router.navigateByUrl('/login');
      this.previouslyAuthenticated = !!user;
    });
  }
}
