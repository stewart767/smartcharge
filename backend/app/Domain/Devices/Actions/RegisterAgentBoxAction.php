<?php

namespace App\Domain\Devices\Actions;

use App\Domain\Devices\Enums\ChargingStatus;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceCredential;
use App\Domain\Devices\Models\DeviceEvent;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RegisterAgentBoxAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(array $data, ?User $actor = null): array
    {
        return DB::transaction(function () use ($data, $actor): array {
            $agentBox = AgentBox::create([
                'serial_number' => strtoupper(trim($data['serial_number'])),
                'hardware_model' => $data['hardware_model'] ?? 'SC-BOX-V1',
                'firmware_version' => $data['firmware_version'] ?? null,
                'protocol_version' => $data['protocol_version'] ?? 'mqtt-v1',
                'online_status' => OnlineStatus::Offline,
                'charging_status' => ChargingStatus::Idle,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'is_active' => true,
            ]);

            $deviceKey = 'dev_'.strtolower(Str::random(16));
            $plainSecret = Str::random(40);

            $credential = DeviceCredential::create([
                'agent_box_id' => $agentBox->id,
                'device_key' => $deviceKey,
                'secret_hash' => Hash::make($plainSecret),
                'mqtt_client_id' => 'sc_'.$agentBox->serial_number,
            ]);

            DeviceEvent::create([
                'agent_box_id' => $agentBox->id,
                'event_type' => 'registered',
                'severity' => 'info',
                'message' => "Agent Box {$agentBox->serial_number} provisioned.",
            ]);

            $this->auditLogger->log(
                event: 'device.registered',
                actor: $actor,
                auditable: $agentBox,
                newValues: [
                    'serial_number' => $agentBox->serial_number,
                    'hardware_model' => $agentBox->hardware_model,
                ],
            );

            return [
                'agent_box' => $agentBox,
                'credentials' => [
                    'device_key' => $credential->device_key,
                    'device_secret' => $plainSecret,
                    'mqtt_client_id' => $credential->mqtt_client_id,
                ],
            ];
        });
    }
}
