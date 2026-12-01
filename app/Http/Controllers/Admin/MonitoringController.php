<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MonitoringJob;
use App\Models\Product;
use App\Services\Monitoring\MonitoringScheduler;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MonitoringController extends Controller
{
    public function index(Request $request): Response
    {
        $jobs = MonitoringJob::with('product:id,name')
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest()
            ->paginate(25)->withQueryString()
            ->through(fn (MonitoringJob $j) => [
                'id' => $j->id, 'product_id' => $j->product_id, 'product' => $j->product?->name, 'trigger' => $j->trigger,
                'status' => $j->status, 'attempts' => $j->attempts, 'offers_checked' => $j->offers_checked,
                'offers_updated' => $j->offers_updated, 'observations_recorded' => $j->observations_recorded,
                'notifications_created' => $j->notifications_created, 'error' => $j->error,
                'created_at' => $j->created_at?->toIso8601String(), 'started_at' => $j->started_at?->toIso8601String(),
                'finished_at' => $j->finished_at?->toIso8601String(),
                'duration_s' => ($j->started_at && $j->finished_at) ? $j->started_at->diffInSeconds($j->finished_at) : null,
            ]);

        $failed = DB::table('failed_jobs')->orderByDesc('failed_at')->limit(50)->get()->map(fn ($f) => [
            'uuid' => $f->uuid,
            'queue' => $f->queue,
            'job' => data_get(json_decode($f->payload, true), 'displayName'),
            'exception' => Str::limit(strtok((string) $f->exception, "\n"), 300),
            'failed_at' => $f->failed_at,
        ]);

        return Inertia::render('Admin/Monitoring', [
            'jobs' => $jobs,
            'failed' => $failed,
            'filters' => $request->only('status'),
            'summary' => [
                'due' => Product::whereNotNull('next_check_at')->where('next_check_at', '<=', now())->count(),
                'overdue' => Product::whereNotNull('next_check_at')->where('next_check_at', '<=', now()->subHour())->count(),
                'in_error' => Product::where('monitoring_status', 'error')->count(),
                'running' => MonitoringJob::where('status', 'running')->count(),
                'queued' => MonitoringJob::where('status', 'queued')->count(),
                'queue_backlog' => DB::table('jobs')->count(),
            ],
            'errorProducts' => Product::where('monitoring_status', 'error')->orderByDesc('consecutive_failures')->limit(10)
                ->get(['id', 'name', 'consecutive_failures', 'last_checked_at', 'next_check_at']),
        ]);
    }

    public function run(Product $product, MonitoringScheduler $scheduler): RedirectResponse
    {
        $job = $scheduler->dispatch($product, 'manual');

        return back()->with($job ? 'success' : 'info', $job ? "Monitoring queued for {$product->name}." : 'A check is already queued or running for this product.');
    }

    public function retryFailed(string $uuid): RedirectResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return back()->with('success', 'Job pushed back onto the queue.');
    }

    public function forgetFailed(string $uuid): RedirectResponse
    {
        abort_unless(DB::table('failed_jobs')->where('uuid', $uuid)->exists(), 404);
        Artisan::call('queue:forget', ['id' => $uuid]);

        return back()->with('success', 'Failed job removed.');
    }
}
