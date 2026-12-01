<?php

namespace Tests\Feature\Wishlist;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class FilterTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected User $user;

    protected WishlistItem $cheap;

    protected WishlistItem $mid;

    protected WishlistItem $pricey;

    protected Category $parent;

    protected Category $child;

    protected Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(10, 0));
        $this->user = User::factory()->create();
        $this->parent = Category::factory()->create();
        $this->child = Category::factory()->create(['parent_id' => $this->parent->id]);
        $this->brand = Brand::factory()->create();

        $p1 = Product::factory()->create(['category_id' => $this->child->id, 'brand_id' => $this->brand->id]);
        $p2 = Product::factory()->create(['category_id' => $this->parent->id]);
        $p3 = Product::factory()->create();

        // offers: p1 at an in-store domestic retailer with clearance tag; p3 at an international retailer
        $this->makeOffer(20, ['is_in_store' => true, 'is_online' => true, 'tags' => ['clearance'], 'expires_at' => now()->addDays(3)], [], $p1);
        $this->makeOffer(60, [], [], $p2);
        $this->makeOffer(150, ['ships_internationally' => true], ['country_code' => 'GB', 'currency' => 'GBP'], $p3);

        $this->cheap = $this->makeItem($this->user, $p1, ['best_price' => 20, 'best_checkout_price' => 20, 'best_effective_price' => 19,
            'discount_pct' => 30, 'savings_amount' => 9, 'target_price' => 25, 'target_gap_pct' => -20, 'best_cashback_rate' => 5, 'best_cashback_amount' => 1]);
        $this->mid = $this->makeItem($this->user, $p2, ['best_price' => 60, 'best_checkout_price' => 60, 'best_effective_price' => 55,
            'discount_pct' => 10, 'savings_amount' => 6, 'target_price' => 50, 'target_gap_pct' => 20, 'has_free_shipping' => true]);
        $this->pricey = $this->makeItem($this->user, $p3, ['best_price' => 150, 'best_checkout_price' => 150, 'best_effective_price' => 150,
            'discount_pct' => null]);
    }

    protected function ids(array $query): array
    {
        $ids = [];
        $this->actingAs($this->user)->get('/wishlist?'.http_build_query($query))->assertOk()
            ->assertInertia(function ($page) use (&$ids) {
                $ids = collect($page->toArray()['props']['items']['data'])->pluck('id')->all();
            });

        return $ids;
    }

    public function test_price_filters(): void
    {
        $this->assertEqualsCanonicalizing([$this->mid->id], $this->ids(['price_min' => 30, 'price_max' => 100]));
        $this->assertEqualsCanonicalizing([$this->cheap->id, $this->mid->id], $this->ids(['price_basis' => 'effective', 'price_max' => 55]));
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['discount_min' => 20]));
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['savings_min' => 8]));
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['below_target' => 1]));
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['cashback_min' => 3]));
        $this->assertEqualsCanonicalizing([$this->mid->id], $this->ids(['free_shipping' => 1]));
    }

    public function test_category_includes_subcategories_and_brand(): void
    {
        $this->assertEqualsCanonicalizing([$this->cheap->id, $this->mid->id], $this->ids(['category_id' => $this->parent->id]));
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['category_id' => $this->child->id]));
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['brand_ids' => [$this->brand->id]]));
    }

    public function test_channel_geography_and_offer_tags(): void
    {
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['channel' => 'both']));
        $this->assertEqualsCanonicalizing([$this->pricey->id], $this->ids(['channel' => 'international']));
        $this->assertEqualsCanonicalizing([$this->pricey->id], $this->ids(['retailer_scope' => 'international']));
        $this->assertEqualsCanonicalizing([$this->cheap->id, $this->mid->id], $this->ids(['retailer_scope' => 'domestic']));
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['offer_tags' => ['clearance']]));
        $this->assertEqualsCanonicalizing([$this->pricey->id], $this->ids(['country' => 'GB']));
    }

    public function test_date_filters(): void
    {
        $this->assertEqualsCanonicalizing([$this->cheap->id], $this->ids(['expiring' => 'week']));
        $this->assertSame([], $this->ids(['expiring' => 'today']));
        $this->cheap->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->assertEqualsCanonicalizing([$this->mid->id, $this->pricey->id], $this->ids(['added_from' => now()->subDays(5)->toDateString()]));

        $code = PromotionalCode::factory()->create(['retailer_id' => $this->mid->product->offers()->first()->retailer_id, 'expires_at' => now()->addHours(5)]);
        $this->assertContains($this->mid->id, $this->ids(['expiring' => 'today']));
    }

    public function test_status_text_search_and_sorting(): void
    {
        $this->pricey->update(['status' => 'paused']);
        $this->assertEqualsCanonicalizing([$this->cheap->id, $this->mid->id], $this->ids([]));
        $this->assertSame([$this->pricey->id], $this->ids(['status' => 'paused']));
        $this->assertSame([$this->mid->id], $this->ids(['q' => mb_substr($this->mid->product->name, 0, 12)]));

        $this->pricey->update(['status' => 'active']);
        $this->assertSame([$this->cheap->id, $this->mid->id, $this->pricey->id], $this->ids(['sort' => 'effective_price']));
        $this->assertSame([$this->cheap->id, $this->mid->id, $this->pricey->id], $this->ids(['sort' => 'discount']), 'nulls last');
        $this->assertSame([$this->cheap->id, $this->mid->id, $this->pricey->id], $this->ids(['sort' => 'target']));
    }

    public function test_excluded_retailers_never_satisfy_offer_filters(): void
    {
        $retailerId = $this->cheap->product->offers()->first()->retailer_id;
        $this->user->retailerPreferences()->attach($retailerId, ['preference' => 'excluded']);
        $this->assertSame([], $this->ids(['offer_tags' => ['clearance']]));
    }

    public function test_invalid_filter_values_are_ignored(): void
    {
        $this->assertCount(3, $this->ids(['sort' => 'DROP TABLE', 'channel' => 'teleport', 'price_min' => 'abc', 'added_from' => 'not-a-date']));
    }

    public function test_offers_page_filters(): void
    {
        $other = User::factory()->create();
        $this->makeItem($other, $foreign = Product::factory()->create());
        $this->makeOffer(1, [], [], $foreign);

        $get = function (array $q) {
            $ids = [];
            $this->actingAs($this->user)->get('/offers?'.http_build_query($q))->assertOk()
                ->assertInertia(function ($page) use (&$ids) {
                    $ids = collect($page->toArray()['props']['offers']['data'])->pluck('price')->all();
                });

            return $ids;
        };
        $this->assertEquals([20, 60, 150], $get([]), 'only own wishlist products, sorted by price');
        $this->assertEquals([60], $get(['price_min' => 50, 'price_max' => 100]));
        $this->assertEquals([20], $get(['offer_tags' => ['clearance']]));
    }

    public function test_saved_filter_presets(): void
    {
        $this->actingAs($this->user)->post('/saved-filters', ['context' => 'wishlist', 'name' => 'Cheap', 'filters' => ['price_max' => 50, 'page' => 3, 'bad' => ['nested' => ['x']]]])
            ->assertSessionHas('success');
        $preset = $this->user->savedFilters()->firstOrFail();
        $this->assertSame(['price_max' => 50], $preset->filters);

        $this->get('/wishlist')->assertInertia(fn ($p) => $p->has('savedFilters', 1));
        $this->post('/saved-filters', ['context' => 'nope', 'name' => 'x', 'filters' => ['a' => 1]])->assertSessionHasErrors('context');
    }
}
