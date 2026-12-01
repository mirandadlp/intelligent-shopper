<?php

namespace Tests\Unit\Catalog;

use App\Models\Brand;
use App\Models\Product;
use App\Services\Catalog\ProductMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductMatcherTest extends TestCase
{
    use RefreshDatabase;

    protected function product(array $attrs = [], ?string $brand = 'Atelier Lumen'): Product
    {
        $b = $brand ? Brand::factory()->create(['name' => $brand]) : null;

        return Product::factory()->create(array_merge(['name' => 'Sandalwood Classic Candle 8.5 oz', 'brand_id' => $b?->id], $attrs));
    }

    protected function matcher(): ProductMatcher
    {
        return new ProductMatcher;
    }

    public function test_gtin_match_and_conflict(): void
    {
        $p = $this->product(['gtin' => '0012345678905']);
        $this->assertSame('matched', $this->matcher()->match($p, 'Anything', '12345678905')->status, 'leading zeros ignored');
        $this->assertSame(1.0, $this->matcher()->match($p, 'Anything', '0012345678905')->confidence);
        $this->assertSame('rejected', $this->matcher()->match($p, 'Sandalwood Classic Candle 8.5 oz', '0099999999999')->status);
    }

    public function test_mpn_match(): void
    {
        $p = $this->product(['mpn' => 'AL-SC-85']);
        $r = $this->matcher()->match($p, 'Totally different title', null, 'al sc 85');
        $this->assertSame('matched', $r->status);
        $this->assertSame(0.95, $r->confidence);
    }

    public function test_size_mismatch_rejected(): void
    {
        $r = $this->matcher()->match($this->product(), 'Atelier Lumen Sandalwood Classic Candle 6.5 oz', null, null, 'Atelier Lumen');
        $this->assertSame('rejected', $r->status);
        $this->assertStringContainsString('Different size', $r->notes[0]);
    }

    public function test_pack_quantity_mismatch_rejected(): void
    {
        $p = $this->product(['name' => 'Sport Socks 3-pack']);
        $this->assertSame('rejected', $this->matcher()->match($p, 'Atelier Lumen Sport Socks 6-pack')->status);
        $this->assertSame('matched', $this->matcher()->match($p, 'Atelier Lumen Sport Socks 3 pack')->status);
    }

    public function test_brand_mismatch_rejected(): void
    {
        $this->assertSame('rejected', $this->matcher()->match($this->product(), 'Sandalwood Classic Candle 8.5 oz', null, null, 'Other Brand')->status);
    }

    public function test_title_similarity_thresholds(): void
    {
        $p = $this->product();
        $good = $this->matcher()->match($p, 'Atelier Lumen Sandalwood Classic Candle 8.5 oz – Free Shipping', null, null, 'Atelier Lumen');
        $this->assertSame('matched', $good->status);
        $this->assertGreaterThanOrEqual(ProductMatcher::MATCH_THRESHOLD, $good->confidence);

        $partial = $this->matcher()->match($p, 'Atelier Lumen Sandalwood Diffuser');
        $this->assertContains($partial->status, ['needs_review', 'rejected']);

        $this->assertSame('rejected', $this->matcher()->match($p, 'Wireless gaming mouse')->status);
        $this->assertSame('needs_review', $this->matcher()->match($p, null)->status);
    }

    public function test_quantity_extraction(): void
    {
        $q = $this->matcher()->quantities('Serum 30 ml, 2-pack, 1.7 fl oz');
        $this->assertSame(30.0, $q['ml']);
        $this->assertSame(2.0, $q['pack']);
        $this->assertSame(1.7, $q['floz']);
    }
}
