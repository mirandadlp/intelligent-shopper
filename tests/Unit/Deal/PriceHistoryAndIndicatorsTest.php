<?php

namespace Tests\Unit\Deal;

use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\RetailerProduct;
use App\Services\Deal\DealIndicatorService;
use App\Services\Deal\PriceStatistics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceHistoryAndIndicatorsTest extends TestCase
{
    use RefreshDatabase;

    protected function seedHistory(array $points, ?RetailerProduct $listing = null): RetailerProduct
    {
        $listing ??= RetailerProduct::factory()->create();
        foreach ($points as [$daysAgo, $price, $availability]) {
            PriceHistory::factory()->create(['retailer_product_id' => $listing->id, 'price' => $price,
                'availability' => $availability ?? 'in_stock', 'observed_at' => now()->subDays($daysAgo)->startOfHour()]);
        }

        return $listing;
    }

    public function test_statistics_summary_excludes_out_of_stock(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $listing = $this->seedHistory([[20, 100, null], [15, 90, null], [10, 80, null], [5, 10, 'out_of_stock'], [1, 110, null]]);
        $stats = app(PriceStatistics::class)->forProduct($listing->product, 90);

        $this->assertSame(4, $stats['count']);
        $this->assertSame(80.0, $stats['min']);
        $this->assertSame(110.0, $stats['max']);
        $this->assertSame(95.0, $stats['avg']);
        $this->assertSame(20, $stats['days']);
        $this->assertSame(10.0, $stats['change_pct']); // from 100 to current 110 (no product lowest price set)
        $this->assertStringStartsWith(now()->subDays(10)->toDateString(), $stats['min_at']);
    }

    public function test_daily_lowest_across_retailers_and_window(): void
    {
        $product = Product::factory()->create();
        $a = RetailerProduct::factory()->create(['product_id' => $product->id]);
        $b = RetailerProduct::factory()->create(['product_id' => $product->id]);
        $this->seedHistory([[3, 100, null], [200, 10, null]], $a);
        $this->seedHistory([[3, 70, null]], $b);

        $series = app(PriceStatistics::class)->series($product, 30);
        $this->assertCount(1, $series);
        $this->assertSame(70.0, $series[0]['price']);
        $this->assertCount(2, app(PriceStatistics::class)->series($product, 30, true));
        $this->assertSame(2, app(PriceStatistics::class)->forProduct($product, 30)['count']);
        $this->assertSame(10.0, app(PriceStatistics::class)->forProduct($product, null)['min']);
    }

    public function test_empty_history(): void
    {
        $stats = app(PriceStatistics::class)->forProduct(Product::factory()->create(), 90);
        $this->assertSame(0, $stats['count']);
        $this->assertNull($stats['avg']);
    }

    public function test_observation_unique_per_listing_and_timestamp(): void
    {
        $listing = RetailerProduct::factory()->create();
        $row = ['product_id' => $listing->product_id, 'retailer_product_id' => $listing->id, 'retailer_id' => $listing->retailer_id,
            'price' => 10, 'currency' => 'USD', 'availability' => 'in_stock', 'source' => 't', 'is_demo' => false,
            'observed_at' => now()->startOfSecond(), 'created_at' => now()];
        $this->assertSame(1, PriceHistory::query()->insertOrIgnore($row));
        $this->assertSame(0, PriceHistory::query()->insertOrIgnore(array_merge($row, ['price' => 11])));
        $this->assertSame(1, PriceHistory::count());
    }

    protected function stats(int $count = 10, int $days = 30, float $avg = 100, float $min = 80): array
    {
        return ['count' => $count, 'days' => $days, 'avg' => $avg, 'min' => $min, 'max' => 120, 'current' => null];
    }

    public function test_indicator_thresholds(): void
    {
        $svc = app(DealIndicatorService::class);
        $this->assertSame('excellent_deal', $svc->evaluate(84, $this->stats())['primary']);
        $this->assertSame('good_deal', $svc->evaluate(94, $this->stats())['primary']);
        $this->assertSame('typical_price', $svc->evaluate(101, $this->stats())['primary']);
        $this->assertSame('above_average', $svc->evaluate(106, $this->stats())['primary']);
        $this->assertSame('lowest_recorded', $svc->evaluate(80, $this->stats())['primary']);
        $this->assertContains('excellent_deal', $svc->evaluate(80, $this->stats())['indicators']);
        $this->assertSame(-6.0, $svc->evaluate(94, $this->stats())['vs_average_pct']);
    }

    public function test_insufficient_history_and_target(): void
    {
        $svc = app(DealIndicatorService::class);
        $this->assertSame('insufficient_history', $svc->evaluate(50, $this->stats(count: 3))['primary']);
        $this->assertSame('insufficient_history', $svc->evaluate(50, $this->stats(days: 2))['primary']);
        $this->assertNull($svc->evaluate(50, $this->stats(count: 3))['vs_average_pct']);
        $r = $svc->evaluate(50, $this->stats(count: 1), 55, 60);
        $this->assertSame('target_reached', $r['primary']);
        $this->assertContains('insufficient_history', $r['indicators']);
    }
}
