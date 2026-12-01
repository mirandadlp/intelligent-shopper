<?php

namespace App\Console\Commands;

use App\Models\MonitoringJob;
use App\Models\ProviderLog;
use Illuminate\Console\Command;

class PruneMonitoringLogs extends Command
{
    protected $signature = 'monitoring:prune {--days=60}';

    protected $description = 'Delete old monitoring job records and provider logs (price history is never pruned)';

    public function handle(): int
    {
        $cutoff = now()->subDays((int) $this->option('days'));
        $jobs = MonitoringJob::where('created_at', '<', $cutoff)->delete();
        $logs = ProviderLog::where('created_at', '<', $cutoff)->delete();
        $this->info("Pruned {$jobs} job record(s) and {$logs} provider log(s).");

        return self::SUCCESS;
    }
}
