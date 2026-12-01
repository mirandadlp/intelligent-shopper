<?php

namespace Tests\Unit\Security;

use App\Services\Security\UnsafeUrlException;
use App\Services\Security\UrlGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UrlGuardTest extends TestCase
{
    protected function guard(array $resolveTo = ['93.184.216.34']): UrlGuard
    {
        return (new UrlGuard(['allowed_ports' => [80, 443], 'blocked_hosts' => ['localhost', 'metadata.google.internal', 'metadata']]))
            ->setResolver(fn () => $resolveTo);
    }

    public static function unsafeUrls(): array
    {
        return [
            'file scheme' => ['file:///etc/passwd'],
            'gopher scheme' => ['gopher://example.com/'],
            'javascript' => ['javascript:alert(1)'],
            'ftp' => ['ftp://example.com/file'],
            'credentials' => ['https://user:pass@example.com/'],
            'non standard port' => ['https://example.com:8080/'],
            'localhost' => ['http://localhost/admin'],
            'sub localhost' => ['http://foo.localhost/'],
            '.local' => ['http://printer.local/'],
            '.internal' => ['http://service.internal/'],
            'metadata host' => ['http://metadata.google.internal/computeMetadata/v1/'],
            'loopback' => ['http://127.0.0.1/'],
            'private 10' => ['http://10.0.0.5/'],
            'private 172.16' => ['http://172.16.3.4/'],
            'private 192.168' => ['http://192.168.1.1/'],
            'link-local metadata' => ['http://169.254.169.254/latest/meta-data/'],
            'cgnat' => ['http://100.64.1.1/'],
            'zero net' => ['http://0.0.0.0/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'ipv6 ula fc' => ['http://[fc00::1]/'],
            'ipv6 ula fd' => ['http://[fd12:3456::1]/'],
            'ipv6 link-local' => ['http://[fe80::1]/'],
            'ipv4 mapped ipv6' => ['http://[::ffff:127.0.0.1]/'],
            'decimal ip' => ['http://2130706433/'],
            'hex ip' => ['http://0x7f.1/'],
            'whitespace' => ["https://exa mple.com/"],
            'empty' => [''],
            'malformed' => ['https:///nohost'],
        ];
    }

    #[DataProvider('unsafeUrls')]
    public function test_rejects_unsafe_urls(string $url): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard()->validate($url);
    }

    public function test_rejects_hostname_resolving_to_private_ip(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard(['10.1.2.3'])->validate('https://evil-rebind.example.com/');
    }

    public function test_rejects_when_any_resolved_ip_is_private(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard(['93.184.216.34', '127.0.0.1'])->validate('https://mixed.example.com/');
    }

    public function test_rejects_unresolvable_host(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->guard([])->validate('https://nope.example.com/');
    }

    public function test_accepts_public_urls_and_returns_pinned_ip(): void
    {
        $result = $this->guard()->validate('https://www.example.com/product/123?x=1');
        $this->assertSame('www.example.com', $result['host']);
        $this->assertSame(443, $result['port']);
        $this->assertSame('93.184.216.34', $result['ip']);
        $this->assertTrue($this->guard()->isSafe('http://example.com/'));
        $this->assertTrue($this->guard()->isSafe('http://93.184.216.34/'));
    }

    public function test_public_ip_classification(): void
    {
        $g = $this->guard();
        $this->assertTrue($g->isPublicIp('8.8.8.8'));
        $this->assertTrue($g->isPublicIp('2606:4700:4700::1111'));
        $this->assertFalse($g->isPublicIp('224.0.0.1'));
        $this->assertFalse($g->isPublicIp('198.18.0.1'));
        $this->assertFalse($g->isPublicIp('::ffff:10.0.0.1'));
    }
}
