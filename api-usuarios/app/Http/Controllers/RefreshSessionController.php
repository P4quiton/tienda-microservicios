<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\UsuarioResource;
use App\Services\JwtService;
use App\Services\RefreshSessionService;
use App\Support\ApiResponse;
use App\Support\RefreshCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class RefreshSessionController extends Controller
{
    public function refresh(
        Request $request,
        RefreshSessionService $sessions,
        JwtService $jwt
    ): JsonResponse {
        $token = $request->cookie(
            config('refresh.cookie_name')
        );

        if (! is_string($token) || $token === '') {
            return $this->unauthorized();
        }

        try {
            $result = $sessions->rotate($token, $jwt);

            if ($result === null) {
                return $this->unauthorized();
            }

            $response = ApiResponse::success(
                'Sesion renovada correctamente.',
                [
                    'access_token' => $result['access_token'],
                    'token_type' => 'Bearer',
                    'expires_in' => $jwt->ttl(),
                    'usuario' => (
                        new UsuarioResource($result['user'])
                    )->resolve($request),
                ]
            );

            $response->headers->set(
                'Cache-Control',
                'no-store'
            );

            $response->headers->set(
                'Pragma',
                'no-cache'
            );

            $response->headers->setCookie(
                RefreshCookie::create(
                    $result['token'],
                    $result['expires_at']
                )
            );

            return $response;
        } catch (Throwable) {
            Log::error('Fallo al renovar la sesion.');

            return ApiResponse::error(
                'Servicio temporalmente no disponible.',
                503,
                [],
                ['Cache-Control' => 'no-store']
            );
        }
    }

    public function logout(
        Request $request,
        RefreshSessionService $sessions
    ): JsonResponse {
        $token = $request->cookie(
            config('refresh.cookie_name')
        );

        try {
            if (is_string($token) && $token !== '') {
                $sessions->revoke($token);
            }

            $response = ApiResponse::success(
                'Sesion cerrada correctamente.',
                null
            );

            $response->headers->set(
                'Cache-Control',
                'no-store'
            );

            $response->headers->setCookie(
                RefreshCookie::forget()
            );

            return $response;
        } catch (Throwable) {
            Log::error('Fallo al revocar la sesion.');

            return ApiResponse::error(
                'No se pudo cerrar la sesion. Reintenta.',
                503,
                [],
                ['Cache-Control' => 'no-store']
            );
        }
    }

    private function unauthorized(): JsonResponse
    {
        $response = ApiResponse::error(
            'La sesion ha expirado o no es valida.',
            401,
            [],
            ['Cache-Control' => 'no-store']
        );

        $response->headers->setCookie(
            RefreshCookie::forget()
        );

        return $response;
    }
}
