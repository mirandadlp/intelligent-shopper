<?php

namespace App\Services\Providers\StructuredData;

use App\Models\RetailerProduct;
use App\Services\Providers\AbstractProvider;
use App\Services\Providers\Contracts\ProductUrlLookupProvider;
use App\Services\Providers\Contracts\RetailerPricingProvider;
use App\Services\Providers\Data\OfferData;
use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\ProviderRegistry;
use App\Services\Security\BlockedByRobotsException;
use App\Services\Security\ContentSanitizer;
use App\Services\Security\SafeHttpClient;
use App\Services\Security\UnsafeUrlException;
use Illuminate\Support\Str;

/**
 * Reads publicly published structured product data from a retailer product page.
 * Honors robots.txt and never attempts to bypass CAPTCHAs, logins or bot protection:
 * a 401/403/429 or challenge page is reported as "access restricted".
 */
class StructuredDataProvider extends AbstractProvider implements ProductUrlLookupProvider, RetailerPricingProvider
{
    public function __construct(
        protected SafeHttpClient $http,
        protected StructuredDataParser $parser,
        protected ProviderRegistry $registry,
        array $config = [],
    ) {
        parent::__construct($config);
    }

    public function key(): string
    {
        return 'structured_data';
    }

    public function supportsUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://#i', $url);
    }

    public function supportsListing(RetailerProduct $listing): bool
    {
        return ! empty($listing->url) && in_array($listing->source_provider, ['structured_data', 'manual'], true);
    }

    public function lookupUrl(string $url): ProductCandidate
    {
        $data = $this->registry->call($this, 'lookup_url', $url, fn () => $this->fetchStructured($url));
        $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)));

        return new ProductCandidate(
            providerKey: $this->key(),
            name: $data['name'],
            brand: $data['brand'] ?? null,
            description: $data['description'] ?? null,
            imageUrl: ContentSanitizer::url($data['image'] ?? null),
            price: $data['price'] ?? null,
            originalPrice: $data['original_price'] ?? null,
            currency: $data['currency'] ?? 'USD',
            retailerName: $data['site_name'] ?? Str::headline(explode('.', $host)[0]),
            retailerDomain: $host,
            url: $url,
            externalId: 'url:'.sha1($this->canonicalUrl($url)),
            gtin: $data['gtin'] ?? null,
            mpn: $data['mpn'] ?? null,
            sku: $data['sku'] ?? null,
            availability: $data['availability'] ?? 'unknown',
            condition: $data['condition'] ?? 'new',
            category: $data['category'] ?? null,
            shippingCost: $data['shipping_cost'] ?? null,
            variants: $data['variants'] ?? [],
        );
    }

    public function fetchOffer(RetailerProduct $listing): OfferData
    {
        $data = $this->registry->call($this, 'fetch_offer', $listing->url, fn () => $this->fetchStructured($listing->url));
        if (($data['price'] ?? null) === null) {
            throw new ProviderException('No price is published in the structured data for this page.');
        }

        return new OfferData(
            providerKey: $this->key(),
            price: $data['price'],
            currency: $data['currency'] ?? 'USD',
            originalPrice: $data['original_price'] ?? null,
            availability: $data['availability'] ?? 'unknown',
            shippingCost: $data['shipping_cost'] ?? null,
            condition: $data['condition'] ?? 'new',
            title: $data['name'] ?? null,
            gtin: $data['gtin'] ?? null,
            mpn: $data['mpn'] ?? null,
            verified: ($data['source'] ?? '') === 'json-ld',
        );
    }

    /** Canonical form used to deduplicate listing URLs (drops tracking parameters and fragments). */
    public function canonicalUrl(string $url): string
    {
        $parts = parse_url($url);
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter($query, fn ($k) => ! preg_match('/^(utm_|gclid|fbclid|ref|tag|affiliate|irclickid|cjevent)/i', (string) $k), ARRAY_FILTER_USE_KEY);
        ksort($query);

        return strtolower($parts['host'] ?? '').rtrim($parts['path'] ?? '/', '/').($query ? '?'.http_build_query($query) : '');
    }

    protected function fetchStructured(string $url): array
    {
        try {
            $response = $this->http->get($url);
        } catch (UnsafeUrlException $e) {
            throw new ProviderException('This URL is not allowed: '.$e->getMessage());
        } catch (BlockedByRobotsException $e) {
            throw new ProviderException($e->getMessage());
        }

        if (in_array($response->status(), [401, 403, 429, 503], true)) {
            throw new ProviderException('The retailer restricts automated access to this page (HTTP '.$response->status().'). Add the product manually or connect an authorized data source.', $response->status() === 429 || $response->status() === 503, $response->status());
        }
        if (! $response->successful()) {
            throw new ProviderException('The page could not be retrieved (HTTP '.$response->status().').', $response->serverError(), $response->status());
        }

        $body = $response->body();
        if (preg_match('/captcha|are you a robot|access denied|cf-chl|px-captcha/i', substr($body, 0, 20000)) && ! str_contains($body, 'ld+json')) {
            throw new ProviderException('The retailer presented an access challenge. Automated access is not permitted, so this page cannot be read.');
        }

        $data = $this->parser->parse($body, $url);
        if (! $data || empty($data['name'])) {
            throw new ProviderException('No structured product information was found on this page.');
        }

        return $data;
    }
}
