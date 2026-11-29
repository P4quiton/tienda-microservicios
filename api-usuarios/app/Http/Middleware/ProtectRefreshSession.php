<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProtectRefreshSession
{
    public function handle(
        Request $request,
        Closure $next,
        string $mode = 'required'
    ): Response {
        $requested = $request->header(
            'X-Session-Refresh'
        );

        if ($mode === 'optional' && $requested === null) {
            return $next($request);
        }

        $origin = $request->header('Origin');

        $allowedOrigins = config(
            'refresh.allowed_origins',
            []
        );

        if (
            $requested !== '1'
            || ! is_string($origin)
            || ! in_array($origin, $allowedOrigins, true)
            || $request->header('Sec-Fetch-Site') === 'cross-site'
        ) {
            return ApiResponse::error(
                'Origen de solicitud no autorizado.',
                403,
                [],
                ['Cache-Control' => 'no-store']
            );
        }

        return $next($request);
    }
}
