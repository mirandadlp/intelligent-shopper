<?php

namespace App\Services\Deal;

use App\Models\PriceHistory;
use App\Models\Product;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Aggregate statistics computed strictly from recorded price observations. */
class PriceStatistics
{
    /**
     * @return array{count: int, days: int, current: ?float, min: ?float, max: ?float, avg: ?float, min_at: ?string,
     *               first: ?float, change_pct: ?float, includes_demo: bool, since: ?string}
     */
    public function forProduct(Product $product, ?int $days = 90, ?int $retailerId = null, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $query = PriceHistory::where('product_id', $product->id)
            ->when($days, fn ($q) => $q->where('observed_at', '>=', $now->copy()->subDays($days)))
            ->when($retailerId, fn ($q) => $q->where('retailer_id', $retailerId))
            ->whereNotIn('availability', ['out_of_stock'])
            ->orderBy('observed_at');

        $rows = $query->get(['price', 'observed_at', 'is_demo', 'retailer_id']);

        return $this->summarize($rows, $retailerId ? null : ($product->lowest_price !== null ? (float) $product->lowest_price : null));
    }

    /** @param Collection<int, PriceHistory> $rows */
    public function summarize(Collection $rows, ?float $current = null): array
    {
        if ($rows->isEmpty()) {
            return ['count' => 0, 'days' => 0, 'current' => $current, 'min' => null, 'max' => null, 'avg' => null,
                'min_at' => null, 'first' => null, 'change_pct' => null, 'includes_demo' => false, 'since' => null];
        }

        // Daily lowest price across retailers smooths out repeated intra-day observations
        $daily = $rows->groupBy(fn ($r) => $r->observed_at->toDateString())
            ->map(fn ($g) => (float) $g->min('price'));

        $minRow = $rows->sortBy([['price', 'asc'], ['observed_at', 'desc']])->first();
        $first = $daily->first();
        $current ??= (float) $rows->last()->price;
        $span = $rows->first()->observed_at->diffInDays($rows->last()->observed_at);

        return [
            'count' => $rows->count(),
            'days' => (int) floor($span) + 1,
            'current' => $current,
            'min' => (float) $rows->min('price'),
            'max' => (float) $rows->max('price'),
            'avg' => round($daily->avg(), 2),
            'min_at' => $minRow->observed_at->toIso8601String(),
            'first' => $first,
            'change_pct' => $first > 0 ? round(($current - $first) / $first * 100, 1) : null,
            'includes_demo' => (bool) $rows->contains('is_demo', true),
            'since' => $rows->first()->observed_at->toIso8601String(),
        ];
    }

    /** Daily lowest price series for charts, optionally per retailer. */
    public function series(Product $product, ?int $days = null, bool $perRetailer = false): array
    {
        $rows = PriceHistory::with('retailer:id,name')
            ->where('product_id', $product->id)
            ->when($days, fn ($q) => $q->where('observed_at', '>=', now()->subDays($days)))
            ->orderBy('observed_at')
            ->get(['price', 'observed_at', 'retailer_id', 'is_demo', 'availability']);

        if (! $perRetailer) {
            return $rows->groupBy(fn ($r) => $r->observed_at->toDateString())
                ->map(fn ($g, $date) => ['date' => $date, 'price' => (float) $g->min('price')])
                ->values()->all();
        }

        return $rows->groupBy('retailer_id')->map(fn ($g) => [
            'retailer_id' => $g->first()->retailer_id,
            'retailer' => $g->first()->retailer?->name,
            'points' => $g->groupBy(fn ($r) => $r->observed_at->toDateString())
                ->map(fn ($d, $date) => ['date' => $date, 'price' => (float) $d->min('price')])->values()->all(),
        ])->values()->all();
    }
}
