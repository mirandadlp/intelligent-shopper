<?php

namespace App\Services\Deal;

/**
 * Produces deal indicators from collected price history and configurable thresholds.
 * Without enough history, the only possible verdicts are "target price reached" and
 * "insufficient pricing history" — nothing is inferred.
 */
class DealIndicatorService
{
    public const LABELS = [
        'excellent_deal' => 'Excellent deal',
        'good_deal' => 'Good deal',
        'typical_price' => 'Typical price',
        'above_average' => 'Above recent average',
        'target_reached' => 'Target price reached',
        'lowest_recorded' => 'Lowest recorded price',
        'insufficient_history' => 'Insufficient pricing history',
    ];

    public function hasSufficientHistory(array $stats): bool
    {
        $cfg = config('deals.indicators');

        return $stats['count'] >= (int) $cfg['min_observations'] && $stats['days'] >= (int) $cfg['min_history_days'];
    }

    /** Percent difference between current price and the recorded average (negative = below average). */
    public function vsAverage(?float $price, array $stats): ?float
    {
        if ($price === null || empty($stats['avg'])) {
            return null;
        }

        return round(($price - $stats['avg']) / $stats['avg'] * 100, 1);
    }

    /**
     * @return array{primary: string, label: string, indicators: array<int, string>, vs_average_pct: ?float}
     */
    public function evaluate(?float $currentUnitPrice, array $stats, ?float $checkoutPrice = null, ?float $targetPrice = null): array
    {
        $cfg = config('deals.indicators');
        $indicators = [];

        if ($targetPrice !== null && $checkoutPrice !== null && $checkoutPrice <= $targetPrice) {
            $indicators[] = 'target_reached';
        }

        $vsAvg = null;
        if ($currentUnitPrice !== null && $this->hasSufficientHistory($stats)) {
            $vsAvg = $this->vsAverage($currentUnitPrice, $stats);
            if ($stats['min'] !== null && $currentUnitPrice <= $stats['min']) {
                $indicators[] = 'lowest_recorded';
            }
            $indicators[] = match (true) {
                $vsAvg <= -$cfg['excellent_below_avg_pct'] => 'excellent_deal',
                $vsAvg <= -$cfg['good_below_avg_pct'] => 'good_deal',
                $vsAvg >= $cfg['above_avg_pct'] => 'above_average',
                default => 'typical_price',
            };
        } else {
            $indicators[] = 'insufficient_history';
        }

        $priority = ['target_reached', 'lowest_recorded', 'excellent_deal', 'good_deal', 'typical_price', 'above_average', 'insufficient_history'];
        $primary = collect($priority)->first(fn ($p) => in_array($p, $indicators, true));

        return ['primary' => $primary, 'label' => self::LABELS[$primary], 'indicators' => $indicators, 'vs_average_pct' => $vsAvg];
    }
}
