<?php

/**
 * Only the `reverb` connection is defined here; the framework merges `connections` with its own defaults and
 * supplies `default` (from BROADCAST_CONNECTION) and the `null` and `log` drivers.
 *
 * Broadcasts are sent synchronously, so the timeouts are short: a dead or hung WebSocket server must not stall a
 * send or a mark-read. `options.timeout` is the response timeout: pusher-php-server passes it on every request,
 * which overrides any `timeout` given to the Guzzle client. `client_options.connect_timeout` is the Guzzle
 * connection timeout (https://docs.guzzlephp.org/en/stable/request-options.html).
 */
return [

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
                'timeout' => 2,
            ],
            'client_options' => [
                'connect_timeout' => 2,
            ],
        ],

    ],

];
