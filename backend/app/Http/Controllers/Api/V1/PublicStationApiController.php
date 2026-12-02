<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Charging\Models\ChargingTariff;
use App\Domain\Stations\Enums\ComplianceStatus;
use App\Domain\Stations\Models\ChargingPort;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * EWURA Section 4.12.3 Public Station Discovery & Real-Time Availability API.
 * Enforces strict data minimization: exposes zero customer PII, zero device credentials, zero agent personal data.
 */
class PublicStationApiController extends Controller
{
    public function stations(Request $request): JsonResponse
    {
        $stations = AgentStation::with(['chargingPorts.agentBox'])
            ->where('is_active', true)
            ->where('is_public', true)
            ->where('compliance_status', ComplianceStatus::Approved)
            ->when($request->filled('region'), fn ($q) => $q->where('region', $request->string('region')))
            ->get();

        $tariffs = ChargingTariff::where('is_active', true)->get();

        return response()->json([
            'network_provider' => 'SmartCharge Tanzania',
            'standard_alignment' => 'EWURA-2026-4.12.3',
            'generated_at' => now()->toIso8601String(),
            'data' => $stations->map(fn (AgentStation $s) => $this->formatEwuraStation($s, $tariffs))->values(),
        ]);
    }

    public function station(AgentStation $station): JsonResponse
    {
        if (! $station->is_active || ! $station->is_public || ! $station->isCompliantAndApproved()) {
            return response()->json(['message' => 'Approved public station not found.'], 404);
        }

        $station->loadMissing(['chargingPorts.agentBox']);
        $tariffs = ChargingTariff::where('is_active', true)->get();

        return response()->json([
            'network_provider' => 'SmartCharge Tanzania',
            'standard_alignment' => 'EWURA-2026-4.12.3',
            'generated_at' => now()->toIso8601String(),
            'data' => $this->formatEwuraStation($station, $tariffs),
        ]);
    }

    private function formatEwuraStation(AgentStation $station, $tariffs): array
    {
        return [
            'unique_station_id' => $station->code,
            'station_uuid' => $station->uuid,
            'station_name' => $station->name,
            'location' => [
                'address' => $station->address,
                'region' => $station->region,
                'district' => $station->district,
                'latitude' => $station->latitude !== null ? (float) $station->latitude : null,
                'longitude' => $station->longitude !== null ? (float) $station->longitude : null,
            ],
            'charging_station_operator_name' => $station->cpo_name ?: 'SmartCharge Tanzania CPO',
            'charging_network_provider_name' => 'SmartCharge Tanzania',
            'station_status' => $station->operational_status,
            'station_access_information' => [
                'public_access' => $station->is_public,
                'operating_hours' => $station->operating_hours ?? ['default' => '06:00 - 22:00'],
                'accessibility' => $station->accessibility_info ?? [],
            ],
            'number_of_charging_ports' => $station->chargingPorts->count(),
            'ports' => $station->chargingPorts->map(fn (ChargingPort $port) => [
                'port_code' => $port->port_code,
                'connector_type' => $port->connector_type,
                'charging_level' => $port->charging_level,
                'rated_power_kw' => $port->rated_power_kw,
                'real_time_port_status' => $port->isReliablyAvailable() ? 'available' : $port->status->value,
                'last_status_at' => $port->last_status_at?->toIso8601String(),
            ])->values()->all(),
            'pricing_and_payment' => [
                'currency' => 'TZS',
                'tariffs' => $tariffs->map(fn (ChargingTariff $t) => [
                    'service_tier' => $t->service_tier,
                    'name' => $t->name,
                    'rate_tzs_per_kwh' => $t->rate_tzs_per_kwh,
                ])->values()->all(),
                'payment_modes' => [
                    'mobile_money' => ['mpesa', 'mixx', 'airtel'],
                    'cash_agent_assisted' => true,
                    'card_payment_live' => false,
                ],
            ],
        ];
    }
}
