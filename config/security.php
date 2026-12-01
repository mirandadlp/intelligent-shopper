<?php

return [
    'url_guard' => [
        // Only for local development against fixture servers. Never enable in production.
        'allow_private_networks' => env('URL_GUARD_ALLOW_PRIVATE', false),
        'allowed_ports' => [80, 443],
        'max_redirects' => 3,
        'blocked_hosts' => ['localhost', 'metadata.google.internal', 'metadata'],
    ],
];
