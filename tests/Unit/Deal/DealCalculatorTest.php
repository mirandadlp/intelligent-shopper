<?php

namespace Tests\Unit\Deal;

use App\Models\CashbackOffer;
use App\Models\Product;
use App\Models\PromotionalCode;
use App\Models\User;
use App\Services\Deal\DealCalculator;
use App\Services\Deal\UserContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsCatalog;
use Tests\TestCase;

class DealCalculatorTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    protected function calc(): DealCalculator
    {
        return app(DealCalculator::class);
    }

    public function test_checkout_and_effective_price_formula(): void
    {
        $offer = $this->makeOffer(50, ['shipping_cost' => 5]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'discount_type' => 'fixed', 'discount_value' => 10]);
        CashbackOffer::factory()->create(['retailer_id' => $offer->retailer_id, 'rate' => 10]);

        $ctx = new UserContext(countryCode: 'US', region: 'CA'); // 7.25 %
        $e = $this->calc()->evaluate($offer, $offer->product, $ctx, 2);

        $this->assertSame(100.0, $e->subtotal);
        $this->assertSame(10.0, $e->promoDiscount);
        $this->assertSame(5.0, $e->shipping);
        $this->assertSame(7.25, $e->taxRate);
        $this->assertSame(6.53, $e->tax);              // 90 × 7.25 %
        $this->assertSame(101.53, $e->checkoutPrice);  // 100 − 10 + 5 + 6.53
        $this->assertSame(9.0, $e->cashbackAmount);    // 10 % of post-discount, pre-tax subtotal
        $this->assertSame(92.53, $e->effectivePrice);
        $this->assertNotEquals($e->checkoutPrice, $e->effectivePrice, 'cashback kept separate from checkout');
    }

    public function test_free_shipping_threshold_is_rechecked_after_discount(): void
    {
        // $78 − 15 % = $66.30, below the $75 threshold ⇒ shipping is charged
        $offer = $this->makeOffer(78, ['shipping_cost' => null], ['free_shipping_threshold' => 75, 'standard_shipping_cost' => 6.95]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'discount_type' => 'percent', 'discount_value' => 15, 'min_purchase' => 50]);

        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext);
        $this->assertSame(11.7, $e->promoDiscount);
        $this->assertSame(6.95, $e->shipping);
        $this->assertSame(73.25, $e->checkoutPrice);

        $noCode = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, collect());
        $this->assertSame(0.0, $noCode->shipping);
        $this->assertSame(78.0, $noCode->checkoutPrice);
    }

    public function test_unknown_shipping_is_flagged(): void
    {
        $offer = $this->makeOffer(20, ['shipping_cost' => null]);
        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, collect(), collect());
        $this->assertNull($e->shipping);
        $this->assertSame(20.0, $e->checkoutPrice);
        $this->assertContains('Shipping cost unknown — not included.', $e->notes);
    }

    public function test_tax_rules_by_region_and_vat_country(): void
    {
        $offer = $this->makeOffer(100);
        $this->assertSame(4.0, $this->calc()->evaluate($offer, $offer->product, new UserContext(region: 'NY'), 1, collect(), collect())->tax);
        $this->assertSame(0.0, $this->calc()->evaluate($offer, $offer->product, new UserContext(region: 'OR'), 1, collect(), collect())->tax);
        $this->assertSame(0.0, $this->calc()->evaluate($offer, $offer->product, new UserContext(countryCode: 'GB', currency: 'USD'), 1, collect(), collect())->tax);
        $this->assertSame(13.0, $this->calc()->evaluate($offer, $offer->product, new UserContext(countryCode: 'CA', region: 'ON', currency: 'USD'), 1, collect(), collect())->tax);
        $this->assertSame(9.5, $this->calc()->evaluate($offer, $offer->product, new UserContext(taxRateOverride: 9.5), 1, collect(), collect())->tax);
        $noRegion = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, collect(), collect());
        $this->assertTrue(collect($noRegion->notes)->contains(fn ($n) => str_contains($n, 'state or province')));
    }

    public function test_currency_conversion_to_user_currency(): void
    {
        $offer = $this->makeOffer(100, ['currency' => 'EUR', 'shipping_cost' => 0]);
        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext(currency: 'USD'), 1, collect(), collect());
        $this->assertSame('USD', $e->currency);
        $this->assertEqualsWithDelta(108.70, $e->unitPrice, 0.01); // 100 / 0.92
        $this->assertTrue(collect($e->notes)->contains(fn ($n) => str_contains($n, 'Converted from EUR')));
    }

    public function test_best_single_code_is_chosen_and_non_stackable_codes_are_not_combined(): void
    {
        $offer = $this->makeOffer(100);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'TEN', 'discount_type' => 'percent', 'discount_value' => 10]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'FIFTEEN', 'discount_type' => 'fixed', 'discount_value' => 15]);

        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, null, collect());
        $this->assertSame(15.0, $e->promoDiscount);
        $this->assertCount(1, $e->appliedCodes);
        $this->assertSame('FIFTEEN', $e->appliedCodes[0]['code']);
    }

    public function test_stackable_codes_are_combined_sequentially(): void
    {
        $offer = $this->makeOffer(100, ['shipping_cost' => 8]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'A', 'discount_type' => 'fixed', 'discount_value' => 10, 'stackable' => true]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'B', 'discount_type' => 'percent', 'discount_value' => 10, 'stackable' => true]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'SHIP', 'discount_type' => 'free_shipping', 'stackable' => true]);

        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, null, collect());
        $this->assertSame(19.0, $e->promoDiscount); // 10 then 10 % of remaining 90
        $this->assertSame(0.0, $e->shipping);
        $this->assertEqualsCanonicalizing(['A', 'B', 'SHIP'], array_column($e->appliedCodes, 'code'));
    }

    public function test_mixed_stackable_and_non_stackable_uses_best_option_only(): void
    {
        $offer = $this->makeOffer(100);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'S1', 'discount_type' => 'fixed', 'discount_value' => 5, 'stackable' => true]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'S2', 'discount_type' => 'fixed', 'discount_value' => 5, 'stackable' => true]);
        PromotionalCode::factory()->create(['retailer_id' => $offer->retailer_id, 'code' => 'BIG', 'discount_type' => 'fixed', 'discount_value' => 12, 'stackable' => false]);

        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, null, collect());
        $this->assertSame(12.0, $e->promoDiscount);
        $this->assertSame(['BIG'], array_column($e->appliedCodes, 'code'));
    }

    public function test_best_cashback_provider_only(): void
    {
        $offer = $this->makeOffer(200);
        CashbackOffer::factory()->create(['retailer_id' => $offer->retailer_id, 'rate' => 3]);
        CashbackOffer::factory()->create(['retailer_id' => $offer->retailer_id, 'rate' => 8, 'max_cashback' => 10]);
        CashbackOffer::factory()->create(['retailer_id' => $offer->retailer_id, 'rate' => 5]);

        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, collect());
        $this->assertSame(10.0, $e->cashbackAmount); // 5% of 200 = 10, capped 8% → 10; tie keeps first best
        $this->assertSame(190.0, $e->effectivePrice);
    }

    public function test_evaluate_item_excludes_retailers_and_non_equivalent_offers_and_sorts(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $cheap = $this->makeOffer(80, [], [], $product);
        $mid = $this->makeOffer(90, [], [], $product);
        $refurb = $this->makeOffer(50, ['condition' => 'refurbished'], [], $product);
        $out = $this->makeOffer(40, ['availability' => 'out_of_stock'], [], $product);
        $review = $this->makeOffer(30, [], [], $product, ['match_status' => 'needs_review']);
        $item = $this->makeItem($user, $product);

        $user->retailerPreferences()->attach($cheap->retailer_id, ['preference' => 'excluded']);

        $evals = $this->calc()->evaluateItem($item);
        $ids = $evals->map(fn ($e) => $e->offer->id)->all();
        $this->assertNotContains($cheap->id, $ids, 'excluded retailer');
        $this->assertNotContains($refurb->id, $ids, 'different condition');
        $this->assertNotContains($review->id, $ids, 'unmatched listing');
        $this->assertSame([$mid->id, $out->id], $ids, 'purchasable offers first');
        $this->assertFalse($evals->last()->purchasable);

        $item->update(['preferred_condition' => 'any']);
        $this->assertContains($refurb->id, $this->calc()->evaluateItem($item->fresh())->map(fn ($e) => $e->offer->id)->all());
    }

    public function test_stale_offers_are_flagged(): void
    {
        $offer = $this->makeOffer(10, ['last_verified_at' => now()->subDays(10)]);
        $e = $this->calc()->evaluate($offer, $offer->product, new UserContext, 1, collect(), collect());
        $this->assertFalse($e->fresh);
        $this->assertTrue($e->purchasable);
    }
}
