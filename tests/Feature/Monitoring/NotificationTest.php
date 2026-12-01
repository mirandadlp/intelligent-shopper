<?php

namespace Tests\Feature\Monitoring;

use App\Mail\AlertMail;
use App\Models\AppNotification;
use App\Models\PriceAlert;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\User;
use App\Services\Monitoring\AlertEvaluator;
use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function dispatcher(): NotificationDispatcher
    {
        return app(NotificationDispatcher::class);
    }

    protected function before(?float $price, string $availability = 'in_stock', bool $promo = false, array $offers = []): array
    {
        return ['best_checkout_price' => $price, 'has_promo_code' => $promo, 'availability' => $availability, 'offer_ids' => $offers];
    }

    public function test_target_crossing_fires_once(): void
    {
        $item = $this->makeItem(null, null, ['target_price' => 50, 'best_checkout_price' => 45]);
        AlertEvaluator::syncDefaultAlerts($item);
        $eval = app(AlertEvaluator::class);

        $this->assertGreaterThanOrEqual(1, $eval->evaluate($item->fresh(), $this->before(60)));
        $this->assertSame(1, AppNotification::where('type', 'target_reached')->count());
        // same state again → dedupe; already below target → no crossing
        $eval->evaluate($item->fresh(), $this->before(60));
        $eval->evaluate($item->fresh(), $this->before(45));
        $this->assertSame(1, AppNotification::where('type', 'target_reached')->count());
        $this->assertNotNull(PriceAlert::where('type', 'target_price')->first()->last_triggered_at);
    }

    public function test_price_drop_respects_minimum_percentage(): void
    {
        $user = User::factory()->create();
        $user->preferences()->update(['min_price_drop_pct' => 10]);
        $item = $this->makeItem($user, null, ['best_checkout_price' => 95]);
        $eval = app(AlertEvaluator::class);

        $eval->evaluate($item->fresh(), $this->before(100)); // 5 %
        $this->assertSame(0, AppNotification::where('type', 'price_drop')->count());

        $item->update(['best_checkout_price' => 85]);
        $eval->evaluate($item->fresh(), $this->before(100)); // 15 %
        $n = AppNotification::where('type', 'price_drop')->first();
        $this->assertNotNull($n);
        $this->assertEquals(15.0, $n->data['pct']);
    }

    public function test_per_item_percent_alert_overrides_preference(): void
    {
        $item = $this->makeItem(null, null, ['best_checkout_price' => 97]);
        PriceAlert::create(['user_id' => $item->user_id, 'wishlist_item_id' => $item->id, 'type' => 'percent_drop', 'threshold_pct' => 2, 'is_active' => true]);
        app(AlertEvaluator::class)->evaluate($item->fresh(), $this->before(100));
        $this->assertSame(1, AppNotification::where('type', 'price_drop')->count());
    }

    public function test_restock_new_offer_and_new_promo(): void
    {
        $product = Product::factory()->create(['availability' => 'in_stock']);
        $item = $this->makeItem(null, $product, ['has_promo_code' => true]);
        AlertEvaluator::syncDefaultAlerts($item);
        app(AlertEvaluator::class)->evaluate($item->fresh(), $this->before(null, 'out_of_stock', false, [1]), ['offer_ids' => [1, 2]]);

        $this->assertSame(1, AppNotification::where('type', 'restock')->count());
        $this->assertSame(1, AppNotification::where('type', 'new_offer')->count());
        $this->assertSame(1, AppNotification::where('type', 'new_promo_code')->count());
    }

    public function test_disabled_restock_alert_is_respected(): void
    {
        $product = Product::factory()->create(['availability' => 'in_stock']);
        $item = $this->makeItem(null, $product);
        PriceAlert::create(['user_id' => $item->user_id, 'wishlist_item_id' => $item->id, 'type' => 'restock', 'is_active' => false]);
        app(AlertEvaluator::class)->evaluate($item->fresh(), $this->before(null, 'out_of_stock'));
        $this->assertSame(0, AppNotification::where('type', 'restock')->count());
    }

    public function test_dispatcher_respects_types_dedupe_and_daily_cap(): void
    {
        $user = User::factory()->create();
        $user->preferences()->update(['notification_types' => ['price_drop']]);
        $user->unsetRelation('preference');
        $this->assertNull($this->dispatcher()->notify($user, 'restock', 'x', null, 'k1'));
        $this->assertNotNull($this->dispatcher()->notify($user, 'price_drop', 'x', null, 'k2'));
        $this->assertNull($this->dispatcher()->notify($user, 'price_drop', 'x', null, 'k2'), 'duplicate key');

        $item = $this->makeItem($user);
        for ($i = 0; $i < 5; $i++) {
            $this->dispatcher()->notify($user, 'price_drop', 'x', null, "cap{$i}", $item);
        }
        $this->assertSame(NotificationDispatcher::MAX_PER_ITEM_PER_DAY, AppNotification::where('wishlist_item_id', $item->id)->count());
    }

    public function test_immediate_email_is_queued(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $user->preferences()->update(['notify_email' => true, 'notification_mode' => 'immediate']);
        $user->unsetRelation('preference');

        $n = $this->dispatcher()->notify($user, 'price_drop', 'Price drop', 'body', 'e1');
        Mail::assertQueued(AlertMail::class, fn ($m) => $m->hasTo($user->email) && ! $m->isDigest);
        $this->assertNotNull($n->fresh()->emailed_at);
        $this->assertFalse($n->fresh()->pending_digest);
    }

    public function test_unverified_user_gets_no_email(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create();
        $user->preferences()->update(['notify_email' => true]);
        $user->unsetRelation('preference');
        $this->dispatcher()->notify($user, 'price_drop', 'x', null, 'u1');
        Mail::assertNothingQueued();
    }

    public function test_digest_mode_defers_email_and_send_digests(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $user->preferences()->update(['notify_email' => true, 'notification_mode' => 'daily_digest']);
        $user->unsetRelation('preference');

        $this->dispatcher()->notify($user, 'price_drop', 'A', null, 'd1');
        $this->dispatcher()->notify($user, 'restock', 'B', null, 'd2');
        Mail::assertNothingQueued();
        $this->assertSame(2, AppNotification::where('pending_digest', true)->count());

        $this->assertSame(0, $this->dispatcher()->sendDigests('weekly_digest'));
        $this->assertSame(1, $this->dispatcher()->sendDigests('daily_digest'));
        Mail::assertQueued(AlertMail::class, fn ($m) => $m->isDigest && $m->notifications->count() === 2);
        $this->assertSame(0, AppNotification::where('pending_digest', true)->count());
    }

    public function test_quiet_hours_including_overnight_window(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $user->preferences()->update(['notify_email' => true, 'quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00', 'timezone' => 'UTC']);
        $user->unsetRelation('preference');

        $this->travelTo(now()->setTime(23, 30));
        $this->assertTrue($this->dispatcher()->inQuietHours($user));
        $n = $this->dispatcher()->notify($user, 'price_drop', 'x', null, 'q1');
        Mail::assertNothingQueued();
        $this->assertTrue($n->pending_digest);

        $this->travelTo(now()->addDay()->setTime(3, 0));
        $this->assertTrue($this->dispatcher()->inQuietHours($user));
        $this->travelTo(now()->setTime(8, 0));
        $this->assertFalse($this->dispatcher()->inQuietHours($user));
        $this->assertSame(1, $this->dispatcher()->sendDigests('immediate'));
        Mail::assertQueued(AlertMail::class);

        $user->preferences()->update(['quiet_hours_start' => '09:00', 'quiet_hours_end' => '17:00']);
        $user->unsetRelation('preference');
        $this->travelTo(now()->setTime(12, 0));
        $this->assertTrue($this->dispatcher()->inQuietHours($user));
        $this->travelTo(now()->setTime(18, 0));
        $this->assertFalse($this->dispatcher()->inQuietHours($user));
    }

    public function test_in_app_disabled_marks_notification_read(): void
    {
        $user = User::factory()->create();
        $user->preferences()->update(['notify_in_app' => false]);
        $user->unsetRelation('preference');
        $n = $this->dispatcher()->notify($user, 'price_drop', 'x', null, 'ia');
        $this->assertNotNull($n->read_at);
    }

    public function test_expiring_offers_command(): void
    {
        $user = User::factory()->create();
        $offer = $this->makeOffer(100);
        $item = $this->makeItem($user, $offer->product, ['desired_purchase_date' => now()->addDays(2)->toDateString()]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'expires_at' => now()->addHours(20)]);
        $old = PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'expires_at' => now()->subDay()]);

        $this->artisan('offers:check-expiring')->assertSuccessful();
        $this->assertSame('expired', $old->fresh()->verification_status);
        $this->assertSame(1, AppNotification::where('type', 'expiring_promotion')->count());
        $this->assertSame(1, AppNotification::where('type', 'purchase_deadline')->where('wishlist_item_id', $item->id)->count());
        $this->artisan('offers:check-expiring')->assertSuccessful();
        $this->assertSame(1, AppNotification::where('type', 'expiring_promotion')->count(), 'deduplicated');
    }
}
