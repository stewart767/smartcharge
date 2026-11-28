<?php

namespace App\Domain\Devices\Actions;

use App\Domain\Devices\Enums\CommandStatus;
use App\Domain\Devices\Enums\CommandType;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceCommand;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use App\Infrastructure\IoT\IoTAdapterManager;
use App\Infrastructure\IoT\MQTT\MqttTopicRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispatchDeviceCommandAction
{
    public function __construct(
        private readonly IoTAdapterManager $adapterManager,
        private readonly MqttTopicRegistry $topicRegistry,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(
        AgentBox $agentBox,
        CommandType $commandType,
        array $payload = [],
        ?User $actor = null,
        bool $paymentConfirmed = false,
    ): array {
        if (! $agentBox->is_active) {
            throw ValidationException::withMessages([
                'device' => 'Agent Box is deactivated.',
            ]);
        }

        if ($commandType->requiresPaymentAuthorization()) {
            if (! $paymentConfirmed) {
                throw ValidationException::withMessages([
                    'payment' => 'Charging command blocked: confirmed payment authorization is required.',
                ]);
            }

            if (! $agentBox->agent || ! $agentBox->agent->canOperateDevices()) {
                throw ValidationException::withMessages([
                    'agent' => 'Charging command blocked: assigned agent is not approved/active.',
                ]);
            }

            if ($agentBox->online_status === OnlineStatus::Maintenance) {
                throw ValidationException::withMessages([
                    'device' => 'Charging command blocked: device is in maintenance mode.',
                ]);
            }
        }

        return DB::transaction(function () use ($agentBox, $commandType, $payload, $actor): array {
            $command = DeviceCommand::create([
                'agent_box_id' => $agentBox->id,
                'command_type' => $commandType,
                'payload' => $payload,
                'status' => CommandStatus::Dispatched,
                'issued_by' => $actor?->id,
                'dispatched_at' => now(),
            ]);

            $adapter = $this->adapterManager->resolveFor($agentBox);
            $formatted = $adapter->formatCommand($agentBox, $command);
            $topic = $this->topicRegistry->topicFor($agentBox, 'commands');

            $this->auditLogger->log(
                event: 'device.command_dispatched',
                actor: $actor,
                auditable: $command,
                newValues: [
                    'agent_box_uuid' => $agentBox->uuid,
                    'command_type' => $commandType->value,
                    'topic' => $topic,
                ],
            );

            return [
                'command' => $command,
                'mqtt_topic' => $topic,
                'mqtt_payload' => $formatted,
            ];
        });
    }
}
