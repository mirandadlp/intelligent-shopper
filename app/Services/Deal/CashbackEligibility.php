<?php

namespace App\Services\Deal;

use App\Models\CashbackOffer;
use App\Models\Product;
use App\Models\RetailerOffer;

/**
 * Estimates cashback for an offer. Cashback is typically calculated on the post-discount,
 * pre-tax, pre-shipping subtotal and is not guaranteed; it is kept separate from checkout price.
 */
class CashbackEligibility
{
    public function evaluate(CashbackOffer $cashback, RetailerOffer $offer, Product $product, float $eligibleSubtotal, UserContext $context): EligibilityResult
    {
        if ($cashback->retailer_id !== $offer->retailer_id) {
            return EligibilityResult::no('Cashback offer is for a different retailer.');
        }
        if (in_array($cashback->verification_status, ['expired', 'unavailable'], true)
            || ($cashback->expires_at && $cashback->expires_at->isPast())) {
            return EligibilityResult::no('Cashback offer has expired.');
        }
        if ($cashback->starts_at && $cashback->starts_at->isFuture()) {
            return EligibilityResult::no('Cashback offer has not started.');
        }
        if ($product->brand_id && in_array($product->brand_id, $cashback->excluded_brand_ids ?? [], false)) {
            return EligibilityResult::no('Brand is excluded from cashback.');
        }
        if ($product->category_id && in_array($product->category_id, $cashback->excluded_category_ids ?? [], false)) {
            return EligibilityResult::no('Category is excluded from cashback.');
        }

        $amount = $cashback->rate_type === 'percent'
            ? $eligibleSubtotal * ((float) $cashback->rate / 100)
            : (float) $cashback->rate;
        if ($cashback->max_cashback !== null) {
            $amount = min($amount, (float) $cashback->max_cashback);
        }

        $notes = [];
        if ($cashback->requires_membership) {
            $notes[] = 'Requires a free account with '.$cashback->provider?->name.'.';
        }
        if ($cashback->new_members_only) {
            $notes[] = 'New members only.';
        }
        $notes[] = 'Cashback is paid after purchase and is not guaranteed.';

        return new EligibilityResult($amount > 0, round($amount, 2), [], $notes);
    }
}
