<?php

namespace App\Services\Recommendation;

use App\Models\SaleEvent;
use App\Models\WishlistItem;
use App\Services\Deal\DealIndicatorService;
use App\Services\Deal\OfferEvaluation;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Rule-based buy-or-wait advice with a plain-language explanation. Uses only verified/current
 * offers, recorded history, the user's target and deadline, and *confirmed* retailer promotions.
 * It never predicts future prices.
 */
class BuyOrWaitAdvisor
{
    public function __construct(protected DealIndicatorService $indicators)
    {
    }

    /**
     * @param  Collection<int, OfferEvaluation>  $evaluations  sorted best first
     * @param  Collection<int, SaleEvent>|null  $confirmedEvents  confirmed upcoming promotions relevant to the item
     */
    public function advise(WishlistItem $item, Collection $evaluations, array $stats, ?Collection $confirmedEvents = null, ?CarbonInterface $now = null): Recommendation
    {
        $now ??= now();
        $cfg = config('deals.recommendations');
        $money = fn (float $v, string $c) => $c.' '.number_format($v, 2);
        $best = $evaluations->first(fn (OfferEvaluation $e) => $e->purchasable);
        $reasons = [];

        if ($evaluations->isEmpty()) {
            return new Recommendation('insufficient_data', ['No retailer offers have been collected for this product yet. Monitoring will keep checking.']);
        }
        if (! $best) {
            return new Recommendation('wait', ['The product is not currently available at any compared retailer. You will be notified if it is restocked.']);
        }

        $currency = $best->currency;
        $target = $item->target_price !== null ? (float) $item->target_price : null;
        $sufficient = $this->indicators->hasSufficientHistory($stats);
        $vsAvg = $sufficient ? $this->indicators->vsAverage($best->unitPrice, $stats) : null;
        $daysToDeadline = $item->desired_purchase_date ? (int) $now->copy()->startOfDay()->diffInDays($item->desired_purchase_date, false) : null;
        $deadlineSoon = $daysToDeadline !== null && $daysToDeadline <= (int) $cfg['deadline_soon_days'];

        // Supporting facts reused across outcomes
        $facts = [];
        if ($vsAvg !== null) {
            $window = (int) config('deals.indicators.window_days');
            $facts[] = $vsAvg < 0
                ? sprintf('The current price is %s%% below the average recorded price over the past %d days.', abs($vsAvg), $window)
                : ($vsAvg > 0 ? sprintf('The current price is %s%% above the average recorded price over the past %d days.', $vsAvg, $window)
                    : sprintf('The current price matches the average recorded price over the past %d days.', $window));
        }
        $expiring = collect($best->appliedCodes)->first();
        $expiringCode = $expiring ? $best->offer->retailer?->promotionalCodes()->find($expiring['id']) : null;
        if ($expiringCode?->expires_at) {
            $facts[] = sprintf('Promotional code %s (%s) is available until %s.', $expiringCode->code, $expiringCode->describeDiscount(), $expiringCode->expires_at->format('l, M j'));
        } elseif ($expiring) {
            $facts[] = sprintf('Promotional code %s saves an estimated %s.', $expiring['code'], $money($expiring['amount'], $currency));
        }
        if ($best->cashbackAmount > 0) {
            $facts[] = sprintf('Estimated cashback of %s may be available (paid after purchase, not guaranteed).', $money($best->cashbackAmount, $currency));
        }
        if ($best->offer->availability === 'low_stock') {
            $facts[] = 'Stock is reported as limited at '.$best->offer->retailer?->name.'.';
        }
        if ($deadlineSoon && $daysToDeadline >= 0) {
            $facts[] = $daysToDeadline === 0 ? 'Your desired purchase date is today.' : "Your desired purchase date is in {$daysToDeadline} day".($daysToDeadline === 1 ? '' : 's').'.';
        }

        // 1. Target reached
        if ($target !== null && $best->checkoutPrice <= $target) {
            $reasons[] = sprintf('The best checkout price of %s at %s is at or below your target of %s.',
                $money($best->checkoutPrice, $currency), $best->offer->retailer?->name, $money($target, $currency));

            return new Recommendation('target_reached', array_merge($reasons, $facts));
        }

        // 2. Not enough history to judge
        if (! $sufficient) {
            if ($deadlineSoon) {
                return new Recommendation('consider_purchasing', array_merge([
                    sprintf('There is not yet enough price history to judge this price (%d observations), but your deadline is close. The best checkout price is %s at %s.',
                        $stats['count'], $money($best->checkoutPrice, $currency), $best->offer->retailer?->name),
                ], $facts));
            }

            return new Recommendation('insufficient_data', array_merge([
                sprintf('Only %d price observation%s over %d day%s have been recorded, which is not enough to judge whether this is a good price.',
                    $stats['count'], $stats['count'] === 1 ? '' : 's', $stats['days'], $stats['days'] === 1 ? '' : 's'),
            ], $facts));
        }

        // 3. Clearly good price
        if (($vsAvg !== null && $vsAvg <= -$cfg['buy_now_below_avg_pct']) || ($stats['min'] !== null && $best->unitPrice <= $stats['min'])) {
            if ($stats['min'] !== null && $best->unitPrice <= $stats['min']) {
                array_unshift($facts, 'This is the lowest price recorded since monitoring began.');
            }

            return new Recommendation('buy_now', $facts);
        }

        // 4. A confirmed promotion is coming up before the deadline
        $upcoming = ($confirmedEvents ?? collect())
            ->filter(fn (SaleEvent $e) => $e->is_confirmed && $e->starts_on->gte($now->copy()->startOfDay())
                && $e->starts_on->lte($now->copy()->addDays((int) $cfg['upcoming_sale_window_days']))
                && ($item->desired_purchase_date === null || $e->starts_on->lte($item->desired_purchase_date)))
            ->sortBy('starts_on')->first();
        if ($upcoming && ! $deadlineSoon) {
            return new Recommendation('monitor_upcoming_sales', array_merge([
                sprintf('%s has confirmed "%s" starting %s%s. Prices are not guaranteed to drop, but it may be worth waiting.',
                    $upcoming->retailer?->name ?? 'A retailer', $upcoming->name, $upcoming->starts_on->format('M j'),
                    $upcoming->discount_summary ? ' ('.$upcoming->discount_summary.')' : ''),
            ], $facts));
        }

        // 5. Reasonable price, or a deadline / expiring promotion makes waiting costly
        if (($vsAvg !== null && $vsAvg <= -$cfg['consider_below_avg_pct']) || $deadlineSoon
            || ($expiringCode?->expires_at && $expiringCode->expires_at->lte($now->copy()->addDays(3)))) {
            return new Recommendation('consider_purchasing', $facts);
        }

        // 6. Otherwise wait
        $wait = ['The current price is not meaningfully below its recorded average.'];
        if ($target !== null) {
            $wait[] = sprintf('It is %s above your target price.', $money(max(0, $best->checkoutPrice - $target), $currency));
        }

        return new Recommendation('wait', array_merge($wait, array_filter($facts, fn ($f) => ! str_contains($f, 'average recorded price'))));
    }
}
