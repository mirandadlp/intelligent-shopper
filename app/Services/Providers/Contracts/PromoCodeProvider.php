<?php

namespace App\Services\Providers\Contracts;

use App\Models\Retailer;
use App\Services\Providers\Data\PromoCodeData;

/** Authorized promotional-code feeds (e.g. affiliate network voucher feeds). */
interface PromoCodeProvider extends DataProviderContract
{
    /** @return array<int, PromoCodeData> */
    public function fetchCodes(Retailer $retailer): array;
}
