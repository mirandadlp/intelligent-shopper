<?php

namespace App\Services\Providers\Data;

final class CashbackData
{
    public function __construct(
        public string $providerSlug,
        public float $rate,
        public string $rateType = 'percent',
        public ?float $maxCashback = null,
        public ?string $requirements = null,
        public ?string $exclusions = null,
        public ?string $expiresAt = null,
        public ?string $sourceUrl = null,
    ) {
    }
}
