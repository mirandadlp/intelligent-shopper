<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\Security\BlockedByRobotsException;
use App\Services\Security\SafeHttpClient;
use App\Services\Security\UnsafeUrlException;
use App\Services\Security\UrlGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SafeHttpClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_redirect_to_private_address_is_blocked(): void
    {
        app(UrlGuard::class)->setResolver(fn ($h) => $h === 'shop.example.com' ? ['93.184.216.34'] : ['127.0.0.1']);
        Http::fake([
            'shop.example.com/robots.txt' => Http::response('', 404),
            'shop.example.com/p' => Http::response('', 302, ['Location' => 'http://127.0.0.1/admin']),
        ]);

        $this->expectException(UnsafeUrlException::class);
        app(SafeHttpClient::class)->get('https://shop.example.com/p');
    }

    public function test_follows_safe_relative_redirect(): void
    {
        $this->fakePublicDns();
        Http::fake([
            'shop.example.com/robots.txt' => Http::response('', 404),
            'shop.example.com/old' => Http::response('', 301, ['Location' => '/new']),
            'shop.example.com/new' => Http::response('ok', 200),
        ]);

        $this->assertSame('ok', app(SafeHttpClient::class)->get('https://shop.example.com/old')->body());
    }

    public function test_robots_disallow_is_honored(): void
    {
        $this->fakePublicDns();
        Http::fake([
            'shop.example.com/robots.txt' => Http::response("User-agent: *\nDisallow: /private", 200),
            'shop.example.com/*' => Http::response('nope', 200),
        ]);

        $this->expectException(BlockedByRobotsException::class);
        app(SafeHttpClient::class)->get('https://shop.example.com/private/item');
    }

    public function test_too_many_redirects(): void
    {
        $this->fakePublicDns();
        Http::fake([
            'shop.example.com/robots.txt' => Http::response('', 404),
            'shop.example.com/loop' => Http::response('', 302, ['Location' => '/loop']),
        ]);

        $this->expectException(UnsafeUrlException::class);
        app(SafeHttpClient::class)->get('https://shop.example.com/loop');
    }

    public function test_lookup_url_endpoint_rejects_private_urls(): void
    {
        $user = User::factory()->create();
        app(UrlGuard::class)->setResolver(fn () => ['10.0.0.8']);

        $this->actingAs($user)->postJson('/lookup/url', ['url' => 'http://intranet.example.com/x'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'This URL cannot be used: The URL resolves to a private or reserved network address.']);
        $this->actingAs($user)->postJson('/lookup/url', ['url' => 'http://169.254.169.254/latest/meta-data'])->assertStatus(422);
        $this->actingAs($user)->postJson('/lookup/url', ['url' => 'file:///etc/passwd'])->assertStatus(422);
        Http::assertNothingSent();
    }
}
