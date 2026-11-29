import { HttpErrorResponse } from '@angular/common/http';
import { ApiFailure, ApiProblem } from '../models/api.models';

export function toApiProblem(error: unknown): ApiProblem {
  if (error instanceof HttpErrorResponse) {
    const body = error.error as Partial<ApiFailure> | null;
    const retryAfter = error.headers.get('Retry-After');
    const status = error.status;

    const knownMessages: Record<number, string> = {
      0: 'No se pudo conectar con la tienda. Comprueba tu conexion.',
      400: 'La solicitud no es valida.',
      401: 'Inicia sesion para continuar.',
      403: 'No tienes permiso para realizar esta accion.',
      404: 'No se encontro la informacion solicitada.',
      409: 'La operacion entra en conflicto con el estado actual.',
      413: 'La solicitud es demasiado grande.',
      422: 'Revisa los datos ingresados.',
      429: 'Se alcanzo el limite de solicitudes. Intenta mas tarde.',
      500: 'Ocurrio un error interno. Intenta mas tarde.',
      503: 'El servicio no esta disponible temporalmente.',
    };

    const message =
      status >= 500 || status === 0
        ? knownMessages[status] ?? 'El servicio no esta disponible.'
        : typeof body?.message === 'string' && body.message.trim()
          ? body.message
          : knownMessages[status] ?? 'No se pudo completar la solicitud.';

    return {
      status,
      message,
      errors: status >= 500 ? {} : body?.errors ?? {},
      retryAfterSeconds: retryAfter ? Number(retryAfter) || undefined : undefined,
      uncertainOutcome: status === 503 || status === 0,
    };
  }

  if (error && typeof error === 'object' && 'status' in error && 'message' in error) {
    const candidate = error as Partial<ApiProblem>;

    if (typeof candidate.status === 'number' && typeof candidate.message === 'string') {
      return {
        status: candidate.status,
        message: candidate.message,
        errors: candidate.errors ?? {},
        retryAfterSeconds: candidate.retryAfterSeconds,
        uncertainOutcome:
          candidate.uncertainOutcome ?? (candidate.status === 503 || candidate.status === 0),
      };
    }
  }

  return {
    status: 0,
    message: error instanceof Error
      ? error.message
      : 'No se pudo completar la solicitud.',
    errors: {},
    uncertainOutcome: false,
  };
}
