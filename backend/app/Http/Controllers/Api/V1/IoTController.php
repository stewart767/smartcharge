<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Devices\Actions\AcknowledgeDeviceCommandAction;
use App\Domain\Devices\Actions\IngestDeviceTelemetryAction;
use App\Domain\Devices\Actions\RecordDeviceHeartbeatAction;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceCommand;
use App\Domain\Devices\Models\DeviceEvent;
use App\Domain\Devices\Services\OfflineSyncService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IoTController extends Controller
{
    public function heartbeat(Request $request, RecordDeviceHeartbeatAction $action): JsonResponse
    {
        /** @var AgentBox $agentBox */
        $agentBox = $request->attributes->get('agent_box');

        $validated = $request->validate([
            'firmware_version' => ['nullable', 'string', 'max:40'],
            'charging_status' => ['nullable', 'in:idle,charging,fault,locked'],
            'battery_status' => ['nullable', 'string', 'max:40'],
        ]);

        $updated = $action->execute($agentBox, $validated);

        return response()->json([
            'status' => 'ok',
            'device_uuid' => $updated->uuid,
            'online_status' => $updated->online_status->value,
            'last_communication_at' => $updated->last_communication_at?->toIso8601String(),
        ]);
    }

    public function telemetry(Request $request, IngestDeviceTelemetryAction $action): JsonResponse
    {
        /** @var AgentBox $agentBox */
        $agentBox = $request->attributes->get('agent_box');

        $validated = $request->validate([
            'voltage' => ['required', 'numeric', 'min:0', 'max:1000'],
            'current' => ['required', 'numeric', 'min:0', 'max:500'],
            'power_kw' => ['required', 'numeric', 'min:0', 'max:500'],
            'energy_kwh' => ['required', 'numeric', 'min:0', 'max:10000'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'temperature_c' => ['nullable', 'numeric', 'min:-50', 'max:150'],
            'charging_status' => ['nullable', 'in:idle,charging,fault,locked'],
            'timestamp' => ['nullable', 'date'],
        ]);

        $telemetry = $action->execute($agentBox, $validated);

        return response()->json([
            'status' => 'recorded',
            'telemetry_id' => $telemetry->id,
            'energy_kwh' => $telemetry->energy_kwh,
        ], 201);
    }

    public function acknowledgeCommand(
        DeviceCommand $command,
        Request $request,
        AcknowledgeDeviceCommandAction $action,
    ): JsonResponse {
        /** @var AgentBox $agentBox */
        $agentBox = $request->attributes->get('agent_box');

        if ($command->agent_box_id !== $agentBox->id) {
            return response()->json(['message' => 'Command does not belong to this device.'], 403);
        }

        $validated = $request->validate([
            'success'          => ['required', 'boolean'],
            'new_state'        => ['nullable', 'string', 'in:acknowledged,executing,completed'],
            'response_payload' => ['nullable', 'array'],
            'error_message'    => ['nullable', 'string', 'max:500'],
        ]);

        if ($command->status->isTerminal()) {
            return response()->json([
                'command_uuid' => $command->uuid,
                'status'       => $command->status->value,
                'message'      => 'Command already in terminal state; acknowledgement ignored.',
            ]);
        }

        $updated = $action->execute(
            $command,
            (bool) $validated['success'],
            $validated['response_payload'] ?? [],
            $validated['error_message'] ?? null,
            $validated['new_state'] ?? 'acknowledged',
        );

        return response()->json([
            'command_uuid' => $updated->uuid,
            'status' => $updated->status->value,
        ]);
    }

    public function recordEvent(Request $request): JsonResponse
    {
        /** @var AgentBox $agentBox */
        $agentBox = $request->attributes->get('agent_box');

        $validated = $request->validate([
            'event_type' => ['required', 'string', 'max:50'],
            'severity' => ['required', 'in:info,warning,critical'],
            'message' => ['required', 'string', 'max:255'],
            'metadata' => ['nullable', 'array'],
        ]);

        $event = DeviceEvent::create([
            'agent_box_id' => $agentBox->id,
            'event_type' => $validated['event_type'],
            'severity' => $validated['severity'],
            'message' => $validated['message'],
            'metadata' => $validated['metadata'] ?? null,
        ]);

        return response()->json([
            'event_uuid' => $event->uuid,
        ], 201);
    }

    public function offlineSync(Request $request, OfflineSyncService $syncService): JsonResponse
    {
        /** @var AgentBox $agentBox */
        $agentBox = $request->attributes->get('agent_box');

        $validated = $request->validate([
            'events' => ['required', 'array', 'min:1', 'max:100'],
            'events.*.local_event_id' => ['required', 'string', 'max:120'],
            'events.*.event_type' => ['required', 'in:session_start,meter_snapshot,session_end'],
            'events.*.energy_kwh' => ['required', 'numeric'],
            'events.*.meter_start_kwh' => ['nullable', 'numeric'],
            'events.*.meter_end_kwh' => ['nullable', 'numeric'],
            'events.*.signature' => ['nullable', 'string', 'max:255'],
            'events.*.occurred_at' => ['required', 'date'],
        ]);

        $summary = $syncService->syncEvents($agentBox, $validated['events']);

        return response()->json($summary, 200);
    }
}
