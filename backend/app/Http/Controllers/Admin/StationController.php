<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Compliance\Services\EwuraComplianceService;
use App\Domain\Stations\Models\ChargingPort;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StationController extends Controller
{
    public function index(EwuraComplianceService $complianceService): Response
    {
        $stations = AgentStation::with(['agent', 'chargingPorts'])
            ->latest()
            ->paginate(20)
            ->through(function (AgentStation $station) use ($complianceService) {
                $readiness = $complianceService->evaluateStationReadiness($station);

                return [
                    'uuid' => $station->uuid,
                    'code' => $station->code,
                    'name' => $station->name,
                    'region' => $station->region,
                    'district' => $station->district,
                    'agent_name' => $station->agent?->business_name,
                    'station_category' => $station->station_category,
                    'operational_status' => $station->operational_status,
                    'compliance_status' => $station->compliance_status?->value,
                    'safety_status' => $station->safety_status,
                    'ports_count' => $station->chargingPorts->count(),
                    'supports_battery_swap' => $station->supports_battery_swap,
                    'can_approve' => $readiness['can_approve'],
                    'blocking_issues' => $readiness['blocking_issues'],
                ];
            });

        return Inertia::render('Admin/Stations/Index', [
            'stations' => $stations,
            'agents' => Agent::select('id', 'business_name', 'agent_code')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'agent_id' => ['required', 'exists:agents,id'],
            'name' => ['required', 'string', 'max:150'],
            'region' => ['required', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'station_category' => ['required', 'in:public_charging,battery_swap,hybrid,private_fleet'],
            'max_power_kw' => ['nullable', 'numeric', 'min:1'],
            'supports_battery_swap' => ['boolean'],
        ]);

        AgentStation::create([
            ...$validated,
            'is_public' => $validated['station_category'] !== 'private_fleet',
            'compliance_status' => 'draft',
            'operational_status' => 'operational',
            'safety_status' => 'safe',
        ]);

        return back()->with('success', 'Charging station registered in draft compliance state.');
    }

    public function approveCompliance(
        Request $request,
        AgentStation $station,
        EwuraComplianceService $complianceService,
    ): RedirectResponse {
        $complianceService->approveStation($station, $request->user(), $request->string('notes')->toString() ?: null);

        return back()->with('success', "Station {$station->name} approved for EWURA regulated operations.");
    }

    public function addPort(Request $request, AgentStation $station): RedirectResponse
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'connector_type' => ['required', 'in:Type2,CCS2,CHAdeMO,GB_T,Standard_AC,Swap_Bay'],
            'charging_level' => ['required', 'in:AC_Level1,AC_Level2,DC_Fast'],
            'rated_power_kw' => ['required', 'numeric', 'min:1', 'max:500'],
        ]);

        ChargingPort::create([
            'station_id' => $station->id,
            ...$validated,
            'status' => 'available',
            'safety_status' => 'safe',
        ]);

        return back()->with('success', 'Charging port added to station.');
    }
}
