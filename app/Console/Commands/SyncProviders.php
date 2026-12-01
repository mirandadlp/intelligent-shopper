<?php

namespace App\Console\Commands;

use App\Services\Providers\ProviderRegistry;
use Illuminate\Console\Command;

class SyncProviders extends Command
{
    protected $signature = 'providers:sync';

    protected $description = 'Register configured data providers and refresh their connection status';

    public function handle(ProviderRegistry $registry): int
    {
        $registry->sync();
        foreach ($registry->all() as $key => $provider) {
            $record = $registry->record($key);
            $this->line(sprintf('%-16s %-15s %s', $key, $record?->status, $record?->status_message));
        }

        return self::SUCCESS;
    }
}
