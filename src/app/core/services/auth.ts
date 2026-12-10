import { Injectable, signal } from '@angular/core';
import type { User, UserRole } from '../models/campus.models';
import { Api } from './api';

interface Envelope<T> {
  data: T;
}
export interface LoginResult {
  success: boolean;
  message: string;
}

@Injectable({ providedIn: 'root' })
export class Auth {
  readonly currentUser = signal<User | null>(null);
  private ready?: Promise<void>;
  constructor(private readonly api: Api) {}

  ensureLoaded(): Promise<void> {
    return (this.ready ??= this.api
      .get<Envelope<User>>('auth/user')
      .then((result) => this.currentUser.set(result.data))
      .catch(() => this.currentUser.set(null)));
  }

  async login(email: string, password: string): Promise<LoginResult> {
    try {
      const result = await this.api.post<Envelope<User>>('auth/login', {
        email: email.trim().toLowerCase(),
        password,
      });
      this.currentUser.set(result.data);
      this.ready = Promise.resolve();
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
  ): Promise<LoginResult> {
    try {
      const result = await this.api.post<Envelope<User>>('auth/register', {
        username: username.trim(),
        fullName: fullName.trim(),
        email: email.trim().toLowerCase(),
        password,
        password_confirmation: password,
      });
      this.currentUser.set(result.data);
      this.ready = Promise.resolve();
      return { success: true, message: 'Account created successfully' };
    } catch (error) {
      return { success: false, message: this.errorMessage(error, 'Could not create account') };
    }
  }

  async logout(): Promise<void> {
    try {
      await this.api.post('auth/logout', {});
    } finally {
      this.currentUser.set(null);
      this.ready = Promise.resolve();
    }
  }
  isLoggedIn(): boolean {
    return this.currentUser() !== null;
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
