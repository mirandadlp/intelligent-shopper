<?php

namespace App\Console\Commands;

use App\Services\Monitoring\MonitoringScheduler;
use Illuminate\Console\Command;

class DispatchDueMonitoring extends Command
{
    protected $signature = 'monitoring:dispatch {--limit=200 : Maximum products to queue in one run}';

    protected $description = 'Queue monitoring jobs for products whose next check is due';

    public function handle(MonitoringScheduler $scheduler): int
    {
        $count = $scheduler->dispatchDue((int) $this->option('limit'));
        $this->info("Queued {$count} product check(s).");

        return self::SUCCESS;
    }
}
