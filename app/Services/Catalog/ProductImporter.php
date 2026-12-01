<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Retailer;
use App\Models\RetailerProduct;
use App\Services\Monitoring\OfferRecorder;
use App\Services\Providers\Data\OfferData;
use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Demo\DemoCatalog;
use App\Services\Security\ContentSanitizer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates or reuses canonical products (deduplicated by fingerprint) and attaches retailer
 * listings. A product saved by many users is stored — and monitored — once.
 */
class ProductImporter
{
    public function __construct(protected OfferRecorder $recorder, protected ProductMatcher $matcher)
    {
    }

    /** Create/reuse the canonical product for a provider candidate and attach its listing + current offer. */
    public function importCandidate(ProductCandidate $c, ?int $categoryId = null): Product
    {
        return DB::transaction(function () use ($c, $categoryId) {
            $brand = Brand::findOrCreateByName($c->brand);
            $fingerprint = Product::makeFingerprint($c->name, $brand?->name, $c->gtin, $c->mpn);
            $product = Product::firstOrNew(['fingerprint' => $fingerprint]);
            if (! $product->exists) {
                $product->fill([
                    'name' => ContentSanitizer::text($c->name) ?? 'Untitled product',
                    'brand_id' => $brand?->id,
                    'category_id' => $categoryId ?? $this->resolveCategory($c->category)?->id,
                    'gtin' => $c->gtin,
                    'mpn' => $c->mpn,
                    'sku' => $c->sku,
                    'description' => ContentSanitizer::text($c->description, 2000),
                    'image_url' => ContentSanitizer::url($c->imageUrl),
                    'reference_currency' => $c->currency,
                    'reference_price' => $c->originalPrice,
                    'is_demo' => $c->isDemo,
                    'next_check_at' => now(),
                ])->save();
            } else {
                $product->fill(array_filter([
                    'image_url' => $product->image_url ?: ContentSanitizer::url($c->imageUrl),
                    'description' => $product->description ?: ContentSanitizer::text($c->description, 2000),
                    'gtin' => $product->gtin ?: $c->gtin,
                    'category_id' => $product->category_id ?: ($categoryId ?? $this->resolveCategory($c->category)?->id),
                ]))->save();
            }

            foreach ($c->variants as $variant) {
                $this->variant($product, $variant['size'] ?? null, $variant['color'] ?? null, 'new', $variant['sku'] ?? null, $variant['gtin'] ?? null);
            }

            if ($c->url || $c->externalId) {
                $this->attachListing($product, $c);
            }

            return $product->fresh();
        });
    }

    /** Attach a listing (and record its current offer, if a price was provided by the source). */
    public function attachListing(Product $product, ProductCandidate $c, bool $verifyMatch = false): ?RetailerProduct
    {
        $domain = $c->retailerDomain ?: ($c->url ? strtolower(preg_replace('/^www\./', '', (string) parse_url($c->url, PHP_URL_HOST))) : null);
        if (! $domain) {
            return null;
        }
        $demo = DemoCatalog::RETAILERS[$domain] ?? null;
        $retailer = Retailer::findOrCreateByDomain($domain, $demo['name'] ?? $c->retailerName, $demo ? [
            'is_demo' => true,
            'free_shipping_threshold' => $demo['free_shipping_threshold'],
            'standard_shipping_cost' => $demo['shipping'],
            'has_in_store' => $demo['in_store'],
            'is_marketplace' => $demo['marketplace'] ?? false,
        ] : ['currency' => $c->currency]);

        $match = new MatchResult('matched', 1.0, ['Added by user.']);
        if ($verifyMatch) {
            $match = $this->matcher->match($product, $c->name, $c->gtin, $c->mpn, $c->brand, $c->condition, 'any');
        }

        $listing = RetailerProduct::updateOrCreate(
            ['retailer_id' => $retailer->id, 'external_id' => Str::limit($c->externalId ?: 'url:'.sha1((string) $c->url), 190, '')],
            [
                'product_id' => $product->id,
                'url' => $c->url ? Str::limit($c->url, 2000, '') : null,
                'title' => ContentSanitizer::text($c->name),
                'source_provider' => $c->providerKey,
                'match_confidence' => $match->confidence,
                'match_status' => $match->status,
                'match_notes' => implode(' ', $match->notes),
                'is_active' => true,
            ]
        );

        if ($c->price !== null && $match->status === 'matched') {
            $listing->setRelation('product', $product);
            $listing->setRelation('retailer', $retailer);
            $this->recorder->record($listing, new OfferData(
                providerKey: $c->providerKey,
                price: $c->price,
                currency: $c->currency,
                originalPrice: $c->originalPrice,
                availability: $c->availability,
                shippingCost: $c->shippingCost,
                condition: $c->condition,
                title: $c->name,
                gtin: $c->gtin,
                mpn: $c->mpn,
                verified: ! $c->isDemo,
                isDemo: $c->isDemo,
            ));
            $this->recorder->refreshProductSummary($product);
        }

        return $listing;
    }

