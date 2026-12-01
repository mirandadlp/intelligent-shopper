<?php

namespace App\Jobs;

use App\Models\MonitoringJob;
use App\Models\Product;
use App\Services\Monitoring\ProductMonitor;
use App\Services\Providers\Exceptions\ProviderException;
use App\Services\Providers\Exceptions\RateLimitedException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks one product for every user who watches it. Unique per product so the same product is
 * never monitored twice concurrently; retried with exponential backoff on transient failures.
 */
class MonitorProductJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 180;

    public int $uniqueFor = 1800;

    public function __construct(public int $productId, public ?int $monitoringJobId = null)
    {
        $this->onQueue('monitoring');
    }

    public function uniqueId(): string
    {
        return 'product-'.$this->productId;
    }

    /** Exponential backoff: 1 min, 5 min, 25 min. */
    public function backoff(): array
    {
        return [60, 300, 1500];
    }

    public function handle(ProductMonitor $monitor): void
    {
        $product = Product::find($this->productId);
        if (! $product) {
            return;
        }
        $record = $this->monitoringJobId ? MonitoringJob::find($this->monitoringJobId) : null;

        try {
            $monitor->run($product, $record);
        } catch (RateLimitedException $e) {
            $this->release(max(30, min($e->retryAfterSeconds, 3600)));
        } catch (ProviderException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 1500);

                return;
            }
            Log::warning('Monitoring failed permanently', ['product' => $this->productId, 'error' => $e->getMessage()]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        if ($this->monitoringJobId) {
            MonitoringJob::whereKey($this->monitoringJobId)->update([
                'status' => 'failed',
                'error' => mb_substr((string) $exception?->getMessage(), 0, 2000),
                'finished_at' => now(),
            ]);
        }
        Product::whereKey($this->productId)->update(['monitoring_status' => 'error']);
    }
}
