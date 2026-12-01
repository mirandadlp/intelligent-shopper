<?php

namespace App\Services\Providers\Ebay;

use App\Models\RetailerProduct;
use App\Services\Providers\AbstractProvider;
use App\Services\Providers\Contracts\ProductDiscoveryProvider;
use App\Services\Providers\Contracts\ProductUrlLookupProvider;
use App\Services\Providers\Contracts\RetailerPricingProvider;
use App\Services\Providers\Data\OfferData;
use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Data\SearchContext;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\Exceptions\ProviderNotConfiguredException;
use App\Services\Providers\ProviderRegistry;
use App\Services\Security\ContentSanitizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * eBay Browse API adapter (https://developer.ebay.com/api-docs/buy/browse/overview.html).
 * Uses the OAuth client-credentials grant with the public "api_scope". Requires an eBay
 * developer application (EBAY_CLIENT_ID / EBAY_CLIENT_SECRET).
 */
class EbayBrowseProvider extends AbstractProvider implements ProductDiscoveryProvider, ProductUrlLookupProvider, RetailerPricingProvider
{
    public function __construct(protected ProviderRegistry $registry, array $config = [])
    {
        parent::__construct($config);
    }

    public function key(): string
    {
        return 'ebay';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['client_id']) && ! empty($this->config['client_secret']);
    }

    public function configurationHint(): string
    {
        return 'Set EBAY_CLIENT_ID and EBAY_CLIENT_SECRET from an eBay developer application, then EBAY_ENABLED=true.';
    }

    protected function baseUrl(): string
    {
        return ($this->config['environment'] ?? 'production') === 'sandbox' ? 'https://api.sandbox.ebay.com' : 'https://api.ebay.com';
    }

    protected function token(): string
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException($this->configurationHint());
        }

        return Cache::remember('ebay:token:'.md5($this->config['client_id']), now()->addMinutes(100), function () {
            $response = Http::asForm()->withBasicAuth($this->config['client_id'], $this->config['client_secret'])
                ->timeout(15)->post($this->baseUrl().'/identity/v1/oauth2/token', [
                    'grant_type' => 'client_credentials',
                    'scope' => 'https://api.ebay.com/oauth/api_scope',
                ])->throw();

            return (string) $response->json('access_token');
        });
    }

    protected function api(string $path, array $query = []): array
    {
        $response = Http::withToken($this->token())
            ->withHeaders(['X-EBAY-C-MARKETPLACE-ID' => $this->config['marketplace'] ?? 'EBAY_US'])
            ->timeout(15)->retry(2, 500, throw: false)
            ->get($this->baseUrl().$path, $query);

        if ($response->status() === 429) {
            throw new ProviderException('eBay rate limit reached.', true, 429);
        }
        if ($response->status() === 404) {
            throw new ProviderException('The eBay listing no longer exists.', false, 404);
        }
        $response->throw();

        return $response->json() ?? [];
    }

    public function search(string $query, SearchContext $context): array
    {
        $data = $this->registry->call($this, 'search', $query, fn () => $this->api('/buy/browse/v1/item_summary/search', [
            'q' => $query, 'limit' => min(50, $context->limit),
        ]));

        return array_map(fn ($item) => $this->candidateFromSummary($item), $data['itemSummaries'] ?? []);
    }

    public function supportsUrl(string $url): bool
    {
        return (bool) $this->legacyIdFromUrl($url);
    }

    public function lookupUrl(string $url): ProductCandidate
    {
        $legacyId = $this->legacyIdFromUrl($url) ?? throw new ProviderException('Not an eBay item URL.');
        $item = $this->registry->call($this, 'lookup_url', $url, fn () => $this->api('/buy/browse/v1/item/get_item_by_legacy_id', ['legacy_item_id' => $legacyId]));

        return $this->candidateFromItem($item);
    }

    public function supportsListing(RetailerProduct $listing): bool
    {
        return $listing->source_provider === 'ebay' && str_starts_with($listing->external_id, 'v1|');
    }

    public function fetchOffer(RetailerProduct $listing): OfferData
    {
        $item = $this->registry->call($this, 'fetch_offer', $listing->external_id,
            fn () => $this->api('/buy/browse/v1/item/'.rawurlencode($listing->external_id)));
        $candidate = $this->candidateFromItem($item);
        if ($candidate->price === null) {
            throw new ProviderException('eBay did not return a price for this listing.');
        }

        return new OfferData(
            providerKey: $this->key(),
            price: $candidate->price,
            currency: $candidate->currency,
            originalPrice: $candidate->originalPrice,
            availability: $candidate->availability,
            shippingCost: $candidate->shippingCost,
            condition: $candidate->condition,
            title: $candidate->name,
            gtin: $candidate->gtin,
            mpn: $candidate->mpn,
        );
    }

    protected function legacyIdFromUrl(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! preg_match('/(^|\.)ebay\.[a-z.]+$/', $host)) {
            return null;
        }

        return preg_match('#/itm/(?:[^/]+/)?(\d{9,15})#', (string) parse_url($url, PHP_URL_PATH), $m) ? $m[1] : null;
    }

    protected function candidateFromSummary(array $item): ProductCandidate
    {
        return new ProductCandidate(
            providerKey: $this->key(),
            name: ContentSanitizer::text($item['title'] ?? 'eBay item') ?? 'eBay item',
            imageUrl: ContentSanitizer::url($item['image']['imageUrl'] ?? null),
            price: ContentSanitizer::money($item['price']['value'] ?? null),
            originalPrice: ContentSanitizer::money($item['marketingPrice']['originalPrice']['value'] ?? null),
            currency: ContentSanitizer::currency($item['price']['currency'] ?? 'USD'),
            retailerName: 'eBay'.(! empty($item['seller']['username']) ? ' · '.ContentSanitizer::text($item['seller']['username'], 60) : ''),
            retailerDomain: 'ebay.com',
            url: ContentSanitizer::url($item['itemWebUrl'] ?? null),
            externalId: $item['itemId'] ?? null,
            availability: 'in_stock',
            condition: self::normalizeCondition($item['condition'] ?? null),
            category: ContentSanitizer::text($item['categories'][0]['categoryName'] ?? null),
            shippingCost: ContentSanitizer::money($item['shippingOptions'][0]['shippingCost']['value'] ?? null),
        );
    }

    protected function candidateFromItem(array $item): ProductCandidate
    {
        $availability = strtolower($item['estimatedAvailabilities'][0]['estimatedAvailabilityStatus'] ?? '');

        return new ProductCandidate(
            providerKey: $this->key(),
            name: ContentSanitizer::text($item['title'] ?? 'eBay item') ?? 'eBay item',
            brand: ContentSanitizer::text($item['brand'] ?? null, 150),
            description: ContentSanitizer::text($item['shortDescription'] ?? null, 2000),
            imageUrl: ContentSanitizer::url($item['image']['imageUrl'] ?? null),
            price: ContentSanitizer::money($item['price']['value'] ?? null),
            originalPrice: ContentSanitizer::money($item['marketingPrice']['originalPrice']['value'] ?? null),
            currency: ContentSanitizer::currency($item['price']['currency'] ?? 'USD'),
            retailerName: 'eBay',
            retailerDomain: 'ebay.com',
            url: ContentSanitizer::url($item['itemWebUrl'] ?? null),
            externalId: $item['itemId'] ?? null,
            gtin: isset($item['gtin']) ? preg_replace('/\D/', '', $item['gtin']) : null,
            mpn: ContentSanitizer::text($item['mpn'] ?? null, 120),
            availability: match (true) {
                str_contains($availability, 'out_of_stock') => 'out_of_stock',
                str_contains($availability, 'limited') => 'low_stock',
                str_contains($availability, 'in_stock') => 'in_stock',
                default => 'unknown',
            },
            condition: self::normalizeCondition($item['condition'] ?? null),
            category: ContentSanitizer::text(explode('|', (string) ($item['categoryPath'] ?? ''))[0] ?: null),
            shippingCost: ContentSanitizer::money($item['shippingOptions'][0]['shippingCost']['value'] ?? null),
        );
    }
}
