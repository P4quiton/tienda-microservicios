import {
  HttpErrorResponse,
  HttpInterceptorFn,
} from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError } from 'rxjs';
import { SessionService } from '../auth/session.service';

export const apiInterceptor: HttpInterceptorFn = (request, next) => {
  const session = inject(SessionService);

  const authEndpoints = [
    '/api/usuarios/login',
    '/api/usuarios/registro',
    '/api/usuarios/refresh',
    '/api/usuarios/logout',
  ];

  const isAuthEndpoint = authEndpoints.includes(request.url);
  const token = session.accessToken;

  const isInternalServiceCredential =
    request.headers.has('X-Service-Token');

  const attachToken =
    !!token &&
    !isAuthEndpoint &&
    !isInternalServiceCredential &&
    request.url.startsWith('/api/');

  const outgoing = attachToken
    ? request.clone({
        setHeaders: {
          Authorization: `Bearer ${token}`,
        },
      })
    : request;

  return next(outgoing).pipe(
    catchError((error: unknown) => {
      if (
        error instanceof HttpErrorResponse &&
        error.status === 401 &&
        attachToken &&
        session.accessToken === token
      ) {
        session.expire();
      }

      return throwError(() => error);
    }),
  );
};
