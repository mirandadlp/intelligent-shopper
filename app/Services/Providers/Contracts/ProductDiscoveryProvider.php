<?php

namespace App\Services\Providers\Contracts;

use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Data\SearchContext;

interface ProductDiscoveryProvider extends DataProviderContract
{
    /** @return array<int, ProductCandidate> */
    public function search(string $query, SearchContext $context): array;
}
