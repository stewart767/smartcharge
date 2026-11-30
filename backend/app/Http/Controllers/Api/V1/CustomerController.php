<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Devices\Models\AgentBox;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /**
     * GET /api/v1/customer/sessions
     * Paginated charging history for authenticated customer.
     */
    public function chargingHistory(Request $request): JsonResponse
    {
        $customer = $request->user()->customer;
        if (! $customer) {
            return response()->json(['message' => 'Customer profile not found.'], 404);
        }

        $sessions = ChargingSession::with(['tariff', 'agentBox'])
            ->where('customer_id', $customer->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $sessions->map(fn (ChargingSession $s) => $this->formatSession($s)),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page'    => $sessions->lastPage(),
                'total'        => $sessions->total(),
                'per_page'     => $sessions->perPage(),
            ],
        ]);
    }

    /**
     * GET /api/v1/customer/sessions/{uuid}/receipt
     * Receipt data for a completed charging session.
     */
    public function receipt(Request $request, ChargingSession $session): JsonResponse
    {
        $customer = $request->user()->customer;
        if (! $customer || $session->customer_id !== $customer->id) {
            return response()->json(['message' => 'Receipt not found.'], 404);
        }

        if ($session->status !== 'completed') {
            return response()->json(['message' => 'Session is not yet completed.'], 422);
        }

        $session->loadMissing(['tariff', 'agentBox', 'payment']);

        return response()->json([
            'receipt' => [
                'reference'              => $session->reference,
                'session_uuid'           => $session->uuid,
                'service_tier'           => $session->service_tier,
                'station_name'           => $session->agentBox?->serial_number,
                'started_at'             => $session->started_at?->toIso8601String(),
                'ended_at'               => $session->ended_at?->toIso8601String(),
                'duration_minutes'       => $session->started_at && $session->ended_at
                    ? round($session->started_at->diffInMinutes($session->ended_at), 1)
                    : null,
                'target_kwh'             => $session->target_kwh,
                'actual_energy_kwh'      => $session->actual_energy_kwh,
                'rate_tzs_per_kwh'       => $session->tariff?->rate_tzs_per_kwh,
                'quoted_amount_tzs'      => $session->quoted_amount_tzs,
                'currency'               => 'TZS',
                'payment_provider'       => $session->payment?->provider,
                'payment_reference'      => $session->payment?->reference,
                'payment_status'         => $session->payment?->status?->value,
                'generated_at'           => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * GET /api/v1/customer/stations/nearby?lat=&lng=&radius_km=
     * Returns active Agent Boxes within a radius (simple bounding box).
     */
    public function nearbyStations(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat'       => ['required', 'numeric', 'between:-90,90'],
            'lng'       => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['nullable', 'numeric', 'min:0.1', 'max:100'],
        ]);

        $lat      = (float) $validated['lat'];
        $lng      = (float) $validated['lng'];
        $radiusKm = (float) ($validated['radius_km'] ?? 10.0);

        // Simple bounding box approximation (1° ≈ 111 km)
        $latDelta = $radiusKm / 111.0;
        $lngDelta = $radiusKm / (111.0 * max(cos(deg2rad($lat)), 0.001));

        $stations = AgentBox::with('agent')
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereBetween('latitude',  [$lat - $latDelta,  $lat + $latDelta])
            ->whereBetween('longitude', [$lng - $lngDelta,  $lng + $lngDelta])
            ->get()
            ->map(fn (AgentBox $box) => [
                'uuid'             => $box->uuid,
                'serial_number'    => $box->serial_number,
                'hardware_model'   => $box->hardware_model,
                'latitude'         => (float) $box->latitude,
                'longitude'        => (float) $box->longitude,
                'online_status'    => $box->online_status->value,
                'charging_status'  => $box->charging_status->value,
                'qr_code_payload'  => $box->qr_code_payload,
                'agent_name'       => $box->agent?->business_name,
                'distance_km'      => round(
                    $this->haversineKm($lat, $lng, (float) $box->latitude, (float) $box->longitude),
                    2
                ),
            ])
            ->sortBy('distance_km')
            ->values();

        return response()->json(['data' => $stations]);
    }

    // ─── Helpers ─────────────────────────────────────────────────────────────

    private function formatSession(ChargingSession $s): array
    {
        return [
            'uuid'              => $s->uuid,
            'reference'         => $s->reference,
            'service_tier'      => $s->service_tier,
            'target_kwh'        => $s->target_kwh,
            'actual_energy_kwh' => $s->actual_energy_kwh,
            'quoted_amount_tzs' => $s->quoted_amount_tzs,
            'status'            => $s->status,
            'started_at'        => $s->started_at?->toIso8601String(),
            'ended_at'          => $s->ended_at?->toIso8601String(),
            'station_serial'    => $s->agentBox?->serial_number,
        ];
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $R   = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a   = sin($dLat / 2) ** 2
             + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
