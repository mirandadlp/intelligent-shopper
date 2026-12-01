<?php

namespace Tests\Feature\Providers;

use App\Models\RetailerProduct;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\ProviderRegistry;
use App\Services\Providers\StructuredData\StructuredDataParser;
use App\Services\Providers\StructuredData\StructuredDataProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StructuredDataProviderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePublicDns();
    }

    protected function provider(): StructuredDataProvider
    {
        return app(ProviderRegistry::class)->get('structured_data');
    }

    protected function page(array $jsonLd, string $extraHead = ''): string
    {
        return '<html><head><title>Page</title>'.$extraHead.'<script type="application/ld+json">'.json_encode($jsonLd).'</script></head><body>x</body></html>';
    }

    public function test_parses_json_ld_product(): void
    {
        Http::fake([
            'shop.example.com/robots.txt' => Http::response('', 404),
            'shop.example.com/*' => Http::response($this->page([
                '@context' => 'https://schema.org', '@type' => 'Product', 'name' => 'Classic <b>Candle</b>',
                'brand' => ['@type' => 'Brand', 'name' => 'Lumen'], 'gtin13' => '0012345678905', 'mpn' => 'LC-1', 'sku' => 'SKU1',
                'image' => ['/img/candle.jpg'], 'description' => 'Nice', 'category' => 'Home > Candles',
                'offers' => ['@type' => 'Offer', 'price' => '68.00', 'priceCurrency' => 'USD', 'availability' => 'https://schema.org/InStock',
                    'itemCondition' => 'https://schema.org/NewCondition',
                    'priceSpecification' => [['@type' => 'UnitPriceSpecification', 'priceType' => 'https://schema.org/ListPrice', 'price' => 82]]],
            ])),
        ]);

        $c = $this->provider()->lookupUrl('https://shop.example.com/products/candle?utm_source=x');
        $this->assertSame('Classic Candle', $c->name);
        $this->assertSame('Lumen', $c->brand);
        $this->assertSame(68.0, $c->price);
        $this->assertSame(82.0, $c->originalPrice);
        $this->assertSame('in_stock', $c->availability);
        $this->assertSame('0012345678905', $c->gtin);
        $this->assertSame('https://shop.example.com/img/candle.jpg', $c->imageUrl);
        $this->assertSame('shop.example.com', $c->retailerDomain);
        $this->assertSame(17.1, $c->discountPct());
    }

    public function test_parses_graph_aggregate_offer_and_product_group_variants(): void
    {
        $html = $this->page(['@context' => 'https://schema.org', '@graph' => [
            ['@type' => 'WebPage', 'name' => 'Page'],
            ['@type' => 'ProductGroup', 'name' => 'Tee', 'brand' => 'Acme', 'hasVariant' => [
                ['@type' => 'Product', 'name' => 'Tee S', 'size' => 'S', 'color' => 'Black', 'sku' => 'T-S',
                    'offers' => ['@type' => 'Offer', 'price' => 20, 'priceCurrency' => 'EUR', 'availability' => 'OutOfStock']],
                ['@type' => 'Product', 'name' => 'Tee M', 'size' => 'M', 'color' => 'Black',
                    'offers' => ['@type' => 'Offer', 'price' => 22, 'priceCurrency' => 'EUR', 'availability' => 'InStock']],
            ]],
        ]]);
        $data = (new StructuredDataParser)->parse($html, 'https://shop.example.com/tee');
        $this->assertSame('Tee', $data['name']);
        $this->assertCount(2, $data['variants']);
        $this->assertSame('S', $data['variants'][0]['size']);
        $this->assertSame('out_of_stock', $data['variants'][0]['availability']);
        $this->assertSame('EUR', $data['currency']);

        $agg = (new StructuredDataParser)->parse($this->page(['@type' => 'Product', 'name' => 'Lamp',
            'offers' => ['@type' => 'AggregateOffer', 'lowPrice' => '49.99', 'highPrice' => '79.99', 'priceCurrency' => 'USD']]), 'https://a.com/x');
        $this->assertSame(49.99, $agg['price']);
        $this->assertSame(79.99, $agg['original_price']);
    }

    public function test_open_graph_fallback(): void
    {
        $html = '<html><head><meta property="og:title" content="OG Kettle"><meta property="og:image" content="https://cdn.a.com/k.jpg">'
            .'<meta property="product:price:amount" content="39.95"><meta property="product:price:currency" content="GBP">'
            .'<meta property="og:site_name" content="Kitchen Co"></head></html>';
        $data = (new StructuredDataParser)->parse($html, 'https://kitchen.example.com/k');
        $this->assertSame('opengraph', $data['source']);
        $this->assertSame('OG Kettle', $data['name']);
        $this->assertSame(39.95, $data['price']);
        $this->assertSame('GBP', $data['currency']);
        $this->assertNull((new StructuredDataParser)->parse('', 'https://a.com'));
    }

    public function test_access_restricted_and_captcha_and_missing_data(): void
    {
        Http::fake([
            'shop.example.com/robots.txt' => Http::response('', 404),
            'shop.example.com/blocked' => Http::response('Forbidden', 403),
            'shop.example.com/captcha' => Http::response('<html>Please complete the CAPTCHA. Are you a robot?</html>', 200),
            'shop.example.com/plain' => Http::response('<html><body>no data</body></html>', 200),
        ]);
        $p = $this->provider();
        foreach (['blocked' => 'restricts automated access', 'captcha' => 'access challenge', 'plain' => 'No structured product information'] as $path => $msg) {
            try {
                $p->lookupUrl("https://shop.example.com/{$path}");
                $this->fail("expected failure for {$path}");
            } catch (ProviderException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }
    }

    public function test_robots_disallow_is_reported(): void
    {
        Http::fake([
            'shop.example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /", 200),
            'shop.example.com/*' => Http::response($this->page(['@type' => 'Product', 'name' => 'X'])),
        ]);
        $this->expectException(ProviderException::class);
        $this->expectExceptionMessage('robots.txt');
        $this->provider()->lookupUrl('https://shop.example.com/p/1');
    }

    public function test_fetch_offer_for_listing_and_missing_price(): void
    {
        Http::fake([
            'shop.example.com/robots.txt' => Http::response('', 404),
            'shop.example.com/ok' => Http::response($this->page(['@type' => 'Product', 'name' => 'Mug',
                'offers' => ['price' => '12.50', 'priceCurrency' => 'USD', 'availability' => 'https://schema.org/LimitedAvailability']])),
            'shop.example.com/noprice' => Http::response($this->page(['@type' => 'Product', 'name' => 'Mug'])),
        ]);
        $listing = RetailerProduct::factory()->make(['url' => 'https://shop.example.com/ok', 'source_provider' => 'structured_data']);
        $this->assertTrue($this->provider()->supportsListing($listing));
        $offer = $this->provider()->fetchOffer($listing);
        $this->assertSame(12.5, $offer->price);
        $this->assertSame('low_stock', $offer->availability);
        $this->assertTrue($offer->verified);

        $listing->url = 'https://shop.example.com/noprice';
        $this->expectException(ProviderException::class);
        $this->provider()->fetchOffer($listing);
    }

    public function test_canonical_url_strips_tracking(): void
    {
        $this->assertSame('shop.example.com/p/1?color=red',
            $this->provider()->canonicalUrl('https://SHOP.example.com/p/1/?utm_source=a&color=red&gclid=x#frag'));
    }
}
