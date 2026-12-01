<?php

namespace App\Services\Providers\SerpApi;

use App\Services\Providers\AbstractProvider;
use App\Services\Providers\Contracts\ProductDiscoveryProvider;
use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Data\SearchContext;
use App\Services\Providers\Exceptions\ProviderNotConfiguredException;
use App\Services\Providers\ProviderRegistry;
use App\Services\Security\ContentSanitizer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Google Shopping results through SerpAPI (https://serpapi.com/google-shopping-api).
 * Paid plan required; each search consumes one SerpAPI credit.
 */
class SerpApiShoppingProvider extends AbstractProvider implements ProductDiscoveryProvider
{
    public function __construct(protected ProviderRegistry $registry, array $config = [])
    {
        parent::__construct($config);
    }

    public function key(): string
    {
        return 'serpapi';
    }

    public function isConfigured(): bool
    {
        return ! empty($this->config['api_key']);
    }

    public function configurationHint(): string
    {
        return 'Set SERPAPI_KEY (paid SerpAPI plan) and SERPAPI_ENABLED=true.';
    }

    public function search(string $query, SearchContext $context): array
    {
        if (! $this->isConfigured()) {
            throw new ProviderNotConfiguredException($this->configurationHint());
        }

        $data = $this->registry->call($this, 'search', $query, fn () => Http::timeout(20)->get('https://serpapi.com/search.json', [
            'engine' => 'google_shopping',
            'q' => $query,
            'gl' => strtolower($context->countryCode ?: ($this->config['country'] ?? 'us')),
            'hl' => 'en',
            'num' => $context->limit,
            'api_key' => $this->config['api_key'],
        ])->throw()->json());

        $results = [];
        foreach (array_slice($data['shopping_results'] ?? [], 0, $context->limit) as $row) {
            $link = $row['link'] ?? $row['product_link'] ?? null;
            $host = $link ? strtolower(preg_replace('/^www\./', '', (string) parse_url($link, PHP_URL_HOST))) : null;
            $source = ContentSanitizer::text($row['source'] ?? null, 160);
            if (! $host || str_contains($host, 'google.')) {
                $host = $source ? Str::slug($source).'.shopping' : null;
            }
            $results[] = new ProductCandidate(
                providerKey: $this->key(),
                name: ContentSanitizer::text($row['title'] ?? 'Product') ?? 'Product',
                imageUrl: ContentSanitizer::url($row['thumbnail'] ?? null),
                price: ContentSanitizer::money($row['extracted_price'] ?? $row['price'] ?? null),
                originalPrice: ContentSanitizer::money($row['extracted_old_price'] ?? null),
                currency: $context->currency,
                retailerName: $source,
                retailerDomain: $host,
                url: ContentSanitizer::url($link),
                externalId: isset($row['product_id']) ? 'gshop:'.$row['product_id'] : null,
                availability: 'unknown',
                condition: self::normalizeCondition($row['second_hand_condition'] ?? null),
                shippingCost: str_contains(strtolower((string) ($row['delivery'] ?? '')), 'free') ? 0.0 : null,
            );
        }

        return $results;
    }
}
