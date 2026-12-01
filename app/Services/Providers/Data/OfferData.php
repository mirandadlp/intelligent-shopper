<?php

namespace App\Services\Providers\Data;

use Carbon\CarbonInterface;

/** A freshly fetched offer for an existing retailer listing. */
final class OfferData
{
    public function __construct(
        public string $providerKey,
        public float $price,
        public string $currency = 'USD',
        public ?float $originalPrice = null,
        public string $availability = 'unknown',
        public ?float $shippingCost = null,
        public string $condition = 'new',
        public ?string $title = null,
        public ?string $variantLabel = null,
        public ?string $gtin = null,
        public ?string $mpn = null,
        public array $tags = [],
        public ?CarbonInterface $expiresAt = null,
        public bool $verified = true,
        public bool $isDemo = false,
        public bool $isOnline = true,
        public bool $isInStore = false,
    ) {
    }
}
