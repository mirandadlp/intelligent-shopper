<?php

namespace App\Services\Monitoring;

use App\Jobs\MonitorProductJob;
use App\Models\MonitoringJob;
use App\Models\Product;

/** Finds products that are due for a check and dispatches one queued job per product. */
class MonitoringScheduler
{
    public function dispatchDue(int $limit = 200): int
    {
        $products = Product::query()
            ->whereNotNull('next_check_at')
            ->where('next_check_at', '<=', now())
            ->where('monitoring_status', '!=', 'running')
            ->whereHas('wishlistItems', fn ($q) => $q->where('status', 'active')->where('monitoring_frequency', '!=', 'manual'))
            ->orderBy('next_check_at')
            ->limit($limit)
            ->get();

        foreach ($products as $product) {
            $this->dispatch($product, 'scheduled');
        }

        return $products->count();
    }

    /** Queue a check unless one is already queued/running for this product (duplicate prevention). */
    public function dispatch(Product $product, string $trigger = 'manual'): ?MonitoringJob
    {
        $inFlight = MonitoringJob::where('product_id', $product->id)->whereIn('status', ['queued', 'running'])
            ->where('created_at', '>=', now()->subHour())->exists();
        if ($inFlight) {
            return null;
        }
        $job = MonitoringJob::create(['product_id' => $product->id, 'trigger' => $trigger, 'status' => 'queued']);
        MonitorProductJob::dispatch($product->id, $job->id);

        return $job;
    }
}
