<?php

namespace App\Services\Providers\Data;

final class PromoCodeData
{
    public function __construct(
        public string $code,
        public string $discountType,
        public float $discountValue,
        public ?string $title = null,
        public ?float $minPurchase = null,
        public ?string $restrictions = null,
        public ?string $startsAt = null,
        public ?string $expiresAt = null,
        public ?string $sourceUrl = null,
        public bool $verified = false,
    ) {
    }
}
