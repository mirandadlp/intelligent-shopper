<?php

namespace Tests\Feature\Wishlist;

use App\Jobs\MonitorProductJob;
use App\Models\MonitoringJob;
use App\Models\PriceAlert;
use App\Models\Product;
use App\Models\RetailerProduct;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProductCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_entry_creates_product_item_alerts_and_queues_monitoring(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $this->actingAs($user)->post('/wishlist', [
            'method' => 'manual', 'name' => 'Ceramic Pour-Over Set', 'brand' => 'Kiln & Co', 'model' => 'PO-2',
            'target_price' => 45, 'max_price' => 60, 'quantity' => 2, 'preferred_color' => 'Sand',
            'monitoring_frequency' => 'every_12_hours', 'notes' => 'gift', 'desired_purchase_date' => now()->addMonth()->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');

        $item = WishlistItem::firstOrFail();
        $this->assertSame($user->id, $item->user_id);
        $this->assertSame('Ceramic Pour-Over Set', $item->product->name);
        $this->assertSame('Kiln & Co', $item->product->brand->name);
        $this->assertSame(2, $item->quantity);
        $this->assertEquals(45, (float) $item->target_price);
        $this->assertNotNull($item->product_variant_id, 'color creates a variant');
        $this->assertNotNull($item->evaluated_at);
        $this->assertSame('insufficient_data', $item->recommendation);
        $this->assertEqualsCanonicalizing(['target_price', 'restock'], PriceAlert::where('wishlist_item_id', $item->id)->pluck('type')->all());
        $this->assertSame(1, MonitoringJob::where('product_id', $item->product_id)->where('trigger', 'import')->count());
        Queue::assertPushed(MonitorProductJob::class);
    }

    public function test_manual_entry_with_url_creates_monitored_listing(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->create())->post('/wishlist', [
            'method' => 'manual', 'name' => 'Desk Lamp', 'product_url' => 'https://shop.example.com/lamp',
        ])->assertRedirect();
        $this->assertDatabaseHas('retailer_products', ['url' => 'https://shop.example.com/lamp', 'source_provider' => 'structured_data']);
    }

    public function test_manual_entry_validation(): void
    {
        $this->actingAs(User::factory()->create())->post('/wishlist', [
            'method' => 'manual', 'name' => '', 'product_url' => 'javascript:alert(1)', 'target_price' => -5,
            'desired_purchase_date' => '2000-01-01', 'monitoring_frequency' => 'every_minute',
        ])->assertSessionHasErrors(['name', 'product_url', 'target_price', 'desired_purchase_date', 'monitoring_frequency']);
        $this->assertSame(0, Product::count());
    }

    public function test_search_then_add_with_token(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $response = $this->actingAs($user)->postJson('/lookup/search', ['query' => 'sandalwood candle'])->assertOk();
        $result = $response->json('results.0');
        $this->assertTrue($result['isDemo']);
        $this->assertSame(40, strlen($result['token']));
        $this->assertContains('demo', array_column($response->json('sources'), 'key'));

        $this->post('/wishlist', ['method' => 'search', 'candidate_token' => $result['token'], 'target_price' => 60])->assertRedirect();
        $item = WishlistItem::firstOrFail();
        $this->assertSame($result['name'], $item->product->name);
        $this->assertTrue($item->product->is_demo);
        $this->assertSame(1, RetailerProduct::where('product_id', $item->product_id)->count());
        $this->assertNotNull($item->product->lowest_price);
    }

    public function test_unknown_or_other_users_token_is_rejected(): void
    {
        $alice = User::factory()->create();
        $token = $this->actingAs($alice)->postJson('/lookup/search', ['query' => 'candle'])->json('results.0.token');

        $this->actingAs(User::factory()->create())
            ->post('/wishlist', ['method' => 'search', 'candidate_token' => $token])->assertSessionHasErrors('candidate_token');
        $this->actingAs($alice)
            ->post('/wishlist', ['method' => 'url', 'candidate_token' => str_repeat('a', 40)])->assertSessionHasErrors('candidate_token');
        $this->assertSame(0, WishlistItem::count());
    }

    public function test_duplicate_add_redirects_to_existing_item(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->actingAs($user)->post('/wishlist', ['method' => 'manual', 'name' => 'Tea Kettle', 'brand' => 'Brew']);
        $existing = WishlistItem::firstOrFail();
        $this->post('/wishlist', ['method' => 'manual', 'name' => 'Tea  kettle', 'brand' => 'brew'])
            ->assertRedirect(route('wishlist.show', $existing))->assertSessionHas('info');
        $this->assertSame(1, WishlistItem::count());
    }

    public function test_same_product_from_two_users_is_deduplicated(): void
    {
        Queue::fake();
        foreach (User::factory()->count(2)->create() as $user) {
            $token = $this->actingAs($user)->postJson('/lookup/search', ['query' => 'aurora headphones'])->json('results.0.token');
            $this->post('/wishlist', ['method' => 'search', 'candidate_token' => $token])->assertRedirect();
        }
        $this->assertSame(2, WishlistItem::count());
        $this->assertSame(1, Product::count());
        $this->assertSame(1, WishlistItem::distinct()->count('product_id'));
    }

    public function test_lookup_url_with_demo_disabled_and_no_provider_suggests_manual(): void
    {
        config(['providers.providers.structured_data.enabled' => false]);
        $this->fakePublicDns();
        $this->actingAs(User::factory()->create())->postJson('/lookup/url', ['url' => 'https://shop.example.com/p'])
            ->assertStatus(422)->assertJson(['suggest_manual' => true]);
    }

    public function test_purchase_pause_and_delete_flow(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $this->actingAs($user)->post('/wishlist', ['method' => 'manual', 'name' => 'Rug']);
        $item = WishlistItem::firstOrFail();

        $this->post("/wishlist/{$item->id}/monitoring")->assertSessionHas('success');
        $this->assertSame('paused', $item->fresh()->status);
        $this->post("/wishlist/{$item->id}/monitoring");
        $this->assertSame('active', $item->fresh()->status);

        $this->post("/wishlist/{$item->id}/purchase", ['price_paid' => 120])->assertSessionHas('success');
        $this->assertSame('purchased', $item->fresh()->status);
        $this->assertDatabaseHas('purchases', ['wishlist_item_id' => $item->id, 'price_paid' => 120]);

        $this->delete("/wishlist/{$item->id}")->assertRedirect('/wishlist');
        $this->assertModelMissing($item);
        $this->assertSame(1, Product::count(), 'shared product kept');
    }
}
