<?php

namespace App\Services\Monitoring;

use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\RetailerOffer;
use App\Models\RetailerProduct;
use App\Services\Currency\CurrencyConverter;
use App\Services\Providers\Data\OfferData;
use InvalidArgumentException;

/**
 * Persists a freshly observed offer: updates the current retailer_offers row and appends a
 * timestamped price_history observation (unique per listing + timestamp). Prices are stored in
 * the product's reference currency with the original source price/currency and rate retained.
 */
class OfferRecorder
{
    public function __construct(protected CurrencyConverter $currency)
    {
    }

    /** @return array{offer: RetailerOffer, is_new: bool, previous_price: ?float, previous_availability: ?string, price_changed: bool, observation_recorded: bool} */
    public function record(RetailerProduct $listing, OfferData $data): array
    {
        $product = $listing->product ?? Product::findOrFail($listing->product_id);
        $target = $product->reference_currency ?: 'USD';
        $rate = 1.0;
        $source = null;
        if ($data->currency !== $target) {
            try {
                $rate = $this->currency->rate($data->currency, $target);
                $source = ['price' => $data->price, 'currency' => $data->currency];
            } catch (InvalidArgumentException) {
                $target = $data->currency; // keep source currency when no rate is known
            }
        }
        $price = round($data->price * $rate, 2);
        $original = $data->originalPrice !== null ? round($data->originalPrice * $rate, 2) : null;
        $shipping = $data->shippingCost !== null ? round($data->shippingCost * $rate, 2) : null;
        $now = now()->startOfSecond();

        $offer = RetailerOffer::firstOrNew(['retailer_product_id' => $listing->id]);
        $isNew = ! $offer->exists;
        $previousPrice = $isNew ? null : (float) $offer->price;
        $previousAvailability = $isNew ? null : $offer->availability;
        $changed = $isNew || abs($previousPrice - $price) >= 0.01;

        $retailer = $listing->retailer;
        $offer->fill([
            'product_id' => $listing->product_id,
            'retailer_id' => $listing->retailer_id,
            'price' => $price,
            'original_price' => ($original !== null && $original > $price) ? $original : null,
            'currency' => $target,
            'source_price' => $source['price'] ?? null,
            'source_currency' => $source['currency'] ?? null,
            'exchange_rate' => $source ? $rate : null,
            'shipping_cost' => $shipping,
            'availability' => $data->availability,
            'condition' => $data->condition,
            'variant_label' => $data->variantLabel ?? $offer->variant_label,
            'is_online' => $data->isOnline,
            'is_in_store' => $data->isInStore || (bool) $retailer?->has_in_store,
            'pickup_available' => (bool) $retailer?->offers_pickup,
            'same_day_delivery' => (bool) $retailer?->offers_same_day,
            'ships_internationally' => (bool) $retailer?->ships_internationally,
            'tags' => $data->tags ?: ($offer->tags ?? []),
            'verification_status' => $data->availability === 'out_of_stock' ? 'unavailable' : ($data->verified ? 'verified' : 'unverified'),
            'expires_at' => $data->expiresAt,
            'discovered_at' => $offer->discovered_at ?? $now,
            'last_verified_at' => $now,
            'source_provider' => $data->providerKey,
            'is_demo' => $data->isDemo,
        ]);
        if ($changed && ! $isNew) {
            $offer->previous_price = $previousPrice;
            $offer->last_price_change_at = $now;
        }
        $offer->save();

        $inserted = PriceHistory::query()->insertOrIgnore([
            'product_id' => $listing->product_id,
            'retailer_product_id' => $listing->id,
            'retailer_id' => $listing->retailer_id,
            'price' => $price,
            'original_price' => $offer->original_price,
            'shipping_cost' => $shipping,
            'currency' => $target,
            'source_price' => $source['price'] ?? null,
            'source_currency' => $source['currency'] ?? null,
            'exchange_rate' => $source ? $rate : null,
            'availability' => $data->availability,
            'source' => $data->providerKey,
            'is_demo' => $data->isDemo,
            'observed_at' => $now,
            'created_at' => $now,
        ]);

        $listing->forceFill(['last_checked_at' => $now, 'last_error' => null])->save();

        return [
            'offer' => $offer,
            'is_new' => $isNew,
            'previous_price' => $previousPrice,
            'previous_availability' => $previousAvailability,
            'price_changed' => $changed && ! $isNew,
            'observation_recorded' => $inserted > 0,
        ];
    }

    /** Recompute product-level summary columns from current offers and recorded history. */
    public function refreshProductSummary(Product $product): Product
    {
        $offers = RetailerOffer::where('product_id', $product->id)
            ->whereHas('retailerProduct', fn ($q) => $q->where('is_active', true)->where('match_status', 'matched'))
            ->get();
        $available = $offers->filter(fn ($o) => $o->isPurchasable());
        $lowest = $available->sortBy('price')->first();

        $previousLowest = $product->lowest_price !== null ? (float) $product->lowest_price : null;
        $newLowest = $lowest ? (float) $lowest->price : null;

        $history = PriceHistory::where('product_id', $product->id)->whereNotIn('availability', ['out_of_stock']);
        $minRow = (clone $history)->orderBy('price')->orderByDesc('observed_at')->first();

        $product->fill([
            'lowest_price' => $newLowest,
            'lowest_offer_retailer_id' => $lowest?->retailer_id,
            'reference_price' => $offers->max('original_price') ?? $product->reference_price,
            'lowest_recorded_price' => $minRow?->price,
            'lowest_recorded_at' => $minRow?->observed_at,
            'highest_recorded_price' => (clone $history)->max('price'),
            'availability' => $available->isEmpty()
                ? ($offers->isEmpty() ? 'unknown' : 'out_of_stock')
                : ($available->contains('availability', 'in_stock') ? 'in_stock' : $available->first()->availability),
        ]);
        if ($previousLowest !== null && $newLowest !== null && abs($previousLowest - $newLowest) >= 0.01) {
            $product->last_price_change_at = now();
            $product->last_price_change_pct = round(($newLowest - $previousLowest) / $previousLowest * 100, 2);
        }
        $product->save();

        return $product;
    }
}
