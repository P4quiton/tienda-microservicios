import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Observable, defer, firstValueFrom, from, timeout } from 'rxjs';

import { StoreApiService } from '../api/store-api.service';
import {
  ApiSuccess,
  LoginRequest,
  LoginResponse,
  RegisterRequest,
  UserProfile,
} from '../models/api.models';
import { SessionService } from './session.service';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly api = inject(StoreApiService);
  private readonly http = inject(HttpClient);
  private readonly session = inject(SessionService);

  private readonly headers = {
    'X-Session-Refresh': '1',
  };

  private renewalTimer?: ReturnType<typeof setTimeout>;
  private refreshPending?: Promise<boolean>;
  private generation = 0;

  private readonly channel =
    typeof BroadcastChannel !== 'undefined'
      ? new BroadcastChannel('nebula-auth')
      : null;

  readonly user = this.session.user;
  readonly isAuthenticated = this.session.isAuthenticated;

  constructor() {
    if (this.channel) {
      this.channel.onmessage = (event) => {
        if (event.data === 'logout' || event.data === 'login') {
          this.generation++;
          this.clearRenewal();
          this.session.end();
        }
      };
    }
  }

  register(input: RegisterRequest): Observable<UserProfile> {
    return this.api.register(input);
  }

  login(input: LoginRequest): Observable<LoginResponse> {
    return defer(() => from(this.exclusive(async () => {
      const response = await firstValueFrom(
        this.http.post<ApiSuccess<LoginResponse>>(
          '/api/usuarios/login',
          input,
          {
            headers: this.headers,
            withCredentials: true,
          },
        ).pipe(timeout(15000)),
      );

      this.generation++;
      this.acceptSession(response.data);
      this.channel?.postMessage('login');

      return response.data;
    })));
  }

  async restore(): Promise<void> {
    await this.refresh();
  }

  refresh(): Promise<boolean> {
    if (this.refreshPending) {
      return this.refreshPending;
    }

    const generation = this.generation;
    const previousUserId = this.session.user()?.id;

    this.refreshPending = this.exclusive(async () => {
      if (generation !== this.generation) {
        return false;
      }

      try {
        const response = await firstValueFrom(
          this.http.post<ApiSuccess<LoginResponse>>(
            '/api/usuarios/refresh',
            {},
            {
              headers: this.headers,
              withCredentials: true,
            },
          ).pipe(timeout(10000)),
        );

        if (generation !== this.generation) {
          return false;
        }

        if (
          previousUserId &&
          previousUserId !== response.data.usuario.id
        ) {
          this.clearRenewal();
          this.session.expire();
          return false;
        }

        this.acceptSession(response.data);
        return true;
      } catch (error) {
        if (generation !== this.generation) {
          return false;
        }

        if (
          error instanceof HttpErrorResponse &&
          error.status === 401
        ) {
          this.clearRenewal();

          if (previousUserId) {
            this.session.expire();
          } else {
            this.session.end();
          }

          return false;
        }

        if (this.session.accessToken) {
          this.clearRenewal();

          this.renewalTimer = setTimeout(() => {
            if (this.session.user()) {
              void this.refresh();
            }
          }, 15000);
        }

        return false;
      }
    }).finally(() => {
      this.refreshPending = undefined;
    });

    return this.refreshPending;
  }

  async logout(): Promise<void> {
    await this.exclusive(async () => {
      await firstValueFrom(
        this.http.post<ApiSuccess<null>>(
          '/api/usuarios/logout',
          {},
          {
            headers: this.headers,
            withCredentials: true,
          },
        ).pipe(timeout(10000)),
      );

      this.generation++;
      this.clearRenewal();
      this.session.end();
      this.channel?.postMessage('logout');
    });
  }

  private acceptSession(data: LoginResponse): void {
    this.clearRenewal();

    this.session.start(
      data.access_token,
      data.usuario,
      data.expires_in,
    );

    const delay = Math.max(
      1000,
      (data.expires_in - 60) * 1000,
    );

    this.renewalTimer = setTimeout(() => {
      if (this.session.user()) {
        void this.refresh();
      }
    }, delay);
  }

  private clearRenewal(): void {
    if (this.renewalTimer !== undefined) {
      clearTimeout(this.renewalTimer);
      this.renewalTimer = undefined;
    }
  }

  private async exclusive<T>(
    operation: () => Promise<T>,
  ): Promise<T> {
    if (typeof navigator !== 'undefined' && navigator.locks) {
      return await navigator.locks.request(
        'nebula-auth-operation',
        { mode: 'exclusive' },
        operation,
      );
    }

    return operation();
  }
}
