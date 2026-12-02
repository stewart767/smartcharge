<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Incidents\Models\Incident;
use App\Domain\Incidents\Services\IncidentService;
use App\Domain\Stations\Models\ChargingPort;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IncidentController extends Controller
{
    public function __construct(
        private readonly IncidentService $incidentService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $incidents = Incident::with(['station', 'chargingPort'])
            ->where('reporter_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $incidents->map(fn (Incident $i) => [
                'uuid' => $i->uuid,
                'reference' => $i->reference,
                'category' => $i->category,
                'priority' => $i->priority,
                'status' => $i->status,
                'description' => $i->description,
                'station_name' => $i->station?->name,
                'port_label' => $i->chargingPort?->label,
                'response_deadline_at' => $i->response_deadline_at?->toIso8601String(),
                'resolved_at' => $i->resolved_at?->toIso8601String(),
                'resolution_notes' => $i->resolution_notes,
                'created_at' => $i->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:charger_not_working,station_inaccessible,payment_problem,charging_interrupted,incorrect_billing,battery_problem,safety_concern,other'],
            'priority' => ['nullable', 'in:low,medium,high,critical'],
            'description' => ['required', 'string', 'max:2000'],
            'station_uuid' => ['nullable', 'uuid'],
            'charging_port_uuid' => ['nullable', 'uuid'],
            'charging_session_uuid' => ['nullable', 'uuid'],
        ]);

        $stationId = ! empty($validated['station_uuid'])
            ? AgentStation::where('uuid', $validated['station_uuid'])->value('id')
            : null;
        $portId = ! empty($validated['charging_port_uuid'])
            ? ChargingPort::where('uuid', $validated['charging_port_uuid'])->value('id')
            : null;
        $sessionId = ! empty($validated['charging_session_uuid'])
            ? ChargingSession::where('uuid', $validated['charging_session_uuid'])->value('id')
            : null;

        $incident = $this->incidentService->report($request->user(), [
            'category' => $validated['category'],
            'priority' => $validated['priority'] ?? null,
            'description' => $validated['description'],
            'station_id' => $stationId,
            'charging_port_id' => $portId,
            'charging_session_id' => $sessionId,
        ]);

        return response()->json([
            'uuid' => $incident->uuid,
            'reference' => $incident->reference,
            'category' => $incident->category,
            'priority' => $incident->priority,
            'status' => $incident->status,
            'response_deadline_at' => $incident->response_deadline_at?->toIso8601String(),
        ], 201);
    }
}
