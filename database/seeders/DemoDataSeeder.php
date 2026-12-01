<?php

namespace Database\Seeders;

use App\Models\CashbackOffer;
use App\Models\CashbackProvider;
use App\Models\Category;
use App\Models\PriceHistory;
use App\Models\PromotionalCode;
use App\Models\Retailer;
use App\Models\RetailerLocation;
use App\Models\SaleEvent;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use App\Services\Catalog\ProductImporter;
use App\Services\Monitoring\AlertEvaluator;
use App\Services\Monitoring\OfferRecorder;
use App\Services\Monitoring\WishlistItemEvaluator;
use App\Services\Providers\Data\ProductCandidate;
use App\Services\Providers\Demo\DemoCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * DEMONSTRATION DATA — clearly labelled sample products for local testing.
 * Brands, retailers (.test domains), promotions and the simulated price history below are fictional
 * and flagged is_demo = true so the interface marks them "Demo data".
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::where('email', 'demo@example.com')->firstOrFail();
        $importer = app(ProductImporter::class);
        $recorder = app(OfferRecorder::class);

        // Demo retailers
        foreach (DemoCatalog::RETAILERS as $domain => $r) {
            $retailer = Retailer::updateOrCreate(['domain' => $domain], [
                'name' => $r['name'], 'slug' => Str::slug($domain), 'is_demo' => true, 'country_code' => 'US', 'currency' => 'USD',
                'free_shipping_threshold' => $r['free_shipping_threshold'], 'standard_shipping_cost' => $r['shipping'],
                'has_in_store' => $r['in_store'], 'offers_pickup' => $r['in_store'], 'is_marketplace' => $r['marketplace'] ?? false,
                'is_authorized' => ! ($r['marketplace'] ?? false), 'ships_to' => ['US', 'CA'], 'ships_internationally' => true,
            ]);
            if ($r['in_store']) {
                RetailerLocation::updateOrCreate(['retailer_id' => $retailer->id, 'external_id' => 'demo-1'], [
                    'name' => $r['name'].' — Downtown', 'city' => 'Springfield', 'region' => 'IL', 'postal_code' => '62701',
                    'country_code' => 'US', 'latitude' => 39.7990, 'longitude' => -89.6440, 'offers_pickup' => true,
                ]);
            }
        }
        $retailer = fn (string $domain) => Retailer::where('domain', $domain)->first();

        // Collections
        $collections = collect(['Home', 'Beauty', 'Technology', 'Fashion', 'Holiday Shopping'])
            ->mapWithKeys(fn ($name, $i) => [$name => Wishlist::firstOrCreate(['user_id' => $user->id, 'name' => $name], ['sort_order' => $i])]);
        $collectionFor = ['candles-and-home-fragrance' => 'Home', 'home-and-living' => 'Home', 'beauty-and-skincare' => 'Beauty',
            'electronics' => 'Technology', 'smartphones-and-wearables' => 'Technology', 'shoes' => 'Fashion'];
        $targets = ['sandalwood-classic-candle' => 70, 'aurora-noise-cancelling-headphones' => 260, 'hydra-renewal-serum' => 55,
            'trail-runner-gtx' => 125, 'linen-duvet-set-queen' => 200, 'smartwatch-pulse-2' => 180];

        foreach (DemoCatalog::items() as $index => $item) {
            $categoryId = Category::where('slug', $item['category'])->value('id');
            $product = null;
            foreach ($item['offers'] as $offer) {
                $candidate = new ProductCandidate(
                    providerKey: 'demo', name: $item['name'], brand: $item['brand'], description: $item['description'],
                    imageUrl: $item['image'], price: $offer['price'], originalPrice: $offer['original'] ?? null, currency: 'USD',
                    retailerName: $offer['retailer'], retailerDomain: $offer['domain'], url: 'https://'.$offer['domain'].'/demo/'.$item['slug'],
                    externalId: 'demo:'.$item['slug'].':'.$offer['domain'], gtin: $item['gtin'], availability: $offer['availability'] ?? 'in_stock',
                    shippingCost: $offer['shipping'] ?? null, isDemo: true,
                );
                $product = $product ? tap($product, fn ($p) => $importer->attachListing($p, $candidate)) : $importer->importCandidate($candidate, $categoryId);
            }

            // Simulated 120-day history (DEMO ONLY): gentle noise + one promotional dip per listing
            foreach ($product->retailerProducts()->with('offer')->get() as $listing) {
                $base = (float) ($listing->offer->original_price ?? $listing->offer->price);
                $seed = crc32($listing->external_id);
                mt_srand($seed);
                $dipStart = mt_rand(20, 100);
                for ($d = 120; $d >= 1; $d -= 2) {
                    $factor = 1 - (mt_rand(0, 6) / 100);
                    if ($d <= $dipStart && $d > $dipStart - 8) {
                        $factor -= 0.12;
                    }
                    PriceHistory::query()->insertOrIgnore([
                        'product_id' => $product->id, 'retailer_product_id' => $listing->id, 'retailer_id' => $listing->retailer_id,
                        'price' => round($base * $factor, 2), 'currency' => 'USD', 'availability' => 'in_stock', 'source' => 'demo',
                        'is_demo' => true, 'observed_at' => now()->subDays($d)->setTime(9, 0), 'created_at' => now(),
                    ]);
                }
                mt_srand();
            }
            $recorder->refreshProductSummary($product);

            $wi = WishlistItem::firstOrCreate(['user_id' => $user->id, 'product_id' => $product->id, 'product_variant_id' => null], [
                'wishlist_id' => $collections[$collectionFor[$item['category']] ?? 'Holiday Shopping']->id,
                'target_price' => $targets[$item['slug']] ?? null,
                'currency' => 'USD', 'country_code' => 'US', 'monitoring_frequency' => 'daily', 'status' => 'active',
                'desired_purchase_date' => $index === 0 ? now()->addDays(5)->toDateString() : ($index === 4 ? now()->addDays(40)->toDateString() : null),
                'notes' => 'Sample product (demo data).',
            ]);
            AlertEvaluator::syncDefaultAlerts($wi);
            $product->forceFill(['last_checked_at' => now()->subHours(3), 'next_check_at' => now()->addHours(21), 'monitoring_status' => 'ok'])->save();
        }

        // Demo promotional codes
        $codes = [
            ['northwind-home.test', 'HOME15', 'percent', 15, ['min_purchase' => 50, 'expires_at' => now()->addDays(4), 'verification_status' => 'verified', 'title' => '15% off home goods over $50']],
            ['meridian-beauty.test', 'GLOW10', 'fixed', 10, ['min_purchase' => 60, 'expires_at' => now()->addDays(12), 'verification_status' => 'unverified', 'title' => '$10 off $60+']],
            ['meridian-beauty.test', 'SHIPFREE', 'free_shipping', 0, ['expires_at' => now()->addDays(30), 'verification_status' => 'verified', 'stackable' => true]],
            ['voltline-electronics.test', 'VOLT20', 'percent', 20, ['max_discount' => 40, 'first_time_customer_only' => true, 'expires_at' => now()->addDays(2), 'verification_status' => 'verified', 'title' => '20% off first order (max $40)']],
            ['harbor-outfitters.test', 'TRAIL25', 'fixed', 25, ['min_purchase' => 100, 'excludes_sale_items' => true, 'expires_at' => now()->addDays(20), 'verification_status' => 'reported']],
            ['atlas-marketplace.test', 'OLDCODE', 'percent', 30, ['expires_at' => now()->subDays(3), 'verification_status' => 'expired']],
        ];
        foreach ($codes as [$domain, $code, $type, $value, $extra]) {
            PromotionalCode::updateOrCreate(['retailer_id' => $retailer($domain)->id, 'code' => $code], array_merge([
                'discount_type' => $type, 'discount_value' => $value, 'currency' => 'USD', 'scope' => 'sitewide', 'source' => 'demo',
                'is_demo' => true, 'last_checked_at' => now()->subHours(6), 'starts_at' => now()->subDays(5),
                'restrictions' => 'Demo code — not valid at any real retailer.',
            ], $extra));
        }

        // Demo cashback offers
        $rakuten = CashbackProvider::where('slug', 'rakuten')->first();
        $top = CashbackProvider::where('slug', 'topcashback')->first();
        $cashback = [
            [$rakuten, 'northwind-home.test', 6, ['previous_rate' => 4]],
            [$top, 'northwind-home.test', 7.5, ['max_cashback' => 25]],
            [$rakuten, 'meridian-beauty.test', 8, []],
            [$top, 'voltline-electronics.test', 3, ['exclusions' => 'Excludes gift cards and Apple products.']],
            [$rakuten, 'harbor-outfitters.test', 5, ['expires_at' => now()->addDays(9)]],
        ];
        foreach ($cashback as [$provider, $domain, $rate, $extra]) {
            CashbackOffer::updateOrCreate(['cashback_provider_id' => $provider->id, 'retailer_id' => $retailer($domain)->id], array_merge([
                'rate_type' => 'percent', 'rate' => $rate, 'currency' => 'USD', 'requires_membership' => true,
                'requirements' => 'Activate through the provider before purchasing.', 'verification_status' => 'unverified',
                'last_verified_at' => now()->subDay(), 'is_demo' => true,
            ], $extra));
        }

        // A confirmed (demo) retailer promotion
        SaleEvent::updateOrCreate(['name' => 'Northwind Home Anniversary Sale (Demo)', 'user_id' => null], [
            'retailer_id' => $retailer('northwind-home.test')->id, 'type' => 'retailer_promotion', 'is_confirmed' => true,
            'starts_on' => now()->addDays(10)->toDateString(), 'ends_on' => now()->addDays(17)->toDateString(),
            'discount_summary' => 'Up to 25% off bedding and candles', 'is_demo' => true,
            'description' => 'Demonstration event for a fictional retailer.',
        ]);

        // Compute per-user evaluations
        $evaluator = app(WishlistItemEvaluator::class);
        WishlistItem::where('user_id', $user->id)->get()->each(fn ($i) => $evaluator->evaluate($i));
    }
}
