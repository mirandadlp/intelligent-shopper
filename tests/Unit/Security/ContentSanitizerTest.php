<?php

namespace Tests\Unit\Security;

use App\Services\Security\ContentSanitizer;
use PHPUnit\Framework\TestCase;

class ContentSanitizerTest extends TestCase
{
    public function test_text_strips_markup_and_scripts(): void
    {
        $out = ContentSanitizer::text('<b>Great</b> <script>alert(1)</script>candle &amp; more   ');
        $this->assertStringNotContainsString('<', $out);
        $this->assertStringNotContainsString('alert', $out);
        $this->assertStringStartsWith('Great', $out);
        $this->assertStringContainsString('& more', $out);
        $this->assertNull(ContentSanitizer::text('   '));
        $this->assertSame(10, mb_strlen(ContentSanitizer::text(str_repeat('a', 50), 10)));
    }

    public function test_url_only_allows_http(): void
    {
        $this->assertSame('https://a.com/x.jpg', ContentSanitizer::url('https://a.com/x.jpg'));
        $this->assertNull(ContentSanitizer::url('javascript:alert(1)'));
        $this->assertNull(ContentSanitizer::url('data:image/png;base64,xx'));
        $this->assertNull(ContentSanitizer::url('//a.com/x.jpg'));
    }

    public function test_money_parsing(): void
    {
        $this->assertSame(1234.56, ContentSanitizer::money('$1,234.56'));
        $this->assertSame(1234.56, ContentSanitizer::money('1.234,56 €'));
        $this->assertSame(12.5, ContentSanitizer::money('12,50'));
        $this->assertSame(99.0, ContentSanitizer::money(99));
        $this->assertNull(ContentSanitizer::money('free'));
        $this->assertNull(ContentSanitizer::money(null));
        $this->assertNull(ContentSanitizer::money(-5));
    }

    public function test_currency_normalization(): void
    {
        $this->assertSame('EUR', ContentSanitizer::currency('eur'));
        $this->assertSame('USD', ContentSanitizer::currency('dollars'));
    }
}
