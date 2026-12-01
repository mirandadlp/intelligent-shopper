<?php

namespace App\Services\Providers\Data;

final class LocalInventoryData
{
    public function __construct(
        public string $storeExternalId,
        public string $availability,
        public ?float $price = null,
        public ?float $distanceKm = null,
        public bool $pickupAvailable = false,
    ) {
    }
}
