<?php

use App\Services\Providers\DataForSeo\DataForSeoProvider;
use App\Services\Providers\Demo\DemoProvider;
use App\Services\Providers\Ebay\EbayBrowseProvider;
use App\Services\Providers\SerpApi\SerpApiShoppingProvider;
use App\Services\Providers\StructuredData\StructuredDataProvider;

/*
| External data provider registry. Each provider implements one or more contracts in
| App\Services\Providers\Contracts. Credentials are read from environment variables only.
*/
return [
    'user_agent' => env('PROVIDER_USER_AGENT', 'IntelligentWishlistBot/1.0 (+https://example.com/bot)'),
    'respect_robots_txt' => env('PROVIDER_RESPECT_ROBOTS', true),
    'http_timeout' => 12,
    'max_response_bytes' => 3 * 1024 * 1024,

    'demo_data_enabled' => env('DEMO_DATA_ENABLED', true),

    'providers' => [
        'structured_data' => [
            'class' => StructuredDataProvider::class,
            'name' => 'Structured product data (schema.org / OpenGraph)',
            'enabled' => env('STRUCTURED_DATA_ENABLED', true),
            'requests_per_minute' => 20,
            'daily_quota' => 5000,
            'cost_per_request' => 0,
            'priority' => 20,
        ],
        'ebay' => [
            'class' => EbayBrowseProvider::class,
            'name' => 'eBay Browse API',
            'enabled' => env('EBAY_ENABLED', false),
            'client_id' => env('EBAY_CLIENT_ID'),
            'client_secret' => env('EBAY_CLIENT_SECRET'),
            'marketplace' => env('EBAY_MARKETPLACE_ID', 'EBAY_US'),
            'environment' => env('EBAY_ENVIRONMENT', 'production'),
            'requests_per_minute' => 60,
            'daily_quota' => 5000,
            'cost_per_request' => 0,
            'priority' => 30,
        ],
        'serpapi' => [
            'class' => SerpApiShoppingProvider::class,
            'name' => 'SerpAPI — Google Shopping',
            'enabled' => env('SERPAPI_ENABLED', false),
            'api_key' => env('SERPAPI_KEY'),
            'country' => env('SERPAPI_COUNTRY', 'us'),
            'requests_per_minute' => 10,
            'daily_quota' => (int) env('SERPAPI_DAILY_QUOTA', 100),
            'cost_per_request' => (float) env('SERPAPI_COST_PER_REQUEST', 0.015),
            'priority' => 40,
        ],
        'dataforseo' => [
            'class' => DataForSeoProvider::class,
            'name' => 'DataForSEO Merchant API',
            'enabled' => env('DATAFORSEO_ENABLED', false),
            'login' => env('DATAFORSEO_LOGIN'),
            'password' => env('DATAFORSEO_PASSWORD'),
            'requests_per_minute' => 10,
            'daily_quota' => 200,
            'cost_per_request' => 0.002,
            'priority' => 50,
        ],
        'demo' => [
            'class' => DemoProvider::class,
            'name' => 'Demonstration data (not real prices)',
            'enabled' => env('DEMO_DATA_ENABLED', true),
            'requests_per_minute' => 600,
            'daily_quota' => null,
            'cost_per_request' => 0,
            'priority' => 90,
        ],
    ],
];
