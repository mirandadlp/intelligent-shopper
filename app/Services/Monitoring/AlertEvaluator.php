<?php

namespace App\Services\Monitoring;

use App\Models\PriceAlert;
use App\Models\WishlistItem;
use App\Services\Notifications\NotificationDispatcher;

/**
 * Compares a wishlist item's evaluation before and after a monitoring run and raises the
 * relevant notifications (price drop, target reached, lowest recorded, restock, new offer, new code).
 */
class AlertEvaluator
{
    public function __construct(protected NotificationDispatcher $dispatcher)
    {
    }

    /**
     * @param  array{best_checkout_price: ?float, has_promo_code: bool, availability: ?string, offer_ids: array<int,int>}  $before
     * @return int notifications created
     */
    public function evaluate(WishlistItem $item, array $before, array $context = []): int
    {
        $item->loadMissing('product', 'user', 'alerts', 'bestOffer.retailer');
        $user = $item->user;
        $product = $item->product;
        $prefs = $user->preferences();
        $created = 0;
        $currency = $prefs->currency;
        $now = $item->best_checkout_price !== null ? (float) $item->best_checkout_price : null;
        $was = $before['best_checkout_price'];
        $retailer = $item->bestOffer?->retailer?->name ?? 'a retailer';
        $fmt = fn ($v) => $currency.' '.number_format((float) $v, 2);
        $send = function (string $type, string $title, string $body, string $key, string $severity = 'info', array $data = []) use ($user, $item, &$created) {
            if ($this->dispatcher->notify($user, $type, $title, $body, $key, $item, $data, $severity)) {
                $created++;
            }
        };

        // Target price reached (only when crossing the threshold)
        $targetAlert = $item->alerts->firstWhere('type', 'target_price');
        $target = $targetAlert?->is_active === false ? null : ($targetAlert?->threshold_price ?? $item->target_price);
        if ($target !== null && $now !== null && $now <= (float) $target && ($was === null || $was > (float) $target)) {
            $send('target_reached', "Target price reached: {$product->name}",
                "Best checkout price is {$fmt($now)} at {$retailer} (your target: {$fmt($target)}).",
                "target:{$item->id}:".number_format($now, 2, '.', ''), 'success', ['price' => $now]);
            $targetAlert?->forceFill(['last_triggered_at' => now(), 'last_triggered_price' => $now])->save();
        }

        // Price drop above the user's minimum percentage
        if ($was !== null && $now !== null && $now < $was) {
            $dropPct = round(($was - $now) / $was * 100, 1);
            $pctAlert = $item->alerts->firstWhere('type', 'percent_drop');
            $minPct = $pctAlert?->is_active ? (float) $pctAlert->threshold_pct : (float) $prefs->min_price_drop_pct;
            if ($dropPct >= $minPct) {
                $send('price_drop', "Price drop: {$product->name} (−{$dropPct}%)",
                    "Now {$fmt($now)} at {$retailer}, down from {$fmt($was)}.",
                    "drop:{$item->id}:".number_format($now, 2, '.', ''), 'success', ['from' => $was, 'to' => $now, 'pct' => $dropPct]);
            }
        }

        // Lowest recorded price (requires enough history to mean something)
        if (($context['is_lowest_recorded'] ?? false) && $now !== null && ($was === null || $now < $was)) {
            $send('lowest_recorded', "Lowest recorded price: {$product->name}",
                "{$fmt($now)} at {$retailer} is the lowest price recorded since monitoring began.",
                "lowest:{$item->id}:".number_format($now, 2, '.', ''), 'success');
        }

        // Restock
        if ($item->alerts->firstWhere('type', 'restock')?->is_active !== false
            && in_array($before['availability'], ['out_of_stock'], true) && in_array($product->availability, ['in_stock', 'low_stock'], true)) {
            $send('restock', "Back in stock: {$product->name}", "Available again at {$retailer}.",
                "restock:{$item->id}:".now()->format('Y-m-d-H'), 'info');
        }

        // New retailer offers
        $newOfferIds = array_diff($context['offer_ids'] ?? [], $before['offer_ids'] ?? []);
        if ($newOfferIds && ! empty($before['offer_ids'])) {
            $send('new_offer', "New retailer offer: {$product->name}",
                count($newOfferIds).' new retailer offer'.(count($newOfferIds) > 1 ? 's were' : ' was').' found.',
                "newoffer:{$item->id}:".implode('-', $newOfferIds));
        }

        // A promotional code became applicable
        if (! $before['has_promo_code'] && $item->has_promo_code) {
            $send('new_promo_code', "Promo code available: {$product->name}",
                'A promotional code now applies to this item. Check the comparison for details.',
                "promo:{$item->id}:".now()->format('Y-m-d'));
        }

        return $created;
    }

    public static function snapshot(WishlistItem $item): array
    {
        return [
            'best_checkout_price' => $item->best_checkout_price !== null ? (float) $item->best_checkout_price : null,
            'has_promo_code' => (bool) $item->has_promo_code,
            'availability' => $item->product?->availability,
            'offer_ids' => $item->product ? $item->product->offers()->pluck('id')->all() : [],
        ];
    }

    /** Make sure an item has default alert rules matching its preferences. */
    public static function syncDefaultAlerts(WishlistItem $item): void
    {
        if ($item->target_price !== null) {
            PriceAlert::updateOrCreate(['wishlist_item_id' => $item->id, 'type' => 'target_price'],
                ['user_id' => $item->user_id, 'threshold_price' => $item->target_price, 'is_active' => true]);
        }
        PriceAlert::firstOrCreate(['wishlist_item_id' => $item->id, 'type' => 'restock'], ['user_id' => $item->user_id, 'is_active' => true]);
    }
}
