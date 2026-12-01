<?php

namespace App\Services\Deal;

/** Estimates sales tax percentage for a destination. Always presented to users as an estimate. */
class TaxEstimator
{
    public function rate(UserContext $context): float
    {
        if ($context->taxRateOverride !== null) {
            return max(0, $context->taxRateOverride);
        }
        $country = strtoupper($context->countryCode);
        if (in_array($country, config('deals.tax.prices_include_tax', []), true)) {
            return 0.0;
        }
        $regions = config('deals.tax.regions.'.$country, []);
        if ($context->region && isset($regions[$context->region])) {
            return (float) $regions[$context->region];
        }

        return (float) config('deals.tax.countries.'.$country, 0);
    }

    public function pricesIncludeTax(UserContext $context): bool
    {
        return in_array(strtoupper($context->countryCode), config('deals.tax.prices_include_tax', []), true);
    }
}
