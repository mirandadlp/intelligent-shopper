<?php

namespace App\Services\Monitoring;

use App\Models\SaleEvent;
use App\Models\WishlistItem;
use App\Services\Deal\DealCalculator;
use App\Services\Deal\DealIndicatorService;
use App\Services\Deal\OfferEvaluation;
use App\Services\Deal\PriceStatistics;
use App\Services\Deal\UserContext;
use App\Services\Recommendation\BuyOrWaitAdvisor;
use App\Services\Recommendation\Recommendation;
use Illuminate\Support\Collection;

/**
 * Computes the user-specific view of a wishlist item (best offer, checkout/effective price,
 * deal indicator, buy-or-wait recommendation) and caches it on the wishlist_items row so that
 * filtering and sorting remain database queries.
 */
class WishlistItemEvaluator
{
    public function __construct(
        protected DealCalculator $calculator,
        protected PriceStatistics $statistics,
        protected DealIndicatorService $indicators,
        protected BuyOrWaitAdvisor $advisor,
    ) {}

    /** @return array{evaluations: Collection<int, OfferEvaluation>, stats: array, indicator: array, recommendation: Recommendation} */
    public function analyze(WishlistItem $item, ?UserContext $context = null): array
    {
        $item->loadMissing('product', 'user');
        $context ??= UserContext::forUser($item->user);
        $evaluations = $this->calculator->evaluateItem($item, $context);
        $stats = $this->statistics->forProduct($item->product, (int) config('deals.indicators.window_days', 90));
        $best = $evaluations->first(fn (OfferEvaluation $e) => $e->purchasable);

        $indicator = $this->indicators->evaluate($best?->unitPrice, $stats, $best?->checkoutPrice,
            $item->target_price !== null ? (float) $item->target_price : null);

        $retailerIds = $evaluations->map(fn ($e) => $e->offer->retailer_id)->unique()->all();
        $events = SaleEvent::where('is_confirmed', true)
            ->where('starts_on', '>=', now()->startOfDay())
            ->where(fn ($q) => $q->whereIn('retailer_id', $retailerIds)
                ->orWhere(fn ($q) => $q->whereNull('retailer_id')->where('category_id', $item->product->category_id)))
            ->with('retailer')->get();

        $recommendation = $this->advisor->advise($item, $evaluations, $stats, $events);

        return compact('evaluations', 'stats', 'indicator', 'recommendation');
    }

    public function evaluate(WishlistItem $item, ?UserContext $context = null): WishlistItem
    {
        $result = $this->analyze($item, $context);
        $best = $result['evaluations']->first(fn (OfferEvaluation $e) => $e->purchasable);
        $target = $item->target_price !== null ? (float) $item->target_price : null;
        $reference = $best?->referencePrice;

        $item->forceFill([
            'best_offer_id' => $best?->offer->id,
            'best_price' => $best?->unitPrice,
            'best_checkout_price' => $best?->checkoutPrice,
            'best_effective_price' => $best?->effectivePrice,
            'best_cashback_amount' => $best?->cashbackAmount ?: null,
            'best_cashback_rate' => $best?->cashbackOffer?->rate_type === 'percent' ? (float) $best->cashbackOffer->rate : null,
            'reference_price' => $reference,
            'discount_pct' => $best?->discountPct(),
            'savings_amount' => ($best && $reference && $reference > $best->unitPrice) ? round(($reference - $best->unitPrice) * $item->quantity + $best->promoDiscount, 2) : ($best?->promoDiscount ?: null),
            'target_gap_pct' => ($best && $target) ? round(($best->checkoutPrice - $target) / $target * 100, 2) : null,
            'has_promo_code' => $result['evaluations']->contains(fn ($e) => count($e->appliedCodes) > 0),
            'has_free_shipping' => $best ? $best->shipping === 0.0 : false,
            'deal_indicator' => $result['indicator']['primary'],
            'recommendation' => $result['recommendation']->code,
            'recommendation_reason' => $result['recommendation']->explanation(),
            'evaluated_at' => now(),
        ])->save();

        return $item;
    }
}
