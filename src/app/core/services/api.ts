import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { firstValueFrom } from 'rxjs';
import LogRocket from 'logrocket';
import { environment } from '../../../environments/environment';

const API = environment.apiUrl;

@Injectable({ providedIn: 'root' })
export class Api {
  private readonly http = inject(HttpClient);
  private csrfReady?: Promise<void>;

  async get<T>(path: string): Promise<T> {
    return this.measure(path, 'GET', () =>
      firstValueFrom(this.http.get<T>(`${API}/api/v1/${path}`, { withCredentials: true })),
    );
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
  async delete<T>(path: string): Promise<T> {
    await this.ensureCsrf();
    return this.measure(path, 'DELETE', () =>
      firstValueFrom(
        this.http.delete<T>(`${API}/api/v1/${path}`, {
          withCredentials: true,
          headers: this.csrfHeaders(),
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
    let status = 'success';
    try {
      return await request();
    } catch (error) {
      status = 'error';
      throw error;
    } finally {
      if (environment.logRocketAppId)
        LogRocket.track('ApiRequestCompleted', {
          route: path.split('?')[0],
          method,
          status,
          durationMs: Math.round(performance.now() - start),
        });
    }
  }
}
