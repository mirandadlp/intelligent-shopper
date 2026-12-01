<?php

namespace Tests\Feature\Providers;

use App\Models\RetailerProduct;
use App\Services\Providers\Data\SearchContext;
use App\Services\Providers\Ebay\EbayBrowseProvider;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\Exceptions\ProviderNotConfiguredException;
use App\Services\Providers\ProviderRegistry;
use App\Services\Providers\SerpApi\SerpApiShoppingProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExternalApiProvidersTest extends TestCase
{
    use RefreshDatabase;

    protected function ebay(array $config = []): EbayBrowseProvider
    {
        return new EbayBrowseProvider(app(ProviderRegistry::class), array_merge(['client_id' => 'id', 'client_secret' => 'secret', 'marketplace' => 'EBAY_US'], $config));
    }

    public function test_ebay_search_and_item_lookup(): void
    {
        Http::fake([
            'api.ebay.com/identity/*' => Http::response(['access_token' => 'tok', 'expires_in' => 7200]),
            'api.ebay.com/buy/browse/v1/item_summary/search*' => Http::response(['itemSummaries' => [[
                'itemId' => 'v1|123|0', 'title' => 'Aurora Headphones', 'price' => ['value' => '199.99', 'currency' => 'USD'],
                'condition' => 'Used', 'itemWebUrl' => 'https://www.ebay.com/itm/123', 'image' => ['imageUrl' => 'https://i.ebayimg.com/a.jpg'],
                'shippingOptions' => [['shippingCost' => ['value' => '0.00']]],
            ]]]),
            'api.ebay.com/buy/browse/v1/item/get_item_by_legacy_id*' => Http::response([
                'itemId' => 'v1|123456789012|0', 'title' => 'Aurora Headphones', 'brand' => 'Sonique', 'gtin' => '0000000000024',
                'price' => ['value' => '189.00', 'currency' => 'USD'], 'condition' => 'New',
                'estimatedAvailabilities' => [['estimatedAvailabilityStatus' => 'IN_STOCK']],
            ]),
            'api.ebay.com/buy/browse/v1/item/v1*' => Http::response([
                'itemId' => 'v1|9|0', 'title' => 'Aurora', 'price' => ['value' => '150.00', 'currency' => 'USD'],
                'estimatedAvailabilities' => [['estimatedAvailabilityStatus' => 'OUT_OF_STOCK']],
            ]),
        ]);

        $results = $this->ebay()->search('aurora', new SearchContext);
        $this->assertCount(1, $results);
        $this->assertSame(199.99, $results[0]->price);
        $this->assertSame('used', $results[0]->condition);
        $this->assertSame(0.0, $results[0]->shippingCost);
        Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer tok') && $r->hasHeader('X-EBAY-C-MARKETPLACE-ID', 'EBAY_US'));

        $this->assertTrue($this->ebay()->supportsUrl('https://www.ebay.com/itm/some-title/123456789012?hash=x'));
        $this->assertFalse($this->ebay()->supportsUrl('https://www.notebay.com/itm/123456789012'));
        $c = $this->ebay()->lookupUrl('https://www.ebay.com/itm/123456789012');
        $this->assertSame('Sonique', $c->brand);
        $this->assertSame('in_stock', $c->availability);

        $listing = RetailerProduct::factory()->make(['source_provider' => 'ebay', 'external_id' => 'v1|9|0']);
        $this->assertTrue($this->ebay()->supportsListing($listing));
        $offer = $this->ebay()->fetchOffer($listing);
        $this->assertSame(150.0, $offer->price);
        $this->assertSame('out_of_stock', $offer->availability);
    }

    public function test_ebay_errors(): void
    {
        Http::fake([
            'api.ebay.com/identity/*' => Http::response(['access_token' => 'tok']),
            'api.ebay.com/buy/browse/v1/item/*' => Http::response([], 404),
            'api.ebay.com/buy/browse/v1/item_summary/*' => Http::response([], 500),
        ]);
        $listing = RetailerProduct::factory()->make(['source_provider' => 'ebay', 'external_id' => 'v1|9|0']);
        try {
            $this->ebay()->fetchOffer($listing);
            $this->fail();
        } catch (ProviderException $e) {
            $this->assertStringContainsString('no longer exists', $e->getMessage());
        }
        try {
            $this->ebay()->search('x', new SearchContext);
            $this->fail();
        } catch (ProviderException $e) {
            $this->assertTrue($e->retryable);
        }
    }

    public function test_ebay_not_configured(): void
    {
        $p = $this->ebay(['client_id' => null]);
        $this->assertFalse($p->isConfigured());
        $this->assertStringContainsString('EBAY_CLIENT_ID', $p->configurationHint());
        $this->expectException(ProviderNotConfiguredException::class);
        $p->search('x', new SearchContext);
    }

    public function test_serpapi_not_configured_and_parsing(): void
    {
        $unconfigured = new SerpApiShoppingProvider(app(ProviderRegistry::class), ['api_key' => null]);
        $this->assertFalse($unconfigured->isConfigured());
        try {
            $unconfigured->search('x', new SearchContext);
            $this->fail();
        } catch (ProviderNotConfiguredException) {
        }

        Http::fake(['serpapi.com/*' => Http::response(['shopping_results' => [
            ['title' => 'Candle', 'extracted_price' => 70.5, 'source' => 'Home Store', 'link' => 'https://www.google.com/shopping/x', 'product_id' => '42', 'delivery' => 'Free delivery'],
            ['title' => 'Candle 2', 'price' => '$80.00', 'source' => 'Shop', 'link' => 'https://www.shop.example.com/c'],
        ]])]);
        $p = new SerpApiShoppingProvider(app(ProviderRegistry::class), ['api_key' => 'k']);
        $r = $p->search('candle', new SearchContext);
        $this->assertSame('home-store.shopping', $r[0]->retailerDomain);
        $this->assertSame('gshop:42', $r[0]->externalId);
        $this->assertSame(0.0, $r[0]->shippingCost);
        $this->assertSame('shop.example.com', $r[1]->retailerDomain);
        $this->assertSame(80.0, $r[1]->price);
    }
}
