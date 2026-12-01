<?php

namespace App\Services\Providers\Demo;

use App\Models\RetailerProduct;
use App\Services\Providers\AbstractProvider;
use App\Services\Providers\Contracts\ProductDiscoveryProvider;
use App\Services\Providers\Contracts\RetailerPricingProvider;
use App\Services\Providers\Data\OfferData;
use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Data\SearchContext;
use App\Services\Providers\ProviderRegistry;

/**
 * DEMONSTRATION DATA ONLY. Supplies a small fictional catalog and simulated prices so the
 * application can be explored without API credentials. Every product, offer and observation
 * produced here is stored with is_demo = true and labelled "Demo data" in the interface.
 */
class DemoProvider extends AbstractProvider implements ProductDiscoveryProvider, RetailerPricingProvider
{
    public function __construct(protected ProviderRegistry $registry, array $config = [])
    {
        parent::__construct($config);
    }

    public function key(): string
    {
        return 'demo';
    }

    public function isDemo(): bool
    {
        return true;
    }

    public function search(string $query, SearchContext $context): array
    {
        return $this->registry->call($this, 'search', $query, function () use ($query, $context) {
            $terms = array_filter(preg_split('/\s+/', strtolower($query)));
            $results = [];
            foreach (DemoCatalog::items() as $item) {
                $haystack = strtolower($item['name'].' '.$item['brand'].' '.$item['category']);
                $score = count(array_filter($terms, fn ($t) => str_contains($haystack, $t)));
                if ($score === 0) {
                    continue;
                }
                foreach ($item['offers'] as $offer) {
                    $results[] = [$score, new ProductCandidate(
                        providerKey: $this->key(),
                        name: $item['name'],
                        brand: $item['brand'],
                        description: $item['description'],
                        imageUrl: $item['image'],
                        price: $offer['price'],
                        originalPrice: $offer['original'] ?? null,
                        currency: 'USD',
                        retailerName: $offer['retailer'],
                        retailerDomain: $offer['domain'],
                        url: 'https://'.$offer['domain'].'/demo/'.$item['slug'],
                        externalId: 'demo:'.$item['slug'].':'.$offer['domain'],
                        gtin: $item['gtin'] ?? null,
                        availability: $offer['availability'] ?? 'in_stock',
                        category: $item['category'],
                        shippingCost: $offer['shipping'] ?? null,
                        isDemo: true,
                    )];
                }
            }
            usort($results, fn ($a, $b) => $b[0] <=> $a[0]);

            return array_slice(array_column($results, 1), 0, $context->limit);
        });
    }

    public function supportsListing(RetailerProduct $listing): bool
    {
        return $listing->source_provider === 'demo';
    }

    /** Simulated price: deterministic small movement around the catalog price, per listing and 6-hour window. */
    public function fetchOffer(RetailerProduct $listing): OfferData
    {
        return $this->registry->call($this, 'fetch_offer', $listing->external_id, function () use ($listing) {
            $base = (float) ($listing->offer?->original_price ?? $listing->offer?->price ?? 50);
            $seed = crc32($listing->external_id.'|'.floor(now()->timestamp / 21600));
            mt_srand($seed);
            $discount = [0, 0, 0.05, 0.1, 0.15, 0.2, 0.25][mt_rand(0, 6)];
            $price = round($base * (1 - $discount), 2);
            $availability = mt_rand(1, 20) === 1 ? 'out_of_stock' : (mt_rand(1, 8) === 1 ? 'low_stock' : 'in_stock');
            mt_srand();

            return new OfferData(
                providerKey: $this->key(),
                price: $price,
                currency: $listing->offer?->currency ?? 'USD',
                originalPrice: $discount > 0 ? $base : null,
                availability: $availability,
                shippingCost: $listing->offer?->shipping_cost !== null ? (float) $listing->offer->shipping_cost : null,
                title: $listing->title,
                verified: false,
                isDemo: true,
            );
        });
    }
}
