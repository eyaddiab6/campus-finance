import { Injectable, inject } from '@angular/core';
import type { User, UserRole } from '../models/campus.models';
import { Api } from './api';
import { SessionState } from './session-state';

interface Envelope<T> {
  data: T;
}
export interface LoginResult {
  success: boolean;
  message: string;
}

@Injectable({ providedIn: 'root' })
export class Auth {
  private readonly session = inject(SessionState);
  readonly currentUser = this.session.user;
  private loading?: Promise<void>;
  constructor(private readonly api: Api) {}

  ensureLoaded(): Promise<void> {
    const revision = this.session.revision;
    return (this.loading ??= this.api
      .get<Envelope<User>>('auth/user')
      .then((result) => {
        if (revision === this.session.revision) this.session.setUser(result.data);
      })
      .catch(() => {
        if (revision === this.session.revision) this.session.setUser(null);
      })
      .finally(() => {
        this.loading = undefined;
      }));
  }

  async login(email: string, password: string): Promise<LoginResult> {
    try {
      const result = await this.api.post<Envelope<User>>('auth/login', {
        email: email.trim().toLowerCase(),
        password,
      });
      this.session.setUser(result.data);
      return { success: true, message: 'Login successful' };
    } catch (error) {
      return { success: false, message: this.errorMessage(error, 'Invalid email or password') };
    }
  }

  async register(
    username: string,
    fullName: string,
    email: string,
    password: string,
    foodPreference = 'regular',
  ): Promise<LoginResult> {
    try {
      const result = await this.api.post<Envelope<User>>('auth/register', {
        username: username.trim(),
        fullName: fullName.trim(),
        email: email.trim().toLowerCase(),
        password,
        password_confirmation: password,
        foodPreference,
      });
      this.session.setUser(result.data);
      return { success: true, message: 'Account created successfully' };
    } catch (error) {
      return { success: false, message: this.errorMessage(error, 'Could not create account') };
    }
  }

  async logout(): Promise<void> {
    try {
      await this.api.post('auth/logout', {});
    } catch (error) {
      if ((error as { status?: number }).status !== 401) throw error;
    }
    this.session.setUser(null);
  }
  async updateProfile(input: { fullName: string; username: string; email: string }): Promise<User> {
    const revision = this.session.revision;
    const response = await this.api.patch<Envelope<User>>('profile', input);
    if (revision === this.session.revision) this.session.setUser(response.data);
    return response.data;
  }
  isLoggedIn(): boolean {
    return this.currentUser() !== null;
  }
  async deleteProfile(password: string): Promise<void> {
    await this.api.delete('profile', { password });
    this.session.setUser(null);
  }
  hasRole(role: UserRole): boolean {
    return this.currentUser()?.role === role;
  }
  private errorMessage(error: unknown, fallback: string): string {
    const e = error as { error?: { message?: string; errors?: Record<string, string[]> } };
    return e.error?.errors
      ? (Object.values(e.error.errors).flat()[0] ?? fallback)
      : (e.error?.message ?? fallback);
  }
}
