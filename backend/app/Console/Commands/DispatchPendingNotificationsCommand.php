<?php

namespace App\Console\Commands;

use App\Domain\Notifications\Services\NotificationService;
use Illuminate\Console\Command;

class DispatchPendingNotificationsCommand extends Command
{
    protected $signature   = 'notifications:dispatch-pending';
    protected $description = 'Dispatch all pending notifications whose scheduled_at has passed.';

    public function handle(NotificationService $service): int
    {
        $count = $service->dispatchPending();
        $this->info("Dispatched {$count} notification(s).");

        return self::SUCCESS;
    }
}
