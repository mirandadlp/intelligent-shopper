<?php

namespace App\Services\Providers\Contracts;

use App\Models\Retailer;
use App\Services\Providers\Data\CashbackData;

/** Authorized cashback / rewards data sources. */
interface CashbackSourceProvider extends DataProviderContract
{
    /** @return array<int, CashbackData> */
    public function fetchCashback(Retailer $retailer): array;
}
