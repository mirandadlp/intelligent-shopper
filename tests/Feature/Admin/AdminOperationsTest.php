<?php

namespace Tests\Feature\Admin;

use App\Models\DataProvider;
use App\Models\MonitoringJob;
use App\Models\Product;
use App\Models\ProviderLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminOperationsTest extends AdminTestCase
{
    public function test_dashboard_reports_health_counts_and_provider_usage(): void
    {
        ProviderLog::create(['provider_key' => 'serpapi', 'operation' => 'search', 'success' => true, 'estimated_cost' => 0.015]);
        ProviderLog::create(['provider_key' => 'serpapi', 'operation' => 'search', 'success' => false, 'estimated_cost' => 0.015, 'error' => 'HTTP 500']);
        $product = Product::factory()->create(['consecutive_failures' => 2]);
        MonitoringJob::create(['product_id' => $product->id, 'trigger' => 'scheduled', 'status' => 'failed']);

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('health.database', true)
                ->where('counts.failing_products', 1)
                ->where('monitoring.failed', 1)
                ->where('providerUsage.0.provider', 'serpapi')
                ->where('providerUsage.0.today_requests', 2)
                ->where('providerUsage.0.today_failures', 1)
                ->where('providerUsage.0.today_cost', 0.03)
                ->has('failingProducts', 1)
                ->whereNot('health.last_scheduled_run', null));
    }

    public function test_providers_page_never_exposes_credentials(): void
    {
        config(['providers.providers.serpapi.api_key' => 'super-secret-key-123', 'providers.providers.ebay.client_secret' => 'ebay-secret-456']);

        $response = $this->actingAs($this->admin)->get(route('admin.providers.index'))->assertOk();

        $this->assertGreaterThan(0, DataProvider::count(), 'Providers are synced on first visit.');
        $this->assertStringNotContainsString('super-secret-key-123', $response->getContent());
        $this->assertStringNotContainsString('ebay-secret-456', $response->getContent());
    }

    public function test_admin_can_toggle_and_tune_a_provider(): void
    {
        $provider = DataProvider::create(['key' => 'demo', 'name' => 'Demo', 'capabilities' => ['discovery'], 'is_enabled' => true]);

        $this->actingAs($this->admin)->patch(route('admin.providers.update', $provider), ['is_enabled' => false])->assertSessionHas('success');
        $this->assertFalse($provider->fresh()->is_enabled);

        $this->actingAs($this->admin)->patch(route('admin.providers.update', $provider), [
            'requests_per_minute' => 12, 'daily_quota' => 300, 'cost_per_request' => 0.01, 'priority' => 5,
        ]);
        $provider->refresh();
        $this->assertSame(12, $provider->requests_per_minute);
        $this->assertSame(300, $provider->daily_quota);
        $this->assertSame(5, $provider->priority);

        $this->actingAs($this->admin)->patch(route('admin.providers.update', $provider), ['requests_per_minute' => 0])
            ->assertSessionHasErrors('requests_per_minute');
    }

    public function test_provider_sync_registers_configured_providers(): void
    {
        $this->actingAs($this->admin)->post(route('admin.providers.sync'))->assertSessionHas('success');
        $this->assertTrue(DataProvider::where('key', 'structured_data')->exists());
        $this->assertTrue(DataProvider::where('key', 'ebay')->exists());
    }

    public function test_monitoring_page_lists_jobs_and_failed_queue_jobs_can_be_forgotten(): void
    {
        $product = Product::factory()->create(['monitoring_status' => 'error', 'consecutive_failures' => 3]);
        MonitoringJob::create(['product_id' => $product->id, 'status' => 'failed', 'error' => 'Timeout']);
        MonitoringJob::create(['product_id' => $product->id, 'status' => 'succeeded']);
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => 'monitoring',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\MonitorProductJob']), 'exception' => "RuntimeException: boom\n#0 trace", 'failed_at' => now()]);

        $this->actingAs($this->admin)->get(route('admin.monitoring.index', ['status' => 'failed']))
            ->assertInertia(fn ($page) => $page
                ->has('jobs.data', 1)
                ->where('jobs.data.0.error', 'Timeout')
                ->has('failed', 1)
                ->where('failed.0.exception', 'RuntimeException: boom')
                ->where('summary.in_error', 1));

        $this->actingAs($this->admin)->delete(route('admin.monitoring.forget-failed', $uuid))->assertSessionHas('success');
        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
        $this->actingAs($this->admin)->post(route('admin.monitoring.retry-failed', $uuid))->assertNotFound();
    }
}
