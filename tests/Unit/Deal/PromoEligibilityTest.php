<?php

namespace Tests\Unit\Deal;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Services\Deal\PromoEligibility;
use App\Services\Deal\UserContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class PromoEligibilityTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function check(PromotionalCode $code, $offer, float $subtotal = 100, ?UserContext $ctx = null, ?float $shipping = 5)
    {
        return app(PromoEligibility::class)->evaluate($code->fresh(), $offer, $offer->product->fresh(), $subtotal, $shipping, $ctx ?? new UserContext);
    }

    protected function code($offer, array $attrs = []): PromotionalCode
    {
        return PromotionalCode::factory()->create(array_merge(['retailer_id' => $offer->retailer_id], $attrs));
    }

    public function test_sitewide_percent_code(): void
    {
        $offer = $this->makeOffer(100);
        $r = $this->check($this->code($offer, ['discount_value' => 20]), $offer);
        $this->assertTrue($r->eligible);
        $this->assertSame(20.0, $r->amount);
    }

    public function test_other_retailer_code_rejected(): void
    {
        $offer = $this->makeOffer(100);
        $other = $this->makeOffer(100);
        $this->assertFalse($this->check($this->code($other), $offer)->eligible);
    }

    public function test_expired_and_not_started_and_status(): void
    {
        $offer = $this->makeOffer(100);
        $this->assertFalse($this->check($this->code($offer, ['expires_at' => now()->subMinute()]), $offer)->eligible);
        $this->assertFalse($this->check($this->code($offer, ['starts_at' => now()->addDay()]), $offer)->eligible);
        $this->assertFalse($this->check($this->code($offer, ['verification_status' => 'expired']), $offer)->eligible);
        $unverified = $this->check($this->code($offer, ['verification_status' => 'unverified']), $offer);
        $this->assertTrue($unverified->eligible);
        $this->assertNotEmpty($unverified->notes);
    }

    public function test_minimum_purchase(): void
    {
        $offer = $this->makeOffer(40);
        $code = $this->code($offer, ['min_purchase' => 50]);
        $r = $this->check($code, $offer, 40);
        $this->assertFalse($r->eligible);
        $this->assertStringContainsString('minimum purchase', $r->reasons[0]);
        $this->assertTrue($this->check($code, $offer, 50)->eligible);
    }

    public function test_country_restriction(): void
    {
        $offer = $this->makeOffer(100);
        $code = $this->code($offer, ['countries' => ['CA']]);
        $this->assertFalse($this->check($code, $offer, 100, new UserContext(countryCode: 'US'))->eligible);
        $this->assertTrue($this->check($code, $offer, 100, new UserContext(countryCode: 'CA', currency: 'USD'))->eligible);
    }

    public function test_membership_and_first_time_requirements(): void
    {
        $offer = $this->makeOffer(100);
        $member = $this->code($offer, ['requires_membership' => true]);
        $first = $this->code($offer, ['first_time_customer_only' => true]);
        $this->assertFalse($this->check($member, $offer)->eligible);
        $this->assertTrue($this->check($member, $offer, 100, new UserContext(membershipRetailerIds: [$offer->retailer_id]))->eligible);
        $this->assertFalse($this->check($first, $offer)->eligible);
        $this->assertTrue($this->check($first, $offer, 100, new UserContext(firstTimeRetailerIds: [$offer->retailer_id]))->eligible);
    }

    public function test_excludes_sale_items(): void
    {
        $sale = $this->makeOffer(80, ['original_price' => 100]);
        $this->assertFalse($this->check($this->code($sale, ['excludes_sale_items' => true]), $sale)->eligible);
        $full = $this->makeOffer(100);
        $this->assertTrue($this->check($this->code($full, ['excludes_sale_items' => true]), $full)->eligible);
    }

    public function test_scopes_brand_category_with_lineage_and_product(): void
    {
        $brand = Brand::factory()->create();
        $parent = Category::factory()->create();
        $child = Category::factory()->create(['parent_id' => $parent->id]);
        $product = Product::factory()->create(['brand_id' => $brand->id, 'category_id' => $child->id]);
        $offer = $this->makeOffer(100, [], [], $product);

        $this->assertTrue($this->check($this->code($offer, ['scope' => 'brand', 'eligible_brand_ids' => [$brand->id]]), $offer)->eligible);
        $this->assertFalse($this->check($this->code($offer, ['scope' => 'brand', 'eligible_brand_ids' => [999]]), $offer)->eligible);
        $this->assertTrue($this->check($this->code($offer, ['scope' => 'category', 'eligible_category_ids' => [$parent->id]]), $offer)->eligible, 'parent category covers child');
        $this->assertFalse($this->check($this->code($offer, ['scope' => 'category', 'eligible_category_ids' => [999]]), $offer)->eligible);
        $this->assertTrue($this->check($this->code($offer, ['scope' => 'product', 'eligible_product_ids' => [$product->id]]), $offer)->eligible);
        $this->assertFalse($this->check($this->code($offer, ['scope' => 'product', 'eligible_product_ids' => []]), $offer)->eligible);
    }

    public function test_exclusions(): void
    {
        $brand = Brand::factory()->create();
        $cat = Category::factory()->create();
        $product = Product::factory()->create(['brand_id' => $brand->id, 'category_id' => $cat->id]);
        $offer = $this->makeOffer(100, [], [], $product);
        $this->assertFalse($this->check($this->code($offer, ['excluded_brand_ids' => [$brand->id]]), $offer)->eligible);
        $this->assertFalse($this->check($this->code($offer, ['excluded_product_ids' => [$product->id]]), $offer)->eligible);
        $this->assertFalse($this->check($this->code($offer, ['excluded_category_ids' => [$cat->id]]), $offer)->eligible);
    }

    public function test_max_discount_cap_fixed_and_free_shipping(): void
    {
        $offer = $this->makeOffer(500);
        $this->assertSame(40.0, $this->check($this->code($offer, ['discount_value' => 20, 'max_discount' => 40]), $offer, 500)->amount);
        $this->assertSame(30.0, $this->check($this->code($offer, ['discount_type' => 'fixed', 'discount_value' => 50]), $offer, 30)->amount, 'fixed never exceeds subtotal');
        $this->assertSame(5.0, $this->check($this->code($offer, ['discount_type' => 'free_shipping', 'discount_value' => 0]), $offer, 500, null, 5)->amount);
        $this->assertFalse($this->check($this->code($offer, ['discount_type' => 'free_shipping', 'discount_value' => 0]), $offer, 500, null, 0)->eligible, 'no shipping, no value');
    }

    public function test_fixed_code_currency_mismatch(): void
    {
        $offer = $this->makeOffer(100);
        $r = $this->check($this->code($offer, ['discount_type' => 'fixed', 'discount_value' => 10, 'currency' => 'EUR']), $offer);
        $this->assertFalse($r->eligible);
    }
}
