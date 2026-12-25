<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authorized Partner & External System Integration API.
 * Strictly scope-gated via `api.client:<scope>` middleware (`agents:read`, `clients:read`, `stations:read`, `sessions:read`).
 * Never exposes passwords, tokens, OTP hashes, or device credentials.
 */
class PartnerIntegrationController extends Controller
{
    public function agents(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'region' => ['nullable', 'string', 'max:80'],
            'q' => ['nullable', 'string', 'max:120'],
            'updated_since' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 25);

        $query = Agent::with(['user:id,name,phone,email,status,phone_verified_at'])
            ->withCount(['stations', 'agentBoxes']);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (! empty($validated['region'])) {
            $query->where('region', $validated['region']);
        }
        if (! empty($validated['updated_since'])) {
            $query->where('updated_at', '>=', $validated['updated_since']);
        }
        if (! empty($validated['q'])) {
            $term = '%'.$validated['q'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('business_name', 'like', $term)
                    ->orWhere('agent_code', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('phone', 'like', $term));
            });
        }

        $agents = $query->latest()->paginate($perPage);

        return response()->json([
            'data' => $agents->map(fn (Agent $a) => $this->formatAgentSummary($a))->values(),
            'meta' => [
                'current_page' => $agents->currentPage(),
                'last_page' => $agents->lastPage(),
                'per_page' => $agents->perPage(),
                'total' => $agents->total(),
            ],
        ]);
    }

    public function showAgent(Agent $agent): JsonResponse
    {
        $agent->load([
            'user:id,name,phone,email,status,phone_verified_at',
            'stations:id,uuid,agent_id,code,name,region,district,address,operational_status,compliance_status,safety_status,is_active',
            'agentBoxes:id,uuid,agent_id,serial_number,hardware_model,online_status,charging_status,is_active',
            'wallet:id,agent_id,currency,available_balance,escrow_balance,total_earned,total_withdrawn',
        ]);

        $summary = $this->formatAgentSummary($agent);
        $summary['stations'] = $agent->stations->map(fn (AgentStation $s) => [
            'uuid' => $s->uuid,
            'code' => $s->code,
            'name' => $s->name,
            'region' => $s->region,
            'district' => $s->district,
            'address' => $s->address,
            'operational_status' => $s->operational_status,
            'compliance_status' => $s->compliance_status?->value,
            'safety_status' => $s->safety_status,
            'is_active' => $s->is_active,
        ])->values()->all();

        $summary['devices'] = $agent->agentBoxes->map(fn ($d) => [
            'uuid' => $d->uuid,
            'serial_number' => $d->serial_number,
            'hardware_model' => $d->hardware_model,
            'online_status' => $d->online_status->value,
            'charging_status' => $d->charging_status->value,
            'is_active' => $d->is_active,
        ])->values()->all();

        $summary['wallet'] = $agent->wallet ? [
            'currency' => $agent->wallet->currency,
            'available_balance' => $agent->wallet->available_balance,
            'escrow_balance' => $agent->wallet->escrow_balance,
            'total_earned' => $agent->wallet->total_earned,
            'total_withdrawn' => $agent->wallet->total_withdrawn,
        ] : null;

        return response()->json(['data' => $summary]);
    }

    public function clients(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'q' => ['nullable', 'string', 'max:120'],
            'updated_since' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 25);

        $query = Customer::with(['user:id,name,phone,email,status,phone_verified_at'])
            ->withCount(['vehicles', 'chargingSessions']);

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }
        if (! empty($validated['updated_since'])) {
            $query->where('updated_at', '>=', $validated['updated_since']);
        }
        if (! empty($validated['q'])) {
            $term = '%'.$validated['q'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('customer_code', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)
                        ->orWhere('phone', 'like', $term)
                        ->orWhere('email', 'like', $term));
            });
        }

        $clients = $query->latest()->paginate($perPage);

        return response()->json([
            'data' => $clients->map(fn (Customer $c) => $this->formatClientSummary($c))->values(),
            'meta' => [
                'current_page' => $clients->currentPage(),
                'last_page' => $clients->lastPage(),
                'per_page' => $clients->perPage(),
                'total' => $clients->total(),
            ],
        ]);
    }

    public function showClient(Customer $customer): JsonResponse
    {
        $customer->load([
            'user:id,name,phone,email,status,phone_verified_at',
            'vehicles:id,uuid,customer_id,vehicle_type,make,model,plate_number,battery_capacity_kwh,is_primary',
        ])->loadCount(['vehicles', 'chargingSessions']);

        $recentSessions = ChargingSession::where('customer_id', $customer->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (ChargingSession $s) => [
                'uuid' => $s->uuid,
                'reference' => $s->reference,
                'service_tier' => $s->service_tier,
                'actual_energy_kwh' => $s->actual_energy_kwh,
                'quoted_amount_tzs' => $s->quoted_amount_tzs,
                'status' => $s->status,
                'started_at' => $s->started_at?->toIso8601String(),
                'ended_at' => $s->ended_at?->toIso8601String(),
            ]);

        $summary = $this->formatClientSummary($customer);
        $summary['vehicles'] = $customer->vehicles->map(fn ($v) => [
            'uuid' => $v->uuid,
            'vehicle_type' => $v->vehicle_type,
            'make' => $v->make,
            'model' => $v->model,
            'plate_number' => $v->plate_number,
            'battery_capacity_kwh' => $v->battery_capacity_kwh,
            'is_primary' => $v->is_primary,
        ])->values()->all();
        $summary['recent_sessions'] = $recentSessions->values()->all();

        return response()->json(['data' => $summary]);
    }

    public function stations(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $stations = AgentStation::with('agent:id,uuid,agent_code,business_name')
            ->withCount('chargingPorts')
            ->when($request->filled('region'), fn ($q) => $q->where('region', $request->string('region')))
            ->when($request->filled('compliance_status'), fn ($q) => $q->where('compliance_status', $request->string('compliance_status')))
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $stations->map(fn (AgentStation $s) => [
                'uuid' => $s->uuid,
                'code' => $s->code,
                'name' => $s->name,
                'region' => $s->region,
                'district' => $s->district,
                'address' => $s->address,
                'latitude' => $s->latitude !== null ? (float) $s->latitude : null,
                'longitude' => $s->longitude !== null ? (float) $s->longitude : null,
                'agent_code' => $s->agent?->agent_code,
                'agent_business_name' => $s->agent?->business_name,
                'operational_status' => $s->operational_status,
                'compliance_status' => $s->compliance_status?->value,
                'safety_status' => $s->safety_status,
                'ports_count' => $s->charging_ports_count,
                'updated_at' => $s->updated_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $stations->currentPage(),
                'last_page' => $stations->lastPage(),
                'per_page' => $stations->perPage(),
                'total' => $stations->total(),
            ],
        ]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $sessions = ChargingSession::with(['customer:id,uuid,customer_code', 'agent:id,uuid,agent_code'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('updated_since'), fn ($q) => $q->where('updated_at', '>=', $request->string('updated_since')))
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $sessions->map(fn (ChargingSession $s) => [
                'uuid' => $s->uuid,
                'reference' => $s->reference,
                'customer_code' => $s->customer?->customer_code,
                'agent_code' => $s->agent?->agent_code,
                'service_tier' => $s->service_tier,
                'target_kwh' => $s->target_kwh,
                'actual_energy_kwh' => $s->actual_energy_kwh,
                'quoted_amount_tzs' => $s->quoted_amount_tzs,
                'status' => $s->status,
                'started_at' => $s->started_at?->toIso8601String(),
                'ended_at' => $s->ended_at?->toIso8601String(),
                'created_at' => $s->created_at?->toIso8601String(),
            ])->values(),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page' => $sessions->lastPage(),
                'per_page' => $sessions->perPage(),
                'total' => $sessions->total(),
            ],
        ]);
    }

    private function formatAgentSummary(Agent $agent): array
    {
        return [
            'uuid' => $agent->uuid,
            'agent_code' => $agent->agent_code,
            'business_name' => $agent->business_name,
            'owner_name' => $agent->user?->name,
            'phone' => $agent->user?->phone,
            'email' => $agent->user?->email,
            'phone_verified' => $agent->user?->phone_verified_at !== null,
            'tin_number' => $agent->tin_number,
            'region' => $agent->region,
            'district' => $agent->district,
            'ward' => $agent->ward,
            'status' => $agent->status->value,
            'approved_at' => $agent->approved_at?->toIso8601String(),
            'stations_count' => $agent->stations_count ?? $agent->stations->count(),
            'devices_count' => $agent->agent_boxes_count ?? $agent->agentBoxes->count(),
            'created_at' => $agent->created_at?->toIso8601String(),
            'updated_at' => $agent->updated_at?->toIso8601String(),
        ];
    }

    private function formatClientSummary(Customer $customer): array
    {
        return [
            'uuid' => $customer->uuid,
            'customer_code' => $customer->customer_code,
            'name' => $customer->user?->name,
            'phone' => $customer->user?->phone,
            'email' => $customer->user?->email,
            'phone_verified' => $customer->user?->phone_verified_at !== null,
            'preferred_language' => $customer->preferred_language,
            'status' => $customer->status,
            'vehicles_count' => $customer->vehicles_count ?? 0,
            'sessions_count' => $customer->charging_sessions_count ?? 0,
            'created_at' => $customer->created_at?->toIso8601String(),
            'updated_at' => $customer->updated_at?->toIso8601String(),
        ];
    }
}
