<?php

namespace App\Services\Providers\Contracts;

use App\Models\RetailerProduct;
use App\Services\Providers\Data\LocalInventoryData;

/** Phase 3: in-store availability near a location. */
interface LocalInventoryProvider extends DataProviderContract
{
    /** @return array<int, LocalInventoryData> */
    public function checkInventory(RetailerProduct $listing, float $latitude, float $longitude, int $radiusKm = 25): array;
}
