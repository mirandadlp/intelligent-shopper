<?php

namespace Tests\Unit\Deal;

use App\Models\Brand;
use App\Models\CashbackOffer;
use App\Models\Product;
use App\Models\RetailerProduct;
use App\Services\Currency\CurrencyConverter;
use App\Services\Deal\CashbackEligibility;
use App\Services\Deal\UserContext;
use App\Services\Monitoring\OfferRecorder;
use App\Services\Providers\Data\OfferData;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class CashbackAndCurrencyTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function cb($offer, array $attrs = [], float $subtotal = 100)
    {
        $c = CashbackOffer::factory()->create(array_merge(['retailer_id' => $offer->retailer_id], $attrs));

        return app(CashbackEligibility::class)->evaluate($c->fresh('provider'), $offer, $offer->product->fresh(), $subtotal, new UserContext);
    }

    public function test_percent_fixed_and_cap(): void
    {
        $offer = $this->makeOffer(100);
        $this->assertSame(6.0, $this->cb($offer, ['rate' => 6])->amount);
        $this->assertSame(4.0, $this->cb($offer, ['rate_type' => 'fixed', 'rate' => 4])->amount);
        $this->assertSame(2.5, $this->cb($offer, ['rate' => 10, 'max_cashback' => 2.5])->amount);
        $this->assertContains('Cashback is paid after purchase and is not guaranteed.', $this->cb($offer)->notes);
    }

    public function test_expired_not_started_and_exclusions(): void
    {
        $brand = Brand::factory()->create();
        $offer = $this->makeOffer(100, [], [], Product::factory()->create(['brand_id' => $brand->id]));
        $this->assertFalse($this->cb($offer, ['expires_at' => now()->subDay()])->eligible);
        $this->assertFalse($this->cb($offer, ['verification_status' => 'expired'])->eligible);
        $this->assertFalse($this->cb($offer, ['starts_at' => now()->addDay()])->eligible);
        $this->assertFalse($this->cb($offer, ['excluded_brand_ids' => [$brand->id]])->eligible);
        $other = $this->makeOffer(100);
        $c = CashbackOffer::factory()->create(['retailer_id' => $other->retailer_id]);
        $this->assertFalse(app(CashbackEligibility::class)->evaluate($c, $offer, $offer->product, 100, new UserContext)->eligible);
    }

    public function test_currency_converter(): void
    {
        $c = app(CurrencyConverter::class);
        $this->assertSame(1.0, $c->rate('USD', 'USD'));
        $this->assertEqualsWithDelta(0.92, $c->rate('USD', 'EUR'), 0.0001);
        $this->assertEqualsWithDelta(1.38 / 0.79, $c->rate('GBP', 'CAD'), 0.0001);
        $this->assertSame(92.0, $c->convert(100, 'USD', 'EUR'));
        $this->assertTrue($c->supports('jpy'));
        $this->expectException(InvalidArgumentException::class);
        $c->rate('USD', 'XYZ');
    }

    public function test_offer_recorder_converts_and_keeps_source_currency(): void
    {
        $product = Product::factory()->create(['reference_currency' => 'USD']);
        $listing = RetailerProduct::factory()->create(['product_id' => $product->id]);

        $result = app(OfferRecorder::class)->record($listing, new OfferData(providerKey: 'test', price: 92, currency: 'EUR', originalPrice: 115));
        $offer = $result['offer']->fresh();
        $this->assertSame('USD', $offer->currency);
        $this->assertEquals(100.00, (float) $offer->price);
        $this->assertEquals(125.00, (float) $offer->original_price);
        $this->assertSame('EUR', $offer->source_currency);
        $this->assertEquals(92.00, (float) $offer->source_price);
        $this->assertEqualsWithDelta(1 / 0.92, $offer->exchange_rate, 0.0001);
        $this->assertDatabaseHas('price_history', ['retailer_product_id' => $listing->id, 'price' => 100.00, 'source_currency' => 'EUR', 'currency' => 'USD']);
    }

    public function test_offer_recorder_keeps_source_currency_when_rate_unknown(): void
    {
        $product = Product::factory()->create(['reference_currency' => 'USD']);
        $listing = RetailerProduct::factory()->create(['product_id' => $product->id]);
        $offer = app(OfferRecorder::class)->record($listing, new OfferData(providerKey: 'test', price: 50, currency: 'BRL'))['offer'];
        $this->assertSame('BRL', $offer->currency);
        $this->assertEquals(50, (float) $offer->price);
    }
}
