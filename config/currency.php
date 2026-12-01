<?php

return [
    'base' => 'USD',
    'supported' => ['USD', 'CAD', 'GBP', 'EUR', 'AUD', 'JPY', 'MXN', 'CHF', 'SEK', 'NZD'],
    // Fallback rates (1 USD = x). Refresh with `php artisan currency:refresh` when an endpoint is configured.
    // These are approximate reference values; converted prices are always labelled as estimates.
    'fallback_rates' => [
        'USD' => 1.0, 'CAD' => 1.38, 'GBP' => 0.79, 'EUR' => 0.92, 'AUD' => 1.52, 'JPY' => 150.0,
        'MXN' => 17.5, 'CHF' => 0.88, 'SEK' => 10.5, 'NZD' => 1.65,
    ],
    'rates_endpoint' => env('EXCHANGE_RATES_URL'),
];
