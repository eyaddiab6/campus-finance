import { Injectable, signal } from '@angular/core';
import { User } from '../models/campus.models';
import { monitoring } from './monitoring';

/** Shared session state without an Api/Auth dependency cycle. */
@Injectable({ providedIn: 'root' })
export class SessionState {
  readonly user = signal<User | null>(null);
  revision = 0;
  setUser(user: User | null): void {
    this.revision++;
    this.user.set(user);
    monitoring.identifyRole(user?.role ?? null);
  }
}