    /** Manual entry: a product with no source data. A product URL, when given, becomes a monitored listing. */
    public function createManual(array $data): Product
    {
        return DB::transaction(function () use ($data) {
            $brand = Brand::findOrCreateByName($data['brand'] ?? null);
            $fingerprint = Product::makeFingerprint($data['name'], $brand?->name, $data['gtin'] ?? null, $data['model'] ?? null);
            $product = Product::firstOrCreate(['fingerprint' => $fingerprint], [
                'name' => ContentSanitizer::text($data['name']),
                'brand_id' => $brand?->id,
                'category_id' => $data['category_id'] ?? null,
                'model' => ContentSanitizer::text($data['model'] ?? null, 120),
                'mpn' => ContentSanitizer::text($data['model'] ?? null, 120),
                'sku' => ContentSanitizer::text($data['sku'] ?? null, 120),
                'gtin' => isset($data['gtin']) ? preg_replace('/\D/', '', $data['gtin']) ?: null : null,
                'description' => ContentSanitizer::text($data['description'] ?? null, 2000),
                'image_url' => ContentSanitizer::url($data['image_url'] ?? null),
                'reference_currency' => $data['currency'] ?? 'USD',
                'next_check_at' => now(),
            ]);

            if (! empty($data['product_url'])) {
                $host = strtolower(preg_replace('/^www\./', '', (string) parse_url($data['product_url'], PHP_URL_HOST)));
                $retailer = Retailer::findOrCreateByDomain($host);
                RetailerProduct::firstOrCreate(
                    ['retailer_id' => $retailer->id, 'external_id' => 'url:'.sha1($data['product_url'])],
                    ['product_id' => $product->id, 'url' => $data['product_url'], 'title' => $product->name,
                        'source_provider' => 'structured_data', 'match_status' => 'matched', 'match_confidence' => 0.9,
                        'match_notes' => 'URL provided by user.']
                );
            }

            return $product;
        });
    }

    public function variant(Product $product, ?string $size, ?string $color, string $condition = 'new', ?string $sku = null, ?string $gtin = null): ?ProductVariant
    {
        if (! $size && ! $color && $condition === 'new') {
            return null;
        }
        $signature = ProductVariant::makeSignature($size, $color, $condition);

        return ProductVariant::firstOrCreate(['product_id' => $product->id, 'signature' => $signature], [
            'size' => ContentSanitizer::text($size, 60),
            'color' => ContentSanitizer::text($color, 60),
            'condition' => $condition,
            'sku' => $sku,
            'gtin' => $gtin,
        ]);
    }

    /** Best-effort mapping of a free-text category (e.g. "Home > Candles") to the category tree. */
    public function resolveCategory(?string $text): ?Category
    {
        if (! $text) {
            return null;
        }
        $slug = Str::slug($text);
        if ($cat = Category::where('slug', $slug)->first()) {
            return $cat;
        }
        $parts = array_reverse(array_map('trim', preg_split('/[>\/|]/', $text)));
        foreach ($parts as $part) {
            $needle = Str::lower($part);
            if ($needle === '') {
                continue;
            }
            $cat = Category::whereRaw('LOWER(name) = ?', [$needle])->first()
                ?? Category::whereRaw('LOWER(name) LIKE ?', ['%'.$needle.'%'])->first();
            if ($cat) {
                return $cat;
            }
        }

        return null;
    }
}
