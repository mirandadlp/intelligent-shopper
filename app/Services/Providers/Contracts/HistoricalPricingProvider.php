<?php

namespace App\Services\Providers\Contracts;

use App\Models\RetailerProduct;
use App\Services\Providers\Data\PriceObservationData;
use Carbon\CarbonInterface;

/** Legitimately sourced historical prices (e.g. licensed price-history APIs). */
interface HistoricalPricingProvider extends DataProviderContract
{
    /** @return array<int, PriceObservationData> */
    public function fetchHistory(RetailerProduct $listing, CarbonInterface $since): array;
}
