import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import { monitoring } from './monitoring';
import { environment } from '../../../environments/environment';
import { SessionState } from './session-state';

const API = environment.apiUrl;

@Injectable({ providedIn: 'root' })
export class Api {
  private readonly http = inject(HttpClient);
  private readonly session = inject(SessionState);
  private csrfReady?: Promise<void>;

  async get<T>(path: string): Promise<T> {
    return this.measure(path, 'GET', () =>
      firstValueFrom(this.http.get<T>(`${API}/api/v1/${path}`, { withCredentials: true })),
    );
  }
  async getAll<T>(path: string): Promise<T[]> {
    const revision = this.session.revision;
    const [endpoint, query = ''] = path.split('?');
    const params = new URLSearchParams(query);
    const items: T[] = [];
    let next = path,
      previous = 0;
    for (;;) {
      const result = await this.get<{
        data: T[];
        meta?: { current_page: number; last_page: number };
      }>(next);
      if (this.session.revision !== revision)
        throw new Error('The signed-in account changed. Please reload.');
      items.push(...result.data);
      if (!result.meta || result.meta.current_page >= result.meta.last_page) return items;
      if (result.meta.current_page <= previous)
        throw new Error('Invalid pagination response. Please reload.');
      previous = result.meta.current_page;
      params.set('page', String(previous + 1));
      next = endpoint + '?' + params;
    }
  }
  async post<T>(
    path: string,
    body: unknown,
    csrf = true,
    headers?: Record<string, string>,
  ): Promise<T> {
    if (csrf) await this.ensureCsrf();
    let h = new HttpHeaders(headers ?? {});
    if (csrf) {
      const token = this.cookie('XSRF-TOKEN');
      if (token) h = h.set('X-XSRF-TOKEN', decodeURIComponent(token));
    }
    return this.measure(path, 'POST', () =>
      firstValueFrom(
        this.http.post<T>(`${API}/api/v1/${path}`, body, { withCredentials: true, headers: h }),
      ),
    );
  }
  async put<T>(path: string, body: unknown): Promise<T> {
    await this.ensureCsrf();
    return this.measure(path, 'PUT', () =>
      firstValueFrom(
        this.http.put<T>(`${API}/api/v1/${path}`, body, {
          withCredentials: true,
          headers: this.csrfHeaders(),
        }),
      ),
    );
  }
  async patch<T>(path: string, body: unknown): Promise<T> {
    await this.ensureCsrf();
    return this.measure(path, 'PATCH', () =>
      firstValueFrom(
        this.http.patch<T>(`${API}/api/v1/${path}`, body, {
          withCredentials: true,
          headers: this.csrfHeaders(),
        }),
      ),
    );
  }
  async delete<T>(path: string, body?: unknown): Promise<T> {
    await this.ensureCsrf();
    return this.measure(path, 'DELETE', () =>
      firstValueFrom(
        this.http.delete<T>(`${API}/api/v1/${path}`, {
          withCredentials: true,
          headers: this.csrfHeaders(),
          body,
        }),
      ),
    );
  }

  private ensureCsrf(): Promise<void> {
    return (this.csrfReady ??= firstValueFrom(
      this.http.get(`${API}/sanctum/csrf-cookie`, { withCredentials: true }),
    )
      .then(() => undefined)
      .catch((error) => {
        this.csrfReady = undefined;
        throw error;
      }));
  }
  private csrfHeaders(): HttpHeaders {
    const token = this.cookie('XSRF-TOKEN');
    return token
      ? new HttpHeaders({ 'X-XSRF-TOKEN': decodeURIComponent(token) })
      : new HttpHeaders();
  }
  private cookie(name: string): string | undefined {
    return document.cookie
      .split('; ')
      .find((value) => value.startsWith(`${name}=`))
      ?.slice(name.length + 1);
  }
  private async measure<T>(path: string, method: string, request: () => Promise<T>): Promise<T> {
    const start = performance.now();
    const revision = this.session.revision;
    let status: 'success' | 'error' = 'success';
    try {
      return await request();
    } catch (error) {
      status = 'error';
      const code = (error as { status?: number }).status;
      if (code === 401 && revision === this.session.revision) this.session.setUser(null);
      if (code === 419) {
        this.csrfReady = undefined;
        // Initialize a fresh token for an explicit user retry. Never repeat the
        // original mutation: its outcome must not be guessed by the API client.
        try {
          await this.ensureCsrf();
        } catch {
          /* Keep the original request error. */
        }
      }
      throw error;
    } finally {
      monitoring.duration('ApiRequestCompleted', performance.now() - start, status);
    }
  }
}
