<?php

namespace Tests\Feature\Wishlist;

use App\Models\AppNotification;
use App\Models\PriceAlert;
use App\Models\SavedFilter;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class PermissionsTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        foreach (['/dashboard', '/wishlist', '/wishlist/add', '/offers', '/promotions', '/cashback', '/calendar', '/retailers',
            '/notifications', '/settings', '/price-history', '/discover', '/admin'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
        $this->postJson('/lookup/search', ['query' => 'x'])->assertUnauthorized();
    }

    public function test_unverified_users_cannot_use_the_app(): void
    {
        $this->actingAs(User::factory()->unverified()->create())->get('/wishlist')->assertRedirect('/verify-email');
    }

    public function test_users_cannot_access_other_users_items(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $item = $this->makeItem($owner);

        $this->actingAs($intruder);
        $this->get("/wishlist/{$item->id}")->assertForbidden();
        $this->get("/wishlist/{$item->id}/edit")->assertForbidden();
        $this->patch("/wishlist/{$item->id}", ['target_price' => 1])->assertForbidden();
        $this->delete("/wishlist/{$item->id}")->assertForbidden();
        $this->post("/wishlist/{$item->id}/refresh")->assertForbidden();
        $this->post("/wishlist/{$item->id}/purchase", ['price_paid' => 1])->assertForbidden();
        $this->post("/wishlist/{$item->id}/monitoring")->assertForbidden();
        $this->post("/wishlist/{$item->id}/alerts", ['type' => 'restock'])->assertForbidden();
        $this->post("/wishlist/{$item->id}/listings", ['url' => 'https://example.com/x'])->assertForbidden();

        $this->assertDatabaseHas('wishlist_items', ['id' => $item->id, 'status' => 'active', 'target_price' => null]);

        // owner sees it
        $this->actingAs($owner)->get("/wishlist/{$item->id}")->assertOk();
    }

    public function test_wishlist_index_only_lists_own_items(): void
    {
        $mine = $this->makeItem($me = User::factory()->create());
        $this->makeItem(User::factory()->create());
        $this->actingAs($me)->get('/wishlist')->assertInertia(fn ($page) => $page->component('Wishlist/Index')
            ->has('items.data', 1)->where('items.data.0.id', $mine->id));
    }

    public function test_other_users_alerts_notifications_filters_and_collections_are_protected(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $alert = PriceAlert::factory()->create(['wishlist_item_id' => $this->makeItem($owner)->id]);
        $notification = AppNotification::create(['user_id' => $owner->id, 'type' => 'price_drop', 'title' => 'secret', 'dedupe_key' => 'x']);
        $filter = SavedFilter::create(['user_id' => $owner->id, 'context' => 'wishlist', 'name' => 'mine', 'filters' => []]);
        $collection = Wishlist::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($intruder);
        $this->patch("/alerts/{$alert->id}", ['is_active' => false])->assertForbidden();
        $this->delete("/alerts/{$alert->id}")->assertForbidden();
        $this->post("/notifications/{$notification->id}/read")->assertForbidden();
        $this->delete("/notifications/{$notification->id}")->assertForbidden();
        $this->delete("/saved-filters/{$filter->id}")->assertForbidden();
        $this->patch("/collections/{$collection->id}", ['name' => 'hijack'])->assertForbidden();
        $this->delete("/collections/{$collection->id}")->assertForbidden();

        $this->get('/notifications')->assertInertia(fn ($p) => $p->has('notifications.data', 0));
        $this->post('/notifications/read-all');
        $this->assertNull($notification->fresh()->read_at);
        $this->assertModelExists($alert);
        $this->assertModelExists($filter);
        $this->assertSame($collection->name, $collection->fresh()->name);
    }

    public function test_cannot_assign_item_to_another_users_collection(): void
    {
        $me = User::factory()->create();
        $item = $this->makeItem($me);
        $theirs = Wishlist::factory()->create();
        $this->actingAs($me)->patch("/wishlist/{$item->id}", ['wishlist_id' => $theirs->id])->assertSessionHasErrors('wishlist_id');
    }

    public function test_admin_routes_require_admin_role(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();
        $this->assertNotSame(403, $this->actingAs(User::factory()->admin()->create())->get('/admin')->status());
    }
}
