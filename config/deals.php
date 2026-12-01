<?php

/*
| Deal intelligence configuration. All thresholds are configurable so that indicators and
| recommendations are transparent and based only on collected price history.
*/
return [
    // Offers last verified longer ago than this are treated as stale.
    'freshness_hours' => (int) env('DEALS_FRESHNESS_HOURS', 72),

    'indicators' => [
        'window_days' => 90,
        'min_observations' => (int) env('DEALS_MIN_OBSERVATIONS', 5),
        'min_history_days' => 7,
        'excellent_below_avg_pct' => 15,
        'good_below_avg_pct' => 5,
        'above_avg_pct' => 5,
        'significant_drop_pct' => 10,
    ],

    'recommendations' => [
        'buy_now_below_avg_pct' => 10,
        'consider_below_avg_pct' => 3,
        'deadline_soon_days' => 7,
        'upcoming_sale_window_days' => 21,
    ],

    // Estimated sales tax (percent). Many countries include VAT/GST in shelf prices, so no extra tax is added.
    'tax' => [
        'prices_include_tax' => ['GB', 'IE', 'DE', 'FR', 'ES', 'IT', 'NL', 'BE', 'AT', 'PT', 'SE', 'DK', 'FI', 'NO', 'CH', 'AU', 'NZ', 'JP', 'MX'],
        'countries' => ['CA' => 5.0],
        'regions' => [
            'US' => [
                'AL' => 4.0, 'AK' => 0.0, 'AZ' => 5.6, 'AR' => 6.5, 'CA' => 7.25, 'CO' => 2.9, 'CT' => 6.35, 'DE' => 0.0,
                'DC' => 6.0, 'FL' => 6.0, 'GA' => 4.0, 'HI' => 4.0, 'ID' => 6.0, 'IL' => 6.25, 'IN' => 7.0, 'IA' => 6.0,
                'KS' => 6.5, 'KY' => 6.0, 'LA' => 5.0, 'ME' => 5.5, 'MD' => 6.0, 'MA' => 6.25, 'MI' => 6.0, 'MN' => 6.875,
                'MS' => 7.0, 'MO' => 4.225, 'MT' => 0.0, 'NE' => 5.5, 'NV' => 6.85, 'NH' => 0.0, 'NJ' => 6.625, 'NM' => 4.875,
                'NY' => 4.0, 'NC' => 4.75, 'ND' => 5.0, 'OH' => 5.75, 'OK' => 4.5, 'OR' => 0.0, 'PA' => 6.0, 'RI' => 7.0,
                'SC' => 6.0, 'SD' => 4.2, 'TN' => 7.0, 'TX' => 6.25, 'UT' => 6.1, 'VT' => 6.0, 'VA' => 5.3, 'WA' => 6.5,
                'WV' => 6.0, 'WI' => 5.0, 'WY' => 4.0,
            ],
            'CA' => ['ON' => 13.0, 'QC' => 14.975, 'BC' => 12.0, 'AB' => 5.0, 'NS' => 15.0, 'MB' => 12.0, 'SK' => 11.0, 'NB' => 15.0],
        ],
    ],
];
