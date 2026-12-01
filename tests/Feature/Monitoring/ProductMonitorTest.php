<?php

namespace Tests\Feature\Monitoring;

use App\Jobs\MonitorProductJob;
use App\Models\AppNotification;
use App\Models\MonitoringJob;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\RetailerProduct;
use App\Models\User;
use App\Services\Monitoring\MonitoringScheduler;
use App\Services\Monitoring\ProductMonitor;
use App\Services\Providers\Data\OfferData;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\ProviderRegistry;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsCatalog;
use Tests\Concerns\FakePricingProvider;
use Tests\TestCase;

class ProductMonitorTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function fake(\Closure $respond): FakePricingProvider
    {
        $fake = new FakePricingProvider($respond);
        app(ProviderRegistry::class)->set('demo', $fake);

        return $fake;
    }

    public function test_successful_run_records_offer_history_summary_and_evaluates_items(): void
    {
        $product = Product::factory()->create(['name' => 'Widget Pro']);
        $listing = RetailerProduct::factory()->create(['product_id' => $product->id]);
        $item = $this->makeItem(null, $product, ['monitoring_frequency' => 'every_6_hours']);
        $this->fake(fn () => new OfferData(providerKey: 'demo', price: 42.5, originalPrice: 50, availability: 'in_stock'));

        $job = app(ProductMonitor::class)->run($product);

        $this->assertSame('succeeded', $job->status);
        $this->assertSame(1, $job->offers_checked);
        $this->assertSame(1, $job->observations_recorded);
        $this->assertDatabaseHas('retailer_offers', ['retailer_product_id' => $listing->id, 'price' => 42.50, 'original_price' => 50.00]);
        $this->assertSame(1, PriceHistory::where('retailer_product_id', $listing->id)->count());

        $product->refresh();
        $this->assertEquals(42.5, (float) $product->lowest_price);
        $this->assertSame('in_stock', $product->availability);
        $this->assertSame('ok', $product->monitoring_status);
        $this->assertSame('every_6_hours', $product->monitoring_frequency);
        $this->assertEqualsWithDelta(now()->addHours(6)->timestamp, $product->next_check_at->timestamp, 5);
        $this->assertEquals(42.5, (float) $item->fresh()->best_price);
        $this->assertNotNull($item->fresh()->recommendation);
    }

    public function test_price_change_is_tracked_between_runs(): void
    {
        $product = Product::factory()->create();
        RetailerProduct::factory()->create(['product_id' => $product->id]);
        $this->makeItem(null, $product);
        $price = 100;
        $this->fake(function () use (&$price) {
            return new OfferData(providerKey: 'demo', price: $price);
        });
        app(ProductMonitor::class)->run($product);
        $this->travel(1)->hours();
        $price = 80;
        app(ProductMonitor::class)->run($product->fresh());

        $product->refresh();
        $this->assertEquals(-20.0, (float) $product->last_price_change_pct);
        $this->assertSame(2, PriceHistory::where('product_id', $product->id)->count());
        $this->assertEquals(100, (float) $product->offers()->first()->previous_price);
    }

    public function test_partial_and_failed_statuses_with_backoff(): void
    {
        $product = Product::factory()->create();
        $ok = RetailerProduct::factory()->create(['product_id' => $product->id]);
        $bad = RetailerProduct::factory()->create(['product_id' => $product->id]);
        $this->makeItem(null, $product);
        $this->fake(function ($l) use ($bad) {
            if ($l->id === $bad->id) {
                throw new ProviderException('Listing gone');
            }

            return new OfferData(providerKey: 'demo', price: 10);
        });

        $job = app(ProductMonitor::class)->run($product);
        $this->assertSame('partial', $job->status);
        $this->assertStringContainsString('Listing gone', $job->error);
        $this->assertSame('Listing gone', $bad->fresh()->last_error);

        $this->fake(fn () => throw new ProviderException('down'));
        $job = app(ProductMonitor::class)->run($product->fresh());
        $this->assertSame('failed', $job->status);
        $product->refresh();
        $this->assertSame(1, $product->consecutive_failures);
        $this->assertSame('error', $product->monitoring_status);
        // daily frequency doubled by backoff
        $this->assertEqualsWithDelta(now()->addMinutes(2880)->timestamp, $product->next_check_at->timestamp, 5);
    }

    public function test_retryable_failure_on_single_listing_is_rethrown_for_job_retry(): void
    {
        $product = Product::factory()->create();
        RetailerProduct::factory()->create(['product_id' => $product->id]);
        $this->fake(fn () => throw new ProviderException('timeout', true));
        $this->expectException(ProviderException::class);
        app(ProductMonitor::class)->run($product);
    }

    public function test_listing_without_provider_is_skipped(): void
    {
        $product = Product::factory()->create();
        RetailerProduct::factory()->create(['product_id' => $product->id, 'source_provider' => 'unknown_source']);
        $job = app(ProductMonitor::class)->run($product);
        $this->assertSame('skipped', $job->status);
    }

    public function test_match_rejection_moves_listing_to_review(): void
    {
        $product = Product::factory()->create(['name' => 'Candle 8.5 oz', 'gtin' => '0000000000017']);
        $listing = RetailerProduct::factory()->create(['product_id' => $product->id, 'match_confidence' => 0.9]);
        $this->fake(fn () => new OfferData(providerKey: 'demo', price: 5, title: 'Other', gtin: '0000000000999'));

        app(ProductMonitor::class)->run($product);
        $this->assertSame('needs_review', $listing->fresh()->match_status);
        $this->assertSame(0, PriceHistory::count());
    }

    public function test_monitoring_creates_notifications_when_target_reached(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        RetailerProduct::factory()->create(['product_id' => $product->id]);
        $this->makeItem($user, $product, ['target_price' => 50]);
        $price = 60;
        $this->fake(function () use (&$price) {
            return new OfferData(providerKey: 'demo', price: $price);
        });
        app(ProductMonitor::class)->run($product);
        $this->assertSame(0, AppNotification::where('type', 'target_reached')->count());

        $price = 45;
        $job = app(ProductMonitor::class)->run($product->fresh());
        $this->assertSame(1, AppNotification::where('user_id', $user->id)->where('type', 'target_reached')->count());
        $this->assertGreaterThanOrEqual(1, $job->notifications_created);
    }

    public function test_effective_frequency_is_most_frequent_active_watcher(): void
    {
        $product = Product::factory()->create();
        $this->makeItem(null, $product, ['monitoring_frequency' => 'weekly']);
        $this->makeItem(null, $product, ['monitoring_frequency' => 'hourly', 'status' => 'paused']);
        $this->makeItem(null, $product, ['monitoring_frequency' => 'every_12_hours']);
        $monitor = app(ProductMonitor::class);
        $this->assertSame('every_12_hours', $monitor->effectiveFrequency($product));

        $manual = Product::factory()->create();
        $this->makeItem(null, $manual, ['monitoring_frequency' => 'manual']);
        $this->assertSame('manual', $monitor->effectiveFrequency($manual));
        $this->assertNull($monitor->nextCheckAt('manual'));
    }

    public function test_scheduler_dispatches_only_due_products_and_prevents_duplicates(): void
    {
        Queue::fake();
        $due = Product::factory()->create(['next_check_at' => now()->subMinute()]);
        $this->makeItem(null, $due);
        $notDue = Product::factory()->create(['next_check_at' => now()->addHour()]);
        $this->makeItem(null, $notDue);
        $manualOnly = Product::factory()->create(['next_check_at' => now()->subMinute()]);
        $this->makeItem(null, $manualOnly, ['monitoring_frequency' => 'manual']);
        $paused = Product::factory()->create(['next_check_at' => now()->subMinute()]);
        $this->makeItem(null, $paused, ['status' => 'paused']);
        Product::factory()->create(['next_check_at' => now()->subMinute()]); // nobody watching

        $scheduler = app(MonitoringScheduler::class);
        $this->assertSame(1, $scheduler->dispatchDue());
        Queue::assertPushed(MonitorProductJob::class, fn ($j) => $j->productId === $due->id);
        Queue::assertPushed(MonitorProductJob::class, 1);

        // in-flight job prevents a duplicate dispatch
        $this->assertNull($scheduler->dispatch($due));
        $this->assertSame(1, MonitoringJob::where('product_id', $due->id)->count());
    }

    public function test_job_is_unique_per_product_and_uses_backoff(): void
    {
        $job = new MonitorProductJob(7, 1);
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('product-7', $job->uniqueId());
        $this->assertSame([60, 300, 1500], $job->backoff());
        $this->assertSame('monitoring', $job->queue);
    }

    public function test_job_runs_monitor_and_failed_handler_marks_records(): void
    {
        $product = Product::factory()->create();
        RetailerProduct::factory()->create(['product_id' => $product->id]);
        $this->fake(fn () => new OfferData(providerKey: 'demo', price: 9));
        $record = MonitoringJob::create(['product_id' => $product->id, 'status' => 'queued']);

        MonitorProductJob::dispatchSync($product->id, $record->id);
        $this->assertSame('succeeded', $record->fresh()->status);

        (new MonitorProductJob($product->id, $record->id))->failed(new \RuntimeException('boom'));
        $this->assertSame('failed', $record->fresh()->status);
        $this->assertSame('error', $product->fresh()->monitoring_status);
    }

    public function test_dispatch_command(): void
    {
        Queue::fake();
        $p = Product::factory()->create(['next_check_at' => now()->subMinute()]);
        $this->makeItem(null, $p);
        $this->artisan('monitoring:dispatch')->expectsOutputToContain('Queued 1')->assertSuccessful();
    }
}
