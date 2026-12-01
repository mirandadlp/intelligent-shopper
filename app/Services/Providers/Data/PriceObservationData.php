<?php

namespace App\Services\Providers\Data;

use Carbon\CarbonInterface;

final class PriceObservationData
{
    public function __construct(
        public CarbonInterface $observedAt,
        public float $price,
        public string $currency,
        public ?string $availability = null,
    ) {
    }
}
