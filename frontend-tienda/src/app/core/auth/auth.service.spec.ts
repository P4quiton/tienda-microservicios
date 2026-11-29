import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import {
  HttpTestingController,
  provideHttpClientTesting,
} from '@angular/common/http/testing';
import { firstValueFrom } from 'rxjs';
import { AuthService } from './auth.service';
import { SessionService } from './session.service';
import { LoginResponse } from '../models/api.models';

describe('AuthService', () => {
  let auth: AuthService;
  let session: SessionService;
  let http: HttpTestingController;

  const data: LoginResponse = {
    access_token: 'jwt-simulado-de-prueba',
    token_type: 'Bearer',
    expires_in: 3600,
    usuario: {
      id: '50b7637d-0b54-4a55-bda3-4c214372ebda',
      nombre: 'Cliente de prueba',
      correo: 'refresh@example.test',
      role: 'cliente',
    },
  };

  const response = {
    success: true,
    message: 'Operacion correcta.',
    data,
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });

    auth = TestBed.inject(AuthService);
    session = TestBed.inject(SessionService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(async () => {
    if (session.user()) {
      const closing = auth.logout();

      const req = http.expectOne('/api/usuarios/logout');

      req.flush({
        success: true,
        message: 'Sesion cerrada.',
        data: null,
      });

      await closing;
    }

    http.verify();
  });

  it('restaura la sesion mediante refresh', async () => {
    const pending = auth.restore();

    const req = http.expectOne('/api/usuarios/refresh');

    expect(req.request.method).toBe('POST');
    expect(req.request.body).toEqual({});
    expect(req.request.withCredentials).toBe(true);
    expect(
      req.request.headers.get('X-Session-Refresh')
    ).toBe('1');

    req.flush(response);

    await pending;

    expect(session.user()).toEqual(data.usuario);
    expect(session.accessToken).toBe(data.access_token);
    expect(auth.isAuthenticated()).toBe(true);
  });

  it('permanece sin autenticar si refresh devuelve 401', async () => {
    const pending = auth.restore();

    http.expectOne('/api/usuarios/refresh').flush(
      {
        success: false,
        message: 'Sesion invalida.',
        errors: {},
      },
      {
        status: 401,
        statusText: 'Unauthorized',
      },
    );

    await pending;

    expect(session.user()).toBeNull();
    expect(session.accessToken).toBeNull();
    expect(auth.isAuthenticated()).toBe(false);
  });

  it('comparte renovaciones simultaneas', async () => {
    const first = auth.refresh();
    const second = auth.refresh();

    expect(first).toBe(second);

    http.expectOne('/api/usuarios/refresh')
      .flush(response);

    expect(await first).toBe(true);
    expect(await second).toBe(true);
  });

  it('solicita sesion persistente durante login', async () => {
    const pending = firstValueFrom(
      auth.login({
        correo: 'refresh@example.test',
        contrasena: 'PasswordPrueba123!',
      }),
    );

    const req = http.expectOne('/api/usuarios/login');

    expect(req.request.withCredentials).toBe(true);
    expect(
      req.request.headers.get('X-Session-Refresh')
    ).toBe('1');

    req.flush(response);

    await pending;

    expect(auth.isAuthenticated()).toBe(true);
  });

  it('elimina la identidad tras confirmar logout', async () => {
    session.start(
      data.access_token,
      data.usuario,
      data.expires_in,
    );

    const pending = auth.logout();

    const req = http.expectOne('/api/usuarios/logout');

    expect(req.request.method).toBe('POST');
    expect(req.request.withCredentials).toBe(true);

    req.flush({
      success: true,
      message: 'Sesion cerrada.',
      data: null,
    });

    await pending;

    expect(session.user()).toBeNull();
    expect(session.accessToken).toBeNull();
    expect(auth.isAuthenticated()).toBe(false);
  });

  it('no confirma logout si el servidor falla', async () => {
    session.start(
      data.access_token,
      data.usuario,
      data.expires_in,
    );

    const pending = auth.logout();

    http.expectOne('/api/usuarios/logout').flush(
      {
        success: false,
        message: 'Servicio no disponible.',
        errors: {},
      },
      {
        status: 503,
        statusText: 'Service Unavailable',
      },
    );

    await expect(pending).rejects.toBeDefined();

    expect(auth.isAuthenticated()).toBe(true);
  });
});
