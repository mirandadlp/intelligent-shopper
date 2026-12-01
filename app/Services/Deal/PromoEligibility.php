<?php

namespace App\Services\Deal;

use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\RetailerOffer;

/**
 * Determines whether a promotional code applies to a specific offer and how much it saves.
 * Conservative by design: if a requirement cannot be confirmed the code is not applied.
 */
class PromoEligibility
{
    public function evaluate(PromotionalCode $code, RetailerOffer $offer, Product $product, float $subtotal, ?float $shipping, UserContext $context): EligibilityResult
    {
        if ($code->retailer_id !== $offer->retailer_id) {
            return EligibilityResult::no('Code belongs to a different retailer.');
        }
        if (in_array($code->verification_status, ['expired', 'unavailable'], true)) {
            return EligibilityResult::no('Code is marked '.$code->verification_status.'.');
        }
        if ($code->expires_at && $code->expires_at->isPast()) {
            return EligibilityResult::no('Code expired '.$code->expires_at->toFormattedDateString().'.');
        }
        if ($code->starts_at && $code->starts_at->isFuture()) {
            return EligibilityResult::no('Code is not active until '.$code->starts_at->toFormattedDateString().'.');
        }
        if (! empty($code->countries) && ! in_array(strtoupper($context->countryCode), array_map('strtoupper', $code->countries), true)) {
            return EligibilityResult::no('Code is not valid in your country.');
        }
        if ($code->min_purchase !== null && $subtotal < (float) $code->min_purchase) {
            return EligibilityResult::no(sprintf('Requires a minimum purchase of %s %.2f.', $code->currency, $code->min_purchase));
        }
        if ($code->requires_membership && ! in_array($offer->retailer_id, $context->membershipRetailerIds, true)) {
            return EligibilityResult::no('Requires a retailer membership you have not added to your profile.');
        }
        if ($code->first_time_customer_only && ! in_array($offer->retailer_id, $context->firstTimeRetailerIds, true)) {
            return EligibilityResult::no('First-time customers only.');
        }
        if ($code->excludes_sale_items && $offer->original_price !== null && (float) $offer->original_price > (float) $offer->price) {
            return EligibilityResult::no('Code excludes items that are already on sale.');
        }

        $productId = $product->id;
        $brandId = $product->brand_id;
        $categoryIds = $this->categoryLineage($product);

        if (in_array($productId, $code->excluded_product_ids ?? [], false)) {
            return EligibilityResult::no('This product is excluded from the code.');
        }
        if ($brandId && in_array($brandId, $code->excluded_brand_ids ?? [], false)) {
            return EligibilityResult::no('This brand is excluded from the code.');
        }
        if (array_intersect($categoryIds, $code->excluded_category_ids ?? [])) {
            return EligibilityResult::no('This category is excluded from the code.');
        }

        $inScope = match ($code->scope) {
            'sitewide' => true,
            'product' => in_array($productId, $code->eligible_product_ids ?? [], false),
            'brand' => $brandId && in_array($brandId, $code->eligible_brand_ids ?? [], false),
            'category' => (bool) array_intersect($categoryIds, $code->eligible_category_ids ?? []),
            default => false,
        };
        if (! $inScope) {
            return EligibilityResult::no('This product is not within the code\'s eligible '.$code->scope.'.');
        }

        $amount = match ($code->discount_type) {
            'percent' => round($subtotal * ((float) $code->discount_value / 100), 2),
            'fixed' => min($subtotal, (float) $code->discount_value),
            'free_shipping' => (float) ($shipping ?? 0),
            default => 0.0,
        };
        if ($code->max_discount !== null) {
            $amount = min($amount, (float) $code->max_discount);
        }
        if ($code->currency !== $offer->currency && $code->discount_type === 'fixed') {
            return EligibilityResult::no('Code currency differs from the offer currency.');
        }

        $notes = [];
        if ($code->verification_status !== 'verified') {
            $notes[] = 'Code status: '.$code->verification_status.'.';
        }

        return new EligibilityResult($amount > 0, round($amount, 2), $amount > 0 ? [] : ['Code provides no discount for this order.'], $notes);
    }

    /** @return array<int, int> */
    protected function categoryLineage(Product $product): array
    {
        $ids = [];
        $category = $product->category;
        $guard = 0;
        while ($category && $guard++ < 10) {
            $ids[] = $category->id;
            $category = $category->parent;
        }

        return $ids;
    }
}
