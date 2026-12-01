<?php

namespace Tests\Concerns;

use App\Models\RetailerProduct;
use App\Services\Providers\AbstractProvider;
use App\Services\Providers\Contracts\RetailerPricingProvider;
use App\Services\Providers\Data\OfferData;
use Closure;

/** Test double: returns queued OfferData (or throws) per call. */
class FakePricingProvider extends AbstractProvider implements RetailerPricingProvider
{
    public int $calls = 0;

    /** @param Closure(RetailerProduct): OfferData $respond */
    public function __construct(public Closure $respond, public string $providerKey = 'demo')
    {
        parent::__construct([]);
    }

    public function key(): string
    {
        return $this->providerKey;
    }

    public function supportsListing(RetailerProduct $listing): bool
    {
        return $listing->source_provider === $this->providerKey;
    }

    public function fetchOffer(RetailerProduct $listing): OfferData
    {
        $this->calls++;

        return ($this->respond)($listing);
    }
}
