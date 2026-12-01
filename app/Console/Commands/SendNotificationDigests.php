<?php

namespace App\Console\Commands;

use App\Services\Notifications\NotificationDispatcher;
use Illuminate\Console\Command;

class SendNotificationDigests extends Command
{
    protected $signature = 'notifications:digests {mode=daily_digest : daily_digest|weekly_digest|immediate}';

    protected $description = 'Email pending notification digests (immediate mode flushes alerts held during quiet hours)';

    public function handle(NotificationDispatcher $dispatcher): int
    {
        $sent = $dispatcher->sendDigests($this->argument('mode'));
        $this->info("Sent {$sent} digest(s).");

        return self::SUCCESS;
    }
}
