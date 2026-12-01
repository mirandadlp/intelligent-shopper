<?php

namespace App\Services\Deal;

use App\Models\CashbackOffer;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\RetailerOffer;
use App\Models\WishlistItem;
use App\Services\Currency\CurrencyConverter;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Deal intelligence engine.
 *
 *   Checkout price  = retailer price × qty − eligible promotional discounts + shipping + estimated tax
 *   Effective price = checkout price − eligible estimated cashback
 *
 * Codes are only combined when every code involved is explicitly marked stackable.
 */
class DealCalculator
{
    public function __construct(
        protected PromoEligibility $promoEligibility,
        protected CashbackEligibility $cashbackEligibility,
        protected TaxEstimator $taxEstimator,
        protected CurrencyConverter $currency,
    ) {
    }

    /**
     * @param  Collection<int, PromotionalCode>|null  $codes  Candidate codes (defaults to usable codes for the retailer)
     * @param  Collection<int, CashbackOffer>|null  $cashbackOffers
     */
    public function evaluate(RetailerOffer $offer, Product $product, UserContext $context, int $quantity = 1, ?Collection $codes = null, ?Collection $cashbackOffers = null): OfferEvaluation
    {
        $quantity = max(1, $quantity);
        $offer->loadMissing('retailer', 'retailerProduct');
        $retailer = $offer->retailer;
        $notes = [];

        try {
            $rate = $this->currency->rate($offer->currency, $context->currency);
            $currency = $context->currency;
        } catch (InvalidArgumentException) {
            $rate = 1.0;
            $currency = $offer->currency;
            $notes[] = "Shown in {$offer->currency}; no conversion rate available.";
        }
        if ($rate !== 1.0) {
            $notes[] = sprintf('Converted from %s at an estimated rate of %.4f.', $offer->currency, $rate);
        }

        $unit = round((float) $offer->price * $rate, 2);
        $subtotal = round($unit * $quantity, 2);
        $reference = $offer->original_price !== null ? round((float) $offer->original_price * $rate, 2)
            : ($product->reference_price !== null ? round((float) $product->reference_price * $this->safeRate($product->reference_currency, $currency), 2) : null);

        // Shipping before promotions (free-shipping thresholds are re-checked after discounts)
        $baseShipping = $offer->shipping_cost !== null ? (float) $offer->shipping_cost * $rate
            : ($retailer?->standard_shipping_cost !== null ? (float) $retailer->standard_shipping_cost * $rate : null);
        if ($offer->shipping_cost === null && $retailer?->standard_shipping_cost !== null) {
            $notes[] = 'Shipping estimated from the retailer\'s standard rate.';
        }

        // Promotional codes
        $codes ??= PromotionalCode::usable()->where('retailer_id', $offer->retailer_id)->get();
        $eligible = [];
        $ineligible = [];
        foreach ($codes as $code) {
            $result = $this->promoEligibility->evaluate($code, $offer, $product, $subtotal, $baseShipping, $context);
            if ($result->eligible) {
                $eligible[] = [$code, $result];
            } else {
                $ineligible[] = ['id' => $code->id, 'code' => $code->code, 'reasons' => $result->reasons];
            }
        }
        [$applied, $discount, $freeShipping] = $this->bestCodeCombination($eligible, $subtotal);

        $discounted = max(0, $subtotal - $discount);
        $shipping = $baseShipping;
        if ($freeShipping) {
            $shipping = 0.0;
        } elseif ($retailer?->free_shipping_threshold !== null && $discounted >= (float) $retailer->free_shipping_threshold * $rate) {
            $shipping = 0.0;
        } elseif ($shipping !== null) {
            $shipping = round($shipping, 2);
        }
        if ($shipping === null) {
            $notes[] = 'Shipping cost unknown — not included.';
        }

        $taxRate = $this->taxEstimator->rate($context);
        if ($taxRate == 0.0 && $context->taxRateOverride === null && ! $context->region
            && config('deals.tax.regions.'.strtoupper($context->countryCode))) {
            $notes[] = 'Add your state or province in Settings to include estimated sales tax.';
        }
        $tax = round($discounted * $taxRate / 100, 2);
        $checkout = round($discounted + ($shipping ?? 0) + $tax, 2);

        // Cashback (best single provider; providers cannot be combined for one purchase)
        $cashbackOffers ??= CashbackOffer::usable()->with('provider')->where('retailer_id', $offer->retailer_id)->get();
        $bestCashback = null;
        $bestCashbackAmount = 0.0;
        $cashbackNotes = [];
        foreach ($cashbackOffers as $cb) {
            $r = $this->cashbackEligibility->evaluate($cb, $offer, $product, $discounted, $context);
            if ($r->eligible && $r->amount > $bestCashbackAmount) {
                $bestCashback = $cb;
                $bestCashbackAmount = $r->amount;
                $cashbackNotes = $r->notes;
            }
        }

        $purchasable = $offer->isPurchasable();
        if (! $purchasable) {
            $notes[] = 'Not currently purchasable ('.str_replace('_', ' ', $offer->availability).', '.$offer->verification_status.').';
        }
        $fresh = $offer->isFresh();
        if (! $fresh) {
            $notes[] = 'Price has not been verified recently.';
        }
        if ($retailer && ! $retailer->shipsTo($context->countryCode)) {
            $notes[] = 'Retailer may not ship to your country.';
        }

        return new OfferEvaluation(
            offer: $offer,
            currency: $currency,
            unitPrice: $unit,
            quantity: $quantity,
            subtotal: $subtotal,
            promoDiscount: round($discount, 2),
            appliedCodes: $applied,
            ineligibleCodes: $ineligible,
            shipping: $shipping,
            taxRate: $taxRate,
            tax: $tax,
            checkoutPrice: $checkout,
            cashbackAmount: round($bestCashbackAmount, 2),
            cashbackOffer: $bestCashback,
            cashbackNotes: $cashbackNotes,
            effectivePrice: round(max(0, $checkout - $bestCashbackAmount), 2),
            referencePrice: $reference,
            purchasable: $purchasable,
            fresh: $fresh,
            exchangeRate: $rate,
            notes: $notes,
        );
    }

