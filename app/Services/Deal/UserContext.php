<?php

namespace App\Services\Deal;

use App\Models\User;

/** User-specific inputs for price evaluation (location, tax, memberships, retailer preferences). */
final class UserContext
{
    public function __construct(
        public string $countryCode = 'US',
        public ?string $region = null,
        public string $currency = 'USD',
        public ?float $taxRateOverride = null,
        /** @var array<int, int> */
        public array $membershipRetailerIds = [],
        /** @var array<int, int> */
        public array $firstTimeRetailerIds = [],
        /** @var array<int, int> */
        public array $excludedRetailerIds = [],
        /** @var array<int, int> */
        public array $preferredRetailerIds = [],
    ) {
    }

    public static function forUser(User $user): self
    {
        $p = $user->preferences();

        return new self(
            countryCode: $p->country_code ?: 'US',
            region: $p->region ? strtoupper($p->region) : null,
            currency: $p->currency ?: 'USD',
            taxRateOverride: $p->tax_rate_override,
            membershipRetailerIds: array_map('intval', $p->memberships ?? []),
            firstTimeRetailerIds: array_map('intval', $p->first_time_customer_at ?? []),
            excludedRetailerIds: $user->excludedRetailerIds(),
            preferredRetailerIds: $user->preferredRetailerIds(),
        );
    }
}
