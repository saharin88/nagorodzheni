<?php

return [
    'artisan_route' => [
        'enabled' => env('MAINTENANCE_ARTISAN_ROUTE_ENABLED', false),
        'token' => env('MAINTENANCE_ARTISAN_ROUTE_TOKEN', ''),
        'throttle' => env('MAINTENANCE_ARTISAN_ROUTE_THROTTLE', '6,1'),
        'commands' => [
            // The hosting has no CLI, so this endpoint is the only way to run the
            // maintenance commands. The order is deliberate: clear everything first,
            // then warm the caches again.
            //
            // Filament caches its panel components in bootstrap/cache/filament and
            // registers its clear/cache tasks for "optimize" only when
            // runningInConsole() is true — under php-fpm that is false, so
            // "optimize:clear" and "optimize" do not touch Filament and the two
            // filament:* commands below have to be listed explicitly.
            //
            // "optimize" caches the configuration too, so after it the .env file
            // is ignored until bootstrap/cache/config.php is removed. That is
            // accepted: the cached files are deleted over FTP whenever .env or the
            // database has to be changed.
            'filament:clear-cached-components',
            'optimize:clear',
            'filament:cache-components',
            'optimize',
        ],
    ],
];
