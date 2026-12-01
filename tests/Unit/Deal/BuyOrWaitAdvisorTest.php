<?php

namespace Tests\Unit\Deal;

use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\SaleEvent;
use App\Services\Deal\DealCalculator;
use App\Services\Deal\UserContext;
use App\Services\Recommendation\BuyOrWaitAdvisor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class BuyOrWaitAdvisorTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(12, 0));
        $this->product = Product::factory()->create();
    }

    protected function advise(array $itemAttrs, array $stats, float $price = 100, $events = null, array $offer = [])
    {
        if (! $this->product->offers()->exists()) {
            $this->makeOffer($price, $offer, [], $this->product);
        }
        $item = $this->makeItem(null, $this->product, $itemAttrs);
        $evals = app(DealCalculator::class)->evaluateItem($item, new UserContext);

        return app(BuyOrWaitAdvisor::class)->advise($item, $evals, $stats, $events);
    }

    protected function stats(float $avg, float $min = 50, int $count = 20, int $days = 60): array
    {
        return ['count' => $count, 'days' => $days, 'avg' => $avg, 'min' => $min, 'max' => 200, 'current' => null];
    }

    public function test_no_offers_is_insufficient_data(): void
    {
        $item = $this->makeItem(null, $this->product);
        $r = app(BuyOrWaitAdvisor::class)->advise($item, collect(), $this->stats(100));
        $this->assertSame('insufficient_data', $r->code);
    }

    public function test_out_of_stock_everywhere_waits(): void
    {
        $r = $this->advise([], $this->stats(100), 100, null, ['availability' => 'out_of_stock']);
        $this->assertSame('wait', $r->code);
        $this->assertStringContainsString('not currently available', $r->explanation());
    }

    public function test_target_reached(): void
    {
        $r = $this->advise(['target_price' => 120], $this->stats(100));
        $this->assertSame('target_reached', $r->code);
        $this->assertSame('Target price reached', $r->label());
        $this->assertStringContainsString('at or below your target', $r->explanation());
    }

    public function test_insufficient_history(): void
    {
        $r = $this->advise([], $this->stats(100, 50, 2, 2));
        $this->assertSame('insufficient_data', $r->code);
        $this->assertStringContainsString('Only 2 price observations', $r->explanation());
    }

    public function test_insufficient_history_with_close_deadline_considers(): void
    {
        $r = $this->advise(['desired_purchase_date' => now()->addDays(3)->toDateString()], $this->stats(100, 50, 2, 2));
        $this->assertSame('consider_purchasing', $r->code);
    }

    public function test_buy_now_when_well_below_average(): void
    {
        $r = $this->advise([], $this->stats(125));
        $this->assertSame('buy_now', $r->code);
        $this->assertStringContainsString('20% below the average recorded price', $r->explanation());
    }

    public function test_buy_now_at_lowest_recorded(): void
    {
        $r = $this->advise([], $this->stats(102, 100));
        $this->assertSame('buy_now', $r->code);
        $this->assertStringContainsString('lowest price recorded', $r->explanation());
    }

    public function test_monitor_confirmed_upcoming_sale(): void
    {
        $offer = $this->makeOffer(100, [], [], $this->product);
        $event = SaleEvent::factory()->create(['retailer_id' => $offer->retailer_id, 'is_confirmed' => true, 'type' => 'retailer_promotion',
            'starts_on' => now()->addDays(10)->toDateString(), 'discount_summary' => 'Up to 25% off']);
        $r = $this->advise([], $this->stats(101), 100, collect([$event->load('retailer')]));
        $this->assertSame('monitor_upcoming_sales', $r->code);
        $this->assertStringContainsString('not guaranteed', $r->explanation());

        // unconfirmed seasonal events never drive the recommendation
        $event->update(['is_confirmed' => false]);
        $this->assertSame('wait', app(BuyOrWaitAdvisor::class)->advise($this->makeItem(null, $this->product), app(DealCalculator::class)->evaluateItem($this->makeItem(null, $this->product), new UserContext), $this->stats(101), collect([$event]))->code);
    }

    public function test_consider_on_deadline_and_wait_otherwise(): void
    {
        $this->assertSame('consider_purchasing', $this->advise(['desired_purchase_date' => now()->addDays(2)->toDateString()], $this->stats(101))->code);
        $wait = $this->advise(['target_price' => 80], $this->stats(101));
        $this->assertSame('wait', $wait->code);
        $this->assertStringContainsString('above your target price', $wait->explanation());
        $this->assertSame('consider_purchasing', $this->advise([], $this->stats(104))->code);
    }

    public function test_explanation_mentions_expiring_code(): void
    {
        $offer = $this->makeOffer(100, [], [], $this->product);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'FRIDAY', 'discount_value' => 5,
            'expires_at' => now()->addDays(2)]);
        $r = $this->advise([], $this->stats(101));
        $this->assertSame('consider_purchasing', $r->code, 'expiring code makes waiting costly');
        $this->assertStringContainsString('Promotional code FRIDAY', $r->explanation());
        foreach ($r->reasons as $reason) {
            $this->assertIsString($reason);
            $this->assertStringEndsWith('.', $reason);
        }
    }
}
