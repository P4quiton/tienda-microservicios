<?php

declare(strict_types=1);

return [
    'cookie_name' => 'nebula_refresh',

    'ttl_seconds' => 604800,

    'cookie_path' => '/api/usuarios',

    'secure' => env('REFRESH_COOKIE_SECURE', true),

    'same_site' => 'strict',

    'allowed_origins' => array_values(
        array_filter(
            array_map(
                'trim',
                explode(',', env('REFRESH_ALLOWED_ORIGINS', ''))
            )
        )
    ),
];
