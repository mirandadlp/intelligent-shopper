<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MonitoringJob;
use App\Models\OfferReport;
use App\Models\PriceHistory;
use App\Models\Product;
use App\Models\ProviderLog;
use App\Models\Retailer;
use App\Models\RetailerOffer;
use App\Models\RetailerProduct;
use App\Models\User;
use App\Models\WishlistItem;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        try {
            DB::select('select 1');
            $dbOk = true;
        } catch (Throwable) {
            $dbOk = false;
        }

        $since30 = now()->subDays(29)->startOfDay();
        $usage = ProviderLog::where('created_at', '>=', $since30)
            ->selectRaw('provider_key, COUNT(*) as requests, SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failures, COALESCE(SUM(estimated_cost), 0) as cost')
            ->groupBy('provider_key')->get()->keyBy('provider_key');
        $today = ProviderLog::where('created_at', '>=', now()->startOfDay())
            ->selectRaw('provider_key, COUNT(*) as requests, SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failures, COALESCE(SUM(estimated_cost), 0) as cost')
            ->groupBy('provider_key')->get()->keyBy('provider_key');

        $providerUsage = $usage->keys()->merge($today->keys())->unique()->sort()->values()->map(fn ($key) => [
            'provider' => $key,
            'today_requests' => (int) ($today[$key]->requests ?? 0),
            'today_failures' => (int) ($today[$key]->failures ?? 0),
            'today_cost' => round((float) ($today[$key]->cost ?? 0), 4),
            'month_requests' => (int) ($usage[$key]->requests ?? 0),
            'month_failures' => (int) ($usage[$key]->failures ?? 0),
            'month_cost' => round((float) ($usage[$key]->cost ?? 0), 4),
        ]);

        $daily = ProviderLog::where('created_at', '>=', $since30)
            ->selectRaw('DATE(created_at) as day, provider_key, COUNT(*) as requests')
            ->groupBy('day', 'provider_key')->get()
            ->groupBy('provider_key')
            ->map(fn ($rows, $key) => [
                'label' => $key,
                'points' => $rows->map(fn ($r) => ['x' => (string) $r->day, 'y' => (int) $r->requests])->sortBy('x')->values(),
            ])->values();

        $lastScheduled = MonitoringJob::where('trigger', 'scheduled')->latest()->value('created_at');

        return Inertia::render('Admin/Dashboard', [
            'health' => [
                'database' => $dbOk,
                'queue_backlog' => DB::table('jobs')->count(),
                'failed_jobs' => DB::table('failed_jobs')->count(),
                'last_scheduled_run' => $lastScheduled?->toIso8601String(),
                'cache_driver' => config('cache.default'),
                'queue_driver' => config('queue.default'),
                'demo_mode' => (bool) config('providers.demo_data_enabled'),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
            ],
            'counts' => [
                'users' => User::count(),
                'products' => Product::count(),
                'active_items' => WishlistItem::where('status', 'active')->count(),
                'retailers' => Retailer::count(),
                'offers' => RetailerOffer::count(),
                'observations' => PriceHistory::count(),
                'open_reports' => OfferReport::where('status', 'open')->count(),
                'needs_review' => RetailerProduct::where('match_status', 'needs_review')->count(),
                'failing_products' => Product::where('consecutive_failures', '>', 0)->count(),
            ],
            'monitoring' => MonitoringJob::where('created_at', '>=', now()->subDay())
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'providerUsage' => $providerUsage,
            'dailyRequests' => $daily,
            'failingProducts' => Product::where('consecutive_failures', '>', 0)->orderByDesc('consecutive_failures')->limit(8)
                ->get(['id', 'name', 'consecutive_failures', 'monitoring_status', 'last_checked_at', 'next_check_at']),
        ]);
    }
}
