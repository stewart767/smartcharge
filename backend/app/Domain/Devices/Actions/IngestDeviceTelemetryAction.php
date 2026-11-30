<?php

namespace App\Domain\Devices\Actions;

use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceTelemetry;
use App\Infrastructure\IoT\IoTAdapterManager;
use Illuminate\Support\Facades\DB;

class IngestDeviceTelemetryAction
{
    public function __construct(
        private readonly IoTAdapterManager $adapterManager,
    ) {}

    public function execute(AgentBox $agentBox, array $payload): DeviceTelemetry
    {
        $adapter = $this->adapterManager->resolveFor($agentBox);
        $normalized = $adapter->parseTelemetry($agentBox, $payload);

        // Validate for stale readings and out-of-range values before persisting
        $normalized->validate();

        return DB::transaction(function () use ($agentBox, $normalized): DeviceTelemetry {
            $telemetry = DeviceTelemetry::create([
                'agent_box_id' => $agentBox->id,
                'voltage' => $normalized->voltage,
                'current' => $normalized->current,
                'power_kw' => $normalized->powerKw,
                'energy_kwh' => $normalized->energyKwh,
                'duration_seconds' => $normalized->durationSeconds,
                'temperature_c' => $normalized->temperatureC,
                'charging_status' => $normalized->chargingStatus->value,
                'raw_payload' => $normalized->rawPayload,
                'recorded_at' => $normalized->recordedAt,
            ]);

            $agentBox->update([
                'online_status' => OnlineStatus::Online,
                'charging_status' => $normalized->chargingStatus,
                'last_communication_at' => now(),
            ]);

            return $telemetry;
        });
    }
}
