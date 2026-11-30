<?php

namespace App\Console\Commands;

use App\Domain\Devices\Enums\CommandStatus;
use App\Domain\Devices\Models\DeviceCommand;
use Carbon\Carbon;
use Illuminate\Console\Command;

class DetectTimedOutCommandsCommand extends Command
{
    protected $signature = 'iot:timeout-commands
                            {--timeout=120 : Seconds after dispatch before marking as timeout}
                            {--dry-run : Report without updating}';

    protected $description = 'Mark dispatched/acknowledged device commands as timed out if they exceed the timeout window.';

    public function handle(): int
    {
        $timeoutSeconds = (int) $this->option('timeout');
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = Carbon::now()->subSeconds($timeoutSeconds);

        $staleStatuses = [
            CommandStatus::Dispatched->value,
            CommandStatus::Acknowledged->value,
            CommandStatus::Executing->value,
        ];

        $query = DeviceCommand::whereIn('status', $staleStatuses)
            ->where('dispatched_at', '<', $cutoff);

        $count = $query->count();

        if ($count === 0) {
            $this->info('No stale commands found.');

            return self::SUCCESS;
        }

        $this->warn("Found {$count} stale command(s) dispatched before {$cutoff->toIso8601String()}.");

        if ($dryRun) {
            $query->get()->each(function (DeviceCommand $cmd) {
                $this->line("  [DRY-RUN] Would timeout: {$cmd->uuid} (status={$cmd->status->value}, dispatched={$cmd->dispatched_at})");
            });

            return self::SUCCESS;
        }

        $query->get()->each(function (DeviceCommand $cmd) {
            $cmd->update([
                'status'       => CommandStatus::Timeout,
                'timed_out_at' => now(),
                'error_message' => 'Command automatically timed out by scheduler.',
            ]);
            $this->line("  Timed out: {$cmd->uuid} (device={$cmd->agent_box_id})");
        });

        $this->info("Marked {$count} command(s) as timed out.");

        return self::SUCCESS;
    }
}
