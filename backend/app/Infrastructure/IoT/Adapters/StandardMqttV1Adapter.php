<?php

namespace App\Infrastructure\IoT\Adapters;

use App\Domain\Devices\Enums\ChargingStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceCommand;
use App\Infrastructure\IoT\Contracts\DeviceAdapterInterface;
use App\Infrastructure\IoT\DTOs\NormalizedTelemetry;
use Carbon\CarbonImmutable;

class StandardMqttV1Adapter implements DeviceAdapterInterface
{
    public function protocolVersion(): string
    {
        return 'mqtt-v1';
    }

    public function parseTelemetry(AgentBox $device, array $payload): NormalizedTelemetry
    {
        $statusValue = (string) ($payload['charging_status'] ?? 'idle');
        $chargingStatus = ChargingStatus::tryFrom($statusValue) ?? ChargingStatus::Idle;

        $recordedAt = isset($payload['timestamp'])
            ? CarbonImmutable::parse($payload['timestamp'])
            : CarbonImmutable::now();

        return new NormalizedTelemetry(
            voltage: number_format((float) ($payload['voltage'] ?? 0), 2, '.', ''),
            current: number_format((float) ($payload['current'] ?? 0), 2, '.', ''),
            powerKw: number_format((float) ($payload['power_kw'] ?? 0), 4, '.', ''),
            energyKwh: number_format((float) ($payload['energy_kwh'] ?? 0), 4, '.', ''),
            durationSeconds: max(0, (int) ($payload['duration_seconds'] ?? 0)),
            temperatureC: isset($payload['temperature_c'])
                ? number_format((float) $payload['temperature_c'], 2, '.', '')
                : null,
            chargingStatus: $chargingStatus,
            recordedAt: $recordedAt,
            rawPayload: $payload,
        );
    }

    public function formatCommand(AgentBox $device, DeviceCommand $command): array
    {
        return [
            'command_id' => $command->uuid,
            'device_serial' => $device->serial_number,
            'command' => $command->command_type->value,
            'payload' => $command->payload ?? [],
            'issued_at' => now()->toIso8601String(),
        ];
    }
}
