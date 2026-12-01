<?php

namespace Tests\Feature\Admin;

use App\Models\CashbackOffer;
use App\Models\CashbackProvider;
use App\Models\OfferReport;
use App\Models\PromotionalCode;
use App\Models\Retailer;
use App\Models\SaleEvent;
use App\Models\User;

class AdminOffersTest extends AdminTestCase
{
    public function test_promo_code_crud_normalizes_input(): void
    {
        $retailer = Retailer::factory()->create();
        $this->actingAs($this->admin)->post(route('admin.promo-codes.store'), [
            'retailer_id' => $retailer->id, 'code' => 'save10', 'discount_type' => 'percent', 'discount_value' => 10, 'currency' => 'usd',
            'scope' => 'product', 'eligible_product_ids' => '3, 5,5', 'countries' => 'us, ca', 'verification_status' => 'verified',
            'stackable' => true, 'expires_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'source_url' => 'https://example.com/promo',
        ])->assertSessionHas('success');

        $code = PromotionalCode::where('code', 'SAVE10')->firstOrFail();
        $this->assertSame([3, 5], $code->eligible_product_ids);
        $this->assertSame(['US', 'CA'], $code->countries);
        $this->assertSame('USD', $code->currency);
        $this->assertTrue($code->stackable);
        $this->assertSame('admin', $code->source);

        $this->actingAs($this->admin)->patch(route('admin.promo-codes.update', $code), [
            'retailer_id' => $retailer->id, 'code' => 'SAVE10', 'discount_type' => 'free_shipping', 'currency' => 'USD',
            'scope' => 'sitewide', 'verification_status' => 'expired',
        ])->assertSessionHas('success');
        $this->assertSame('free_shipping', $code->fresh()->discount_type);
        $this->assertSame('expired', $code->fresh()->verification_status);

        $this->actingAs($this->admin)->delete(route('admin.promo-codes.destroy', $code))->assertSessionHas('success');
        $this->assertModelMissing($code);
    }

    public function test_promo_code_validation(): void
    {
        $retailer = Retailer::factory()->create();
        PromotionalCode::create(['retailer_id' => $retailer->id, 'code' => 'TAKEN', 'discount_type' => 'fixed', 'discount_value' => 5]);
        $base = ['retailer_id' => $retailer->id, 'discount_type' => 'percent', 'currency' => 'USD', 'scope' => 'sitewide', 'verification_status' => 'unverified'];

        $this->actingAs($this->admin)->post(route('admin.promo-codes.store'), $base + ['code' => 'taken', 'discount_value' => 5])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post(route('admin.promo-codes.store'), $base + ['code' => 'BAD CODE!', 'discount_value' => 5])->assertSessionHasErrors('code');
        $this->actingAs($this->admin)->post(route('admin.promo-codes.store'), $base + ['code' => 'PCT', 'discount_value' => 150])->assertSessionHasErrors('discount_value');
        $this->actingAs($this->admin)->post(route('admin.promo-codes.store'), $base + ['code' => 'URL', 'discount_value' => 5, 'source_url' => 'javascript:alert(1)'])
            ->assertSessionHasErrors('source_url');
        $this->actingAs($this->admin)->post(route('admin.promo-codes.store'), $base + ['code' => 'DATES', 'discount_value' => 5,
            'starts_at' => '2030-01-10', 'expires_at' => '2030-01-01'])->assertSessionHasErrors('expires_at');
    }

    public function test_cashback_offer_crud_tracks_previous_rate(): void
    {
        $provider = CashbackProvider::create(['name' => 'Portal', 'slug' => 'portal']);
        $retailer = Retailer::factory()->create();
        $payload = ['cashback_provider_id' => $provider->id, 'retailer_id' => $retailer->id, 'rate_type' => 'percent', 'rate' => 4,
            'currency' => 'USD', 'verification_status' => 'verified', 'requires_membership' => true];

        $this->actingAs($this->admin)->post(route('admin.cashback.store'), $payload)->assertSessionHas('success');
        $offer = CashbackOffer::firstOrFail();

        // One offer per provider/retailer pair
        $this->actingAs($this->admin)->post(route('admin.cashback.store'), $payload)->assertSessionHasErrors('retailer_id');
        $this->actingAs($this->admin)->post(route('admin.cashback.store'), array_merge($payload, ['rate' => 140]))->assertSessionHasErrors('rate');

        $this->actingAs($this->admin)->patch(route('admin.cashback.update', $offer), array_merge($payload, ['rate' => 6]));
        $this->assertEquals(6, (float) $offer->fresh()->rate);
        $this->assertEquals(4, (float) $offer->fresh()->previous_rate);

        $this->actingAs($this->admin)->delete(route('admin.cashback.destroy', $offer))->assertSessionHas('success');
        $this->assertModelMissing($offer);
    }

