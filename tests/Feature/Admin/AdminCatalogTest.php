<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\MonitoringJob;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\RetailerProduct;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\Queue;

class AdminCatalogTest extends AdminTestCase
{
    public function test_category_crud_with_unique_slugs(): void
    {
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => 'Outdoor Gear', 'icon' => 'tree', 'is_active' => true])
            ->assertSessionHas('success');
        $parent = Category::where('name', 'Outdoor Gear')->firstOrFail();
        $this->assertSame('outdoor-gear', $parent->slug);

        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => 'Tents', 'parent_id' => $parent->id]);
        $child = Category::where('name', 'Tents')->firstOrFail();
        $this->assertSame($parent->id, $child->parent_id);
        $this->assertSame('outdoor-gear-tents', $child->slug);

        // Same name at top level gets a distinct slug
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => 'Outdoor Gear']);
        $this->assertSame(2, Category::where('name', 'Outdoor Gear')->count());
        $this->assertTrue(Category::where('slug', 'outdoor-gear-2')->exists());

        $this->actingAs($this->admin)->patch(route('admin.categories.update', $child), ['name' => 'Camping Tents', 'parent_id' => $parent->id, 'is_active' => false]);
        $this->assertFalse($child->fresh()->is_active);
        $this->assertSame('Camping Tents', $child->fresh()->name);
    }

    public function test_category_cannot_be_its_own_parent_and_icon_is_validated(): void
    {
        $cat = Category::factory()->create();
        $this->actingAs($this->admin)->patch(route('admin.categories.update', $cat), ['name' => 'X', 'parent_id' => $cat->id])
            ->assertSessionHasErrors('parent_id');
        $this->actingAs($this->admin)->post(route('admin.categories.store'), ['name' => 'Y', 'icon' => '<script>'])
            ->assertSessionHasErrors('icon');
    }

    public function test_deleting_a_category_uncategorizes_its_products(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $product = Product::factory()->create(['category_id' => $child->id]);

        $this->actingAs($this->admin)->delete(route('admin.categories.destroy', $parent))->assertSessionHas('success');

        $this->assertModelMissing($parent);
        $this->assertModelMissing($child);
        $this->assertModelExists($product);
        $this->assertNull($product->fresh()->category_id);
    }

    public function test_retailer_crud_and_validation(): void
    {
        $payload = [
            'name' => 'Example Store', 'domain' => 'WWW.Example-Store.com', 'country_code' => 'us', 'currency' => 'usd',
            'ships_to' => 'us, ca', 'free_shipping_threshold' => 50, 'standard_shipping_cost' => 5.99,
            'is_authorized' => true, 'has_online' => true, 'is_active' => true,
        ];
        $this->actingAs($this->admin)->post(route('admin.retailers.store'), $payload)->assertSessionHas('success');

        $retailer = Retailer::where('domain', 'example-store.com')->firstOrFail();
        $this->assertSame('US', $retailer->country_code);
        $this->assertSame('USD', $retailer->currency);
        $this->assertSame(['US', 'CA'], $retailer->ships_to);

        // Duplicate domain and invalid host names are rejected
        $this->actingAs($this->admin)->post(route('admin.retailers.store'), $payload)->assertSessionHasErrors('domain');
        $this->actingAs($this->admin)->post(route('admin.retailers.store'), array_merge($payload, ['domain' => 'http://bad host/']))
            ->assertSessionHasErrors('domain');
        $this->actingAs($this->admin)->post(route('admin.retailers.store'), array_merge($payload, ['domain' => 'other.com', 'ships_to' => 'USA']))
            ->assertSessionHasErrors('ships_to');

        $this->actingAs($this->admin)->patch(route('admin.retailers.update', $retailer), array_merge($payload, ['name' => 'Renamed', 'ships_to' => '']))
            ->assertSessionHas('success');
        $this->assertSame('Renamed', $retailer->fresh()->name);
        $this->assertNull($retailer->fresh()->ships_to);

        $this->actingAs($this->admin)->delete(route('admin.retailers.destroy', $retailer))->assertSessionHas('success');
        $this->assertModelMissing($retailer);
    }

    public function test_product_update_delete_and_manual_monitoring(): void
    {
        Queue::fake();
        $category = Category::factory()->create();
        $product = Product::factory()->create();
        WishlistItem::factory()->create(['product_id' => $product->id, 'user_id' => User::factory()->create()->id]);

        $this->actingAs($this->admin)->patch(route('admin.products.update', $product), [
            'name' => 'Renamed product', 'category_id' => $category->id, 'monitoring_frequency' => 'manual',
        ])->assertSessionHas('success');
        $product->refresh();
        $this->assertSame('Renamed product', $product->name);
        $this->assertSame($category->id, $product->category_id);
        $this->assertNull($product->next_check_at);

        $this->actingAs($this->admin)->patch(route('admin.products.update', $product), ['name' => 'X', 'monitoring_frequency' => 'every_minute'])
            ->assertSessionHasErrors('monitoring_frequency');

        $this->actingAs($this->admin)->post(route('admin.monitoring.run', $product))->assertSessionHas('success');
        $this->assertSame(1, MonitoringJob::where('product_id', $product->id)->where('trigger', 'manual')->count());
        // A second request while one is in flight is deduplicated
        $this->actingAs($this->admin)->post(route('admin.monitoring.run', $product))->assertSessionHas('info');
        $this->assertSame(1, MonitoringJob::where('product_id', $product->id)->count());

        $this->actingAs($this->admin)->delete(route('admin.products.destroy', $product))->assertSessionHas('success');
        $this->assertModelMissing($product);
        $this->assertSame(0, WishlistItem::where('product_id', $product->id)->count());
    }

    public function test_matching_review_approves_and_rejects_listings(): void
    {
        $listing = RetailerProduct::factory()->create(['match_status' => 'needs_review', 'match_confidence' => 0.6, 'title' => 'Maybe the same']);

        $this->actingAs($this->admin)->get(route('admin.matching.index'))
            ->assertInertia(fn ($page) => $page->has('listings.data', 1));

        $this->actingAs($this->admin)->patch(route('admin.matching.update', $listing), ['match_status' => 'matched'])->assertSessionHas('success');
        $this->assertSame('matched', $listing->fresh()->match_status);
        $this->assertEquals(1.0, $listing->fresh()->match_confidence);

        $this->actingAs($this->admin)->patch(route('admin.matching.update', $listing), ['match_status' => 'rejected']);
        $this->assertSame('rejected', $listing->fresh()->match_status);

        $this->actingAs($this->admin)->patch(route('admin.matching.update', $listing), ['match_status' => 'maybe'])
            ->assertSessionHasErrors('match_status');
    }
}
