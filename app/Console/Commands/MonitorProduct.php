<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\Monitoring\ProductMonitor;
use Illuminate\Console\Command;

class MonitorProduct extends Command
{
    protected $signature = 'monitoring:run {product : Product ID} ';

    protected $description = 'Run a monitoring pass for one product synchronously (debugging)';

    public function handle(ProductMonitor $monitor): int
    {
        $product = Product::findOrFail($this->argument('product'));
        $job = $monitor->run($product);
        $this->table(['status', 'checked', 'updated', 'observations', 'notifications', 'error'],
            [[$job->status, $job->offers_checked, $job->offers_updated, $job->observations_recorded, $job->notifications_created, $job->error]]);

        return self::SUCCESS;
    }
}
