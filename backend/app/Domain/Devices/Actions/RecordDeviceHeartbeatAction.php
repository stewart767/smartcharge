<?php

namespace App\Domain\Devices\Actions;

use App\Domain\Devices\Enums\ChargingStatus;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceEvent;

class RecordDeviceHeartbeatAction
{
    public function execute(AgentBox $agentBox, array $data = []): AgentBox
    {
        $wasOffline = $agentBox->online_status !== OnlineStatus::Online;

        $updates = [
            'online_status' => OnlineStatus::Online,
            'last_communication_at' => now(),
        ];

        if (! empty($data['firmware_version'])) {
            $updates['firmware_version'] = $data['firmware_version'];
        }

        if (! empty($data['charging_status'])) {
            $status = ChargingStatus::tryFrom((string) $data['charging_status']);
            if ($status) {
                $updates['charging_status'] = $status;
            }
        }

        if (isset($data['battery_status'])) {
            $updates['battery_status'] = (string) $data['battery_status'];
        }

        $agentBox->update($updates);

        if ($wasOffline) {
            DeviceEvent::create([
                'agent_box_id' => $agentBox->id,
                'event_type' => 'online_restored',
                'severity' => 'info',
                'message' => "Agent Box {$agentBox->serial_number} is back online.",
            ]);
        }

        return $agentBox->fresh();
    }
}
