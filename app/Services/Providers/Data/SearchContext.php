<?php

namespace App\Services\Providers\Data;

final class SearchContext
{
    public function __construct(
        public string $countryCode = 'US',
        public string $currency = 'USD',
        public int $limit = 12,
        public ?string $postalCode = null,
    ) {
    }
}
