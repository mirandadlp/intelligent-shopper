<?php

namespace App\Services\Providers\Contracts;

use App\Models\RetailerProduct;
use App\Services\Providers\Data\OfferData;

interface RetailerPricingProvider extends DataProviderContract
{
    public function supportsListing(RetailerProduct $listing): bool;

    public function fetchOffer(RetailerProduct $listing): OfferData;
}
