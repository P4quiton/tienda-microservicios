<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\HttpFoundation\Cookie;

class RefreshCookie
{
    public static function create(
        string $token,
        int $expiresAt
    ): Cookie {
        return new Cookie(
            config('refresh.cookie_name'),
            $token,
            $expiresAt,
            config('refresh.cookie_path'),
            null,
            (bool) config('refresh.secure'),
            true,
            false,
            config('refresh.same_site')
        );
    }

    public static function forget(): Cookie
    {
        return self::create('', time() - 3600);
    }
}
