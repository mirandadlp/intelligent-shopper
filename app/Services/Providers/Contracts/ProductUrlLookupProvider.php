<?php

namespace App\Services\Providers\Contracts;

use App\Services\Providers\Data\ProductCandidate;

/** Extracts product information from a retailer product URL. */
interface ProductUrlLookupProvider extends DataProviderContract
{
    public function supportsUrl(string $url): bool;

    public function lookupUrl(string $url): ProductCandidate;
}
