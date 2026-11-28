<?php

namespace App\Console\Commands;

use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceEvent;
use Illuminate\Console\Command;

class DetectOfflineDevicesCommand extends Command
{
    protected $signature = 'devices:detect-offline';

    protected $description = 'Mark Agent Boxes as offline when heartbeat timeout is exceeded';

    public function handle(): int
    {
        $timeoutSeconds = (int) config('iot.heartbeat_timeout_seconds', 180);
        $cutoff = now()->subSeconds($timeoutSeconds);

        $staleDevices = AgentBox::where('online_status', OnlineStatus::Online)
            ->where(function ($query) use ($cutoff): void {
                $query->whereNull('last_communication_at')
                    ->orWhere('last_communication_at', '<', $cutoff);
            })
            ->get();

        foreach ($staleDevices as $device) {
            $device->update(['online_status' => OnlineStatus::Offline]);

            DeviceEvent::create([
                'agent_box_id' => $device->id,
                'event_type' => 'offline_detected',
                'severity' => 'warning',
                'message' => "Agent Box {$device->serial_number} missed heartbeat beyond {$timeoutSeconds}s.",
            ]);
        }

        $this->info("Marked {$staleDevices->count()} device(s) offline.");

        return self::SUCCESS;
    }
}