    /**
     * Choose the best single code, or a combination of codes when all of them are stackable.
     *
     * @param  array<int, array{0: PromotionalCode, 1: EligibilityResult}>  $eligible
     * @return array{0: array, 1: float, 2: bool}
     */
    public function bestCodeCombination(array $eligible, float $subtotal): array
    {
        $best = [[], 0.0, false, 0.0];
        $describe = fn (PromotionalCode $c, EligibilityResult $r, float $amount) => [
            'id' => $c->id, 'code' => $c->code, 'amount' => round($amount, 2), 'type' => $c->discount_type,
            'description' => $c->describeDiscount(), 'verification_status' => $c->verification_status, 'notes' => $r->notes,
        ];

        // Single best code
        foreach ($eligible as [$code, $result]) {
            $isShip = $code->discount_type === 'free_shipping';
            $value = $result->amount;
            if ($value > $best[3]) {
                $best = [[$describe($code, $result, $value)], $isShip ? 0.0 : $value, $isShip, $value];
            }
        }
        $bestValue = $best[3];

        // Stackable combination: price discounts applied sequentially on the remaining subtotal
        $stackable = array_filter($eligible, fn ($e) => $e[0]->stackable);
        if (count($stackable) > 1) {
            usort($stackable, fn ($a, $b) => $b[1]->amount <=> $a[1]->amount);
            $remaining = $subtotal;
            $total = 0.0;
            $freeShip = false;
            $shipValue = 0.0;
            $applied = [];
            $hasPrice = false;
            foreach ($stackable as [$code, $result]) {
                if ($code->discount_type === 'free_shipping') {
                    if (! $freeShip) {
                        $freeShip = true;
                        $shipValue = $result->amount;
                        $applied[] = $describe($code, $result, $result->amount);
                    }

                    continue;
                }
                if ($hasPrice && $code->discount_type === 'percent') {
                    $amount = min($remaining, round($remaining * ((float) $code->discount_value / 100), 2));
                    if ($code->max_discount !== null) {
                        $amount = min($amount, (float) $code->max_discount);
                    }
                } else {
                    $amount = min($remaining, $result->amount);
                }
                $hasPrice = true;
                $remaining -= $amount;
                $total += $amount;
                $applied[] = $describe($code, $result, $amount);
            }
            if ($total + $shipValue > $bestValue) {
                $best = [$applied, $total, $freeShip, $total + $shipValue];
            }
        }

        return [$best[0], round($best[1], 2), $best[2]];
    }

    /**
     * Evaluate every comparable offer for a wishlist item, best first.
     *
     * @return Collection<int, OfferEvaluation>
     */
    public function evaluateItem(WishlistItem $item, ?UserContext $context = null, bool $includeExcluded = false): Collection
    {
        $item->loadMissing('product.brand', 'product.category.parent', 'user');
        $context ??= UserContext::forUser($item->user);
        $product = $item->product;

        $offers = RetailerOffer::with(['retailer', 'retailerProduct'])
            ->where('product_id', $product->id)
            ->whereHas('retailerProduct', fn ($q) => $q->where('is_active', true)->where('match_status', 'matched'))
            ->get();

        $retailerIds = $offers->pluck('retailer_id')->unique();
        $codes = PromotionalCode::usable()->whereIn('retailer_id', $retailerIds)->get()->groupBy('retailer_id');
        $cashback = CashbackOffer::usable()->with('provider')->whereIn('retailer_id', $retailerIds)->get()->groupBy('retailer_id');

        return $offers
            ->filter(fn (RetailerOffer $o) => $includeExcluded || ! in_array($o->retailer_id, $context->excludedRetailerIds, true))
            ->filter(fn (RetailerOffer $o) => $this->isEquivalent($o, $item))
            ->map(fn (RetailerOffer $o) => $this->evaluate($o, $product, $context, (int) $item->quantity,
                $codes->get($o->retailer_id, collect()), $cashback->get($o->retailer_id, collect())))
            ->sort(function (OfferEvaluation $a, OfferEvaluation $b) {
                // Purchasable first, then lowest checkout price (cashback is not guaranteed so it does not rank offers)
                return [! $a->purchasable, $a->checkoutPrice, $a->effectivePrice] <=> [! $b->purchasable, $b->checkoutPrice, $b->effectivePrice];
            })
            ->values();
    }

    /** Only compare equivalent products: same condition and (when chosen) the same variant. */
    public function isEquivalent(RetailerOffer $offer, WishlistItem $item): bool
    {
        if (($item->preferred_condition ?: 'new') !== 'any' && $offer->condition !== ($item->preferred_condition ?: 'new')) {
            return false;
        }
        $listingVariant = $offer->retailerProduct?->product_variant_id;
        if ($item->product_variant_id && $listingVariant && $listingVariant !== $item->product_variant_id) {
            return false;
        }

        return true;
    }

    protected function safeRate(string $from, string $to): float
    {
        try {
            return $this->currency->rate($from, $to);
        } catch (InvalidArgumentException) {
            return 1.0;
        }
    }
}
