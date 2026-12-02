<?php

namespace App\Domain\Stations\Services;

use App\Domain\Agents\Models\AgentStation;
use App\Domain\Charging\Models\ChargingTariff;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Stations\Enums\PortStatus;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class StationDiscoveryService
{
    public function searchStations(array $filters = []): Collection
    {
        $query = AgentStation::query()
            ->with(['agent', 'chargingPorts.agentBox'])
            ->where('is_active', true)
            ->where('is_public', true);

        if (! empty($filters['q'])) {
            $term = '%'.$filters['q'].'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('region', 'like', $term)
                    ->orWhere('district', 'like', $term)
                    ->orWhere('address', 'like', $term)
                    ->orWhere('code', 'like', $term);
            });
        }

        if (! empty($filters['region'])) {
            $query->where('region', $filters['region']);
        }

        if (! empty($filters['city'])) {
            $query->where('district', 'like', '%'.$filters['city'].'%');
        }

        if (! empty($filters['operating_status'])) {
            $query->where('operational_status', $filters['operating_status']);
        }

        if (! empty($filters['standard_charging'])) {
            $query->where('supports_standard_charging', true);
        }

        if (! empty($filters['premium_charging'])) {
            $query->where('supports_premium_charging', true);
        }

        if (! empty($filters['battery_swap'])) {
            $query->where('supports_battery_swap', true);
        }

        $tariffs = ChargingTariff::where('is_active', true)->get()->keyBy('service_tier');

        $lat = isset($filters['lat']) ? (float) $filters['lat'] : null;
        $lng = isset($filters['lng']) ? (float) $filters['lng'] : null;
        $radiusKm = isset($filters['radius_km']) ? (float) $filters['radius_km'] : null;

        $results = $query->get()->map(function (AgentStation $station) use ($lat, $lng, $tariffs) {
            return $this->formatStationSummary($station, $tariffs, $lat, $lng);
        });

        if ($radiusKm !== null && $lat !== null && $lng !== null) {
            $results = $results->filter(fn (array $s) => $s['distance_km'] !== null && $s['distance_km'] <= $radiusKm);
        }

        if (! empty($filters['available_only'])) {
            $results = $results->filter(fn (array $s) => $s['availability']['available_ports'] > 0 && $s['can_accept_charging']);
        }

        if (! empty($filters['ac_only'])) {
            $results = $results->filter(fn (array $s) => collect($s['charging_levels'])->contains(fn ($l) => str_starts_with($l, 'AC')));
        }

        if (! empty($filters['dc_only'])) {
            $results = $results->filter(fn (array $s) => collect($s['charging_levels'])->contains(fn ($l) => str_starts_with($l, 'DC')));
        }

        if (! empty($filters['connector_type'])) {
            $results = $results->filter(fn (array $s) => in_array($filters['connector_type'], $s['connector_types'], true));
        }

        if (isset($filters['max_price_tzs'])) {
            $maxPrice = (float) $filters['max_price_tzs'];
            $results = $results->filter(function (array $s) use ($maxPrice) {
                $minTariff = collect($s['tariffs'])->min('rate_tzs_per_kwh');

                return $minTariff !== null && (float) $minTariff <= $maxPrice;
            });
        }

        if ($lat !== null && $lng !== null) {
            $results = $results->sortBy(fn (array $s) => $s['distance_km'] ?? PHP_FLOAT_MAX);
        } else {
            $results = $results->sortByDesc(fn (array $s) => $s['availability']['available_ports']);
        }

        return $results->values();
    }

    public function getStationDetails(AgentStation $station): array
    {
        $station->loadMissing(['agent', 'chargingPorts.agentBox', 'recyclingContracts']);
        $tariffs = ChargingTariff::where('is_active', true)->get()->keyBy('service_tier');

        $summary = $this->formatStationSummary($station, $tariffs, null, null);
        $summary['ports'] = $station->chargingPorts->map(fn (ChargingPort $port) => $this->formatPort($port))->values()->all();
        $summary['accessibility_info'] = $station->accessibility_info ?? [];
        $summary['fire_protection_info'] = $station->fire_protection_info ?? [];
        $summary['electricity_supply_info'] = $station->electricity_supply_info ?? [];
        $summary['contact'] = [
            'phone' => $station->contact_phone,
            'email' => $station->contact_email,
        ];
        $summary['navigation'] = [
            'google_maps_url' => ($station->latitude && $station->longitude)
                ? "https://www.google.com/maps/dir/?api=1&destination={$station->latitude},{$station->longitude}"
                : null,
            'apple_maps_url' => ($station->latitude && $station->longitude)
                ? "https://maps.apple.com/?daddr={$station->latitude},{$station->longitude}"
                : null,
        ];

        return $summary;
    }

    /**
     * Securely resolve a scanned QR code without exposing any device credentials or internal secrets.
     * Validates station operational approval, port safety status, and availability.
     */
    public function resolveQrCode(string $qrPayload): array
    {
        $port = ChargingPort::with(['station.agent', 'agentBox'])
            ->where('qr_code_token', $qrPayload)
            ->first();

        $agentBox = $port?->agentBox;

        if (! $port) {
            $agentBox = AgentBox::with(['station.agent', 'chargingPorts'])
                ->where('qr_code_payload', $qrPayload)
                ->first();

            if (! $agentBox) {
                throw ValidationException::withMessages([
                    'qr_code' => 'Charging point not found for the scanned QR code.',
                ]);
            }

            $port = $agentBox->chargingPorts->first();
        }

        $station = $port?->station ?? $agentBox?->station;
        $blockingReasons = [];

        if ($station) {
            if ($station->is_public && ! $station->isCompliantAndApproved()) {
                $blockingReasons[] = 'Station is not EWURA compliance-approved for public charging.';
            }
            if ($station->operational_status !== 'operational' || ! $station->is_active) {
                $blockingReasons[] = 'Station is currently not operational.';
            }
            if ($station->safety_status !== 'safe') {
                $blockingReasons[] = 'Station is locked out due to a safety restriction.';
            }
        }

        if ($port) {
            if (! $port->is_active) {
                $blockingReasons[] = 'Charging port is inactive.';
            }
            if ($port->safety_status !== 'safe') {
                $blockingReasons[] = 'Charging port is unsafe or locked out.';
            }
            if ($port->status !== PortStatus::Available) {
                $blockingReasons[] = "Charging port is currently {$port->status->value}.";
            }
        }

        if ($agentBox && ! $agentBox->isSafeForCharging()) {
            $blockingReasons[] = 'Agent Box is currently faulted, locked, or unsafe for charging.';
        }

        $tariffs = ChargingTariff::where('is_active', true)
            ->whereIn('service_tier', ['standard_direct', 'premium_direct'])
            ->get()
            ->map(fn (ChargingTariff $t) => [
                'service_tier' => $t->service_tier,
                'name' => $t->name,
                'rate_tzs_per_kwh' => $t->rate_tzs_per_kwh,
                'currency' => 'TZS',
            ])
            ->values()
            ->all();

        return [
            'can_start_charging' => count($blockingReasons) === 0,
            'blocking_reasons' => $blockingReasons,
            'station' => $station ? [
                'uuid' => $station->uuid,
                'code' => $station->code,
                'name' => $station->name,
                'address' => $station->address,
                'region' => $station->region,
                'operational_status' => $station->operational_status,
                'compliance_status' => $station->compliance_status?->value,
                'safety_status' => $station->safety_status,
            ] : null,
            'charging_port' => $port ? $this->formatPort($port) : null,
            'agent_box' => $agentBox ? [
                'uuid' => $agentBox->uuid,
                'serial_number' => $agentBox->serial_number,
                'hardware_model' => $agentBox->hardware_model,
                'online_status' => $agentBox->online_status->value,
                'charging_status' => $agentBox->charging_status->value,
                'safety_status' => $agentBox->safety_status ?? 'safe',
                'qr_code_payload' => $agentBox->qr_code_payload,
            ] : null,
            'tariffs' => $tariffs,
        ];
    }

    private function formatStationSummary(AgentStation $station, Collection $tariffs, ?float $lat, ?float $lng): array
    {
        $ports = $station->chargingPorts;
        $availablePorts = $ports->filter(fn (ChargingPort $p) => $p->isReliablyAvailable())->count();
        $occupiedPorts = $ports->filter(fn (ChargingPort $p) => in_array($p->status, [PortStatus::Charging, PortStatus::Preparing, PortStatus::Reserved, PortStatus::Finishing], true))->count();
        $offlinePorts = $ports->filter(fn (ChargingPort $p) => in_array($p->status, [PortStatus::Offline, PortStatus::Faulted, PortStatus::Maintenance], true))->count();

        $distanceKm = null;
        if ($lat !== null && $lng !== null && $station->latitude !== null && $station->longitude !== null) {
            $distanceKm = round($this->haversineKm($lat, $lng, (float) $station->latitude, (float) $station->longitude), 2);
        }

        $stationTariffs = [];
        if ($station->supports_standard_charging && $tariffs->has('standard_direct')) {
            $t = $tariffs->get('standard_direct');
            $stationTariffs[] = ['service_tier' => $t->service_tier, 'name' => $t->name, 'rate_tzs_per_kwh' => $t->rate_tzs_per_kwh];
        }
        if ($station->supports_premium_charging && $tariffs->has('premium_direct')) {
            $t = $tariffs->get('premium_direct');
            $stationTariffs[] = ['service_tier' => $t->service_tier, 'name' => $t->name, 'rate_tzs_per_kwh' => $t->rate_tzs_per_kwh];
        }
        if ($station->supports_battery_swap && $tariffs->has('battery_swap')) {
            $t = $tariffs->get('battery_swap');
            $stationTariffs[] = ['service_tier' => $t->service_tier, 'name' => $t->name, 'rate_tzs_per_kwh' => $t->rate_tzs_per_kwh];
        }

        return [
            'uuid' => $station->uuid,
            'code' => $station->code,
            'name' => $station->name,
            'address' => $station->address,
            'region' => $station->region,
            'district' => $station->district,
            'latitude' => $station->latitude !== null ? (float) $station->latitude : null,
            'longitude' => $station->longitude !== null ? (float) $station->longitude : null,
            'distance_km' => $distanceKm,
            'operator_name' => $station->cpo_name ?: $station->agent?->business_name ?: 'SmartCharge Tanzania',
            'station_category' => $station->station_category,
            'operational_status' => $station->operational_status,
            'compliance_status' => $station->compliance_status?->value,
            'safety_status' => $station->safety_status,
            'can_accept_charging' => $station->canAcceptPublicCharging(),
            'operating_hours' => $station->operating_hours ?? ['default' => '06:00 - 22:00'],
            'max_power_kw' => $station->max_power_kw,
            'services' => [
                'standard_charging' => $station->supports_standard_charging,
                'premium_charging' => $station->supports_premium_charging,
                'battery_swap' => $station->supports_battery_swap,
            ],
            'availability' => [
                'total_ports' => $ports->count(),
                'available_ports' => $availablePorts,
                'occupied_ports' => $occupiedPorts,
                'offline_ports' => $offlinePorts,
                'indicator' => $availablePorts > 0 ? 'available' : ($occupiedPorts > 0 ? 'busy' : 'unavailable'),
            ],
            'connector_types' => $ports->pluck('connector_type')->unique()->values()->all(),
            'charging_levels' => $ports->pluck('charging_level')->unique()->values()->all(),
            'tariffs' => $stationTariffs,
        ];
    }

    private function formatPort(ChargingPort $port): array
    {
        return [
            'uuid' => $port->uuid,
            'port_code' => $port->port_code,
            'label' => $port->label,
            'connector_type' => $port->connector_type,
            'charging_level' => $port->charging_level,
            'rated_power_kw' => $port->rated_power_kw,
            'max_power_limit_kw' => $port->max_power_limit_kw,
            'status' => $port->status->value,
            'safety_status' => $port->safety_status,
            'reliably_available' => $port->isReliablyAvailable(),
            'qr_code_token' => $port->qr_code_token,
            'supports_smart_charging' => $port->supports_smart_charging,
            'last_status_at' => $port->last_status_at?->toIso8601String(),
            'agent_box_online' => $port->agentBox?->online_status?->value,
        ];
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $R = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
