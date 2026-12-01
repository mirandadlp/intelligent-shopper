<?php

namespace Tests\Feature\Providers;

use App\Models\DataProvider;
use App\Models\ProviderLog;
use App\Services\Providers\Contracts\ProductDiscoveryProvider;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\Exceptions\RateLimitedException;
use App\Services\Providers\ProviderRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Concerns\FakePricingProvider;
use Tests\TestCase;

class ProviderRegistryTest extends TestCase
{
    use RefreshDatabase;

    protected function provider(string $key = 'demo'): FakePricingProvider
    {
        return new FakePricingProvider(fn () => null, $key);
    }

    public function test_call_logs_success_and_failure(): void
    {
        $registry = app(ProviderRegistry::class);
        $registry->sync();
        $p = $this->provider();

        $this->assertSame('ok', $registry->call($p, 'op', 'target', fn () => 'ok'));
        try {
            $registry->call($p, 'op', 'target', fn () => throw new \RuntimeException('bad thing'));
            $this->fail('expected exception');
        } catch (ProviderException $e) {
            $this->assertFalse($e->retryable);
        }

        $this->assertSame(1, ProviderLog::where('success', true)->count());
        $failure = ProviderLog::where('success', false)->first();
        $this->assertSame('bad thing', $failure->error);
        $this->assertNotNull(DataProvider::where('key', 'demo')->first()->last_failure_at);
    }

    public function test_connection_errors_are_retryable(): void
    {
        try {
            app(ProviderRegistry::class)->call($this->provider(), 'op', null, fn () => throw new ConnectionException('timed out'));
            $this->fail('expected exception');
        } catch (ProviderException $e) {
            $this->assertTrue($e->retryable);
            $this->assertStringContainsString('could not be reached', $e->getMessage());
        }
    }

    public function test_rate_limit_enforced(): void
    {
        config(['providers.providers.demo.requests_per_minute' => 2]);
        $registry = app(ProviderRegistry::class);
        $p = $this->provider();
        RateLimiter::clear('provider:demo');
        $registry->call($p, 'op', null, fn () => 1);
        $registry->call($p, 'op', null, fn () => 1);
        $this->expectException(RateLimitedException::class);
        $registry->call($p, 'op', null, fn () => 1);
    }

    public function test_daily_quota_enforced(): void
    {
        config(['providers.providers.serpapi.daily_quota' => 1, 'providers.providers.serpapi.requests_per_minute' => 100]);
        $registry = app(ProviderRegistry::class);
        $p = $this->provider('serpapi');
        $registry->call($p, 'op', null, fn () => 1);
        try {
            $registry->call($p, 'op', null, fn () => 1);
            $this->fail('expected quota exception');
        } catch (RateLimitedException $e) {
            $this->assertStringContainsString('daily quota', $e->getMessage());
            $this->assertGreaterThan(60, $e->retryAfterSeconds);
        }
    }

    public function test_sync_reports_configuration_status_and_disabled_records_are_skipped(): void
    {
        config(['providers.providers.ebay.enabled' => true, 'providers.providers.ebay.client_id' => null]);
        $registry = app(ProviderRegistry::class);
        $registry->sync();

        $this->assertSame('not_configured', DataProvider::where('key', 'ebay')->value('status'));
        $this->assertSame('disabled', DataProvider::where('key', 'serpapi')->value('status'));
        $this->assertSame('demo', DataProvider::where('key', 'demo')->value('status'));

        $keys = fn () => array_map(fn ($p) => $p->key(), $registry->implementing(ProductDiscoveryProvider::class));
        $this->assertContains('demo', $keys());
        $this->assertNotContains('ebay', $keys());

        DataProvider::where('key', 'demo')->update(['is_enabled' => false]);
        $registry->flushRecords();
        $this->assertNotContains('demo', $keys());
    }
}
