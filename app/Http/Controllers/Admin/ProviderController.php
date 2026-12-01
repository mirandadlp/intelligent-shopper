<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataProvider;
use App\Models\ProviderLog;
use App\Services\Providers\ProviderRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProviderController extends Controller
{
    public function index(ProviderRegistry $registry): Response
    {
        if (DataProvider::count() === 0) {
            $registry->sync();
        }
        $today = ProviderLog::where('created_at', '>=', now()->startOfDay())
            ->selectRaw('provider_key, COUNT(*) as requests, SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failures, COALESCE(SUM(estimated_cost),0) as cost')
            ->groupBy('provider_key')->get()->keyBy('provider_key');

        $providers = DataProvider::orderBy('priority')->get()->map(function (DataProvider $p) use ($registry, $today) {
            $adapter = $registry->get($p->key);

            return [
                'id' => $p->id, 'key' => $p->key, 'name' => $p->name, 'capabilities' => $p->capabilities ?? [],
                'is_enabled' => $p->is_enabled, 'status' => $p->status, 'status_message' => $p->status_message,
                'requests_per_minute' => $p->requests_per_minute, 'daily_quota' => $p->daily_quota,
                'cost_per_request' => (float) $p->cost_per_request, 'priority' => $p->priority,
                'last_success_at' => $p->last_success_at?->toIso8601String(), 'last_failure_at' => $p->last_failure_at?->toIso8601String(),
                'env_enabled' => (bool) config("providers.providers.{$p->key}.enabled", false),
                'configured' => $adapter?->isConfigured() ?? false,
                'hint' => $adapter?->configurationHint() ?: null,
                'is_demo' => $adapter?->isDemo() ?? false,
                'usage_today' => (int) ($today[$p->key]->requests ?? 0),
                'failures_today' => (int) ($today[$p->key]->failures ?? 0),
                'cost_today' => round((float) ($today[$p->key]->cost ?? 0), 4),
            ];
        });

        return Inertia::render('Admin/Providers', [
            'providers' => $providers,
            'recentErrors' => ProviderLog::where('success', false)->latest('created_at')->limit(15)
                ->get(['id', 'provider_key', 'operation', 'target', 'http_status', 'error', 'created_at']),
        ]);
    }

    public function update(Request $request, DataProvider $provider, ProviderRegistry $registry): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => ['sometimes', 'boolean'],
            'requests_per_minute' => ['sometimes', 'integer', 'min:1', 'max:10000'],
            'daily_quota' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
            'cost_per_request' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'priority' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ]);
        $provider->update($data);
        $registry->flushRecords();

        return back()->with('success', "{$provider->name} updated.");
    }

    public function sync(ProviderRegistry $registry): RedirectResponse
    {
        $registry->sync();

        return back()->with('success', 'Provider connection status refreshed.');
    }
}