    public function test_admin_can_add_cashback_provider(): void
    {
        $this->actingAs($this->admin)->post(route('admin.cashback-providers.store'), ['name' => 'New Rewards', 'type' => 'loyalty', 'website' => 'https://rewards.example.com'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('cashback_providers', ['slug' => 'new-rewards', 'integration_status' => 'not_configured']);

        $this->actingAs($this->admin)->post(route('admin.cashback-providers.store'), ['name' => 'New Rewards', 'type' => 'portal'])
            ->assertSessionHasErrors('name');
    }

    public function test_sale_event_crud_is_limited_to_public_events(): void
    {
        $retailer = Retailer::factory()->create();
        $this->actingAs($this->admin)->post(route('admin.sale-events.store'), [
            'name' => 'Spring Sale', 'type' => 'retailer_promotion', 'is_confirmed' => true, 'retailer_id' => $retailer->id,
            'starts_on' => now()->addDays(5)->toDateString(), 'ends_on' => now()->addDays(9)->toDateString(), 'discount_summary' => 'Up to 30% off',
        ])->assertSessionHas('success');
        $event = SaleEvent::where('name', 'Spring Sale')->firstOrFail();
        $this->assertNull($event->user_id);
        $this->assertTrue($event->is_confirmed);

        // Retailer promotions need a retailer; end must not precede start
        $this->actingAs($this->admin)->post(route('admin.sale-events.store'), ['name' => 'X', 'type' => 'retailer_promotion', 'starts_on' => '2030-01-01'])
            ->assertSessionHasErrors('retailer_id');
        $this->actingAs($this->admin)->post(route('admin.sale-events.store'), ['name' => 'X', 'type' => 'seasonal', 'starts_on' => '2030-01-05', 'ends_on' => '2030-01-01'])
            ->assertSessionHasErrors('ends_on');

        // Users' private deadlines cannot be edited or deleted from admin
        $private = SaleEvent::create(['name' => 'My deadline', 'type' => 'user_deadline', 'starts_on' => now()->toDateString(), 'user_id' => User::factory()->create()->id]);
        $this->actingAs($this->admin)->delete(route('admin.sale-events.destroy', $private))->assertNotFound();

        $this->actingAs($this->admin)->delete(route('admin.sale-events.destroy', $event))->assertSessionHas('success');
        $this->assertModelMissing($event);
    }

    public function test_resolving_a_report_updates_the_reported_code(): void
    {
        $code = PromotionalCode::create(['retailer_id' => Retailer::factory()->create()->id, 'code' => 'BROKEN', 'discount_type' => 'fixed',
            'discount_value' => 5, 'verification_status' => 'reported']);
        $users = User::factory()->count(2)->create();
        $reports = $users->map(fn ($u) => OfferReport::create(['user_id' => $u->id, 'reportable_type' => PromotionalCode::class,
            'reportable_id' => $code->id, 'reason' => 'invalid']));

        $this->actingAs($this->admin)->get(route('admin.reports.index'))
            ->assertInertia(fn ($page) => $page->has('reports.data', 2)->where('reports.data.0.target.kind', 'Promo code'));

        $this->actingAs($this->admin)->patch(route('admin.reports.update', $reports[0]), ['status' => 'resolved', 'verification_status' => 'expired'])
            ->assertSessionHas('success');

        $this->assertSame('expired', $code->fresh()->verification_status);
        $this->assertSame('resolved', $reports[1]->fresh()->status, 'Sibling reports are closed too.');

        $this->actingAs($this->admin)->patch(route('admin.reports.update', $reports[0]), ['status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_dismissing_a_report_leaves_the_item_untouched(): void
    {
        $code = PromotionalCode::create(['retailer_id' => Retailer::factory()->create()->id, 'code' => 'FINE', 'discount_type' => 'fixed',
            'discount_value' => 5, 'verification_status' => 'verified']);
        $report = OfferReport::create(['user_id' => User::factory()->create()->id, 'reportable_type' => PromotionalCode::class,
            'reportable_id' => $code->id, 'reason' => 'expired']);

        $this->actingAs($this->admin)->patch(route('admin.reports.update', $report), ['status' => 'dismissed']);
        $this->assertSame('dismissed', $report->fresh()->status);
        $this->assertSame('verified', $code->fresh()->verification_status);
    }
}
