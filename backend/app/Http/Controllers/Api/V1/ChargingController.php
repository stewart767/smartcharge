<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Services\ChargingService;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Finance\Support\MoneyMath;
use App\Domain\Stations\Models\ChargingPort;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChargingController extends Controller
{
    public function quote(Request $request, ChargingService $chargingService): JsonResponse
    {
        $validated = $request->validate([
            'service_tier' => ['required', 'in:standard_direct,premium_direct,battery_swap'],
            'target_kwh' => ['required', 'numeric', 'min:0.5', 'max:100'],
        ]);

        $quote = $chargingService->quote($validated['service_tier'], (string) $validated['target_kwh']);

        return response()->json([
            'service_tier' => $validated['service_tier'],
            'rate_tzs_per_kwh' => $quote['tariff']->rate_tzs_per_kwh,
            'target_kwh' => $quote['target_kwh'],
            'quoted_amount_tzs' => $quote['quoted_amount_tzs'],
        ]);
    }

    public function initiate(Request $request, ChargingService $chargingService): JsonResponse
    {
        $customer = $request->user()->customer;
        if (! $customer) {
            return response()->json(['message' => 'Customer profile required.'], 403);
        }

        $validated = $request->validate([
            'qr_code_payload' => ['required', 'string'],
            'charging_port_uuid' => ['nullable', 'uuid'],
            'service_tier' => ['required', 'in:standard_direct,premium_direct'],
            'target_kwh' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'provider' => ['required', 'in:mpesa,mixx,airtel'],
            'phone_number' => ['required', 'string', 'max:20'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        $chargingPort = null;
        if (! empty($validated['charging_port_uuid'])) {
            $chargingPort = ChargingPort::where('uuid', $validated['charging_port_uuid'])->firstOrFail();
        }

        $agentBox = AgentBox::where('qr_code_payload', $validated['qr_code_payload'])->first();
        if (! $agentBox) {
            $portByQr = ChargingPort::with('agentBox')->where('qr_code_token', $validated['qr_code_payload'])->firstOrFail();
            $chargingPort = $chargingPort ?? $portByQr;
            $agentBox = $portByQr->agentBox;
            if (! $agentBox) {
                return response()->json(['message' => 'No Agent Box linked to this charging port.'], 422);
            }
        }

        $session = $chargingService->initiateSession(
            customer: $customer,
            agentBox: $agentBox,
            serviceTier: $validated['service_tier'],
            targetKwh: (string) $validated['target_kwh'],
            provider: $validated['provider'],
            phoneNumber: $validated['phone_number'],
            idempotencyKey: $validated['idempotency_key'],
            chargingPort: $chargingPort,
        );

        return response()->json([
            'session_uuid' => $session->uuid,
            'reference' => $session->reference,
            'status' => $session->status,
            'quoted_amount_tzs' => $session->quoted_amount_tzs,
            'payment_reference' => $session->payment?->reference,
        ], 201);
    }

    public function show(Request $request, ChargingSession $session): JsonResponse
    {
        if (! $this->canAccessSession($request, $session)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $session->loadMissing(['agentBox.station', 'chargingPort', 'tariff', 'payment']);
        $latestTelemetry = $session->agentBox?->telemetry()->latest('recorded_at')->first();

        $elapsedSeconds = $session->started_at
            ? (int) $session->started_at->diffInSeconds($session->ended_at ?? now())
            : 0;

        $deliveredKwh = (string) ($session->actual_energy_kwh ?? $latestTelemetry?->energy_kwh ?? '0.0000');
        $ratePerKwh = (string) ($session->tariff?->rate_tzs_per_kwh ?? '0');
        $estimatedCost = MoneyMath::roundHalfUp(bcmul($deliveredKwh, $ratePerKwh, 4), 2);

        return response()->json([
            'session_uuid' => $session->uuid,
            'reference' => $session->reference,
            'service_tier' => $session->service_tier,
            'station_name' => $session->agentBox?->station?->name ?? $session->agentBox?->serial_number,
            'charging_port_label' => $session->chargingPort?->label ?? $session->agentBox?->serial_number,
            'target_kwh' => $session->target_kwh,
            'actual_energy_kwh' => $session->actual_energy_kwh,
            'live_energy_kwh' => $deliveredKwh,
            'current_power_kw' => $latestTelemetry?->power_kw ?? '0.000',
            'voltage' => $latestTelemetry?->voltage,
            'current' => $latestTelemetry?->current,
            'rate_tzs_per_kwh' => $ratePerKwh,
            'quoted_amount_tzs' => $session->quoted_amount_tzs,
            'estimated_cost_tzs' => $estimatedCost,
            'payment_status' => $session->payment?->status?->value,
            'payment_provider' => $session->payment?->provider,
            'status' => $session->status,
            'elapsed_seconds' => $elapsedSeconds,
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
        ]);
    }

    public function stop(Request $request, ChargingSession $session, ChargingService $chargingService): JsonResponse
    {
        if (! $this->canAccessSession($request, $session)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:100'],
        ]);

        $updated = $chargingService->stopSession(
            session: $session,
            actor: $request->user(),
            reason: $validated['reason'] ?? 'customer_requested',
        );

        return response()->json([
            'message' => 'Stop charging command dispatched.',
            'session_uuid' => $updated->uuid,
            'status' => $updated->status,
        ]);
    }

    private function canAccessSession(Request $request, ChargingSession $session): bool
    {
        $user = $request->user();
        if (! $user) {
            return false;
        }
        if ($user->user_type->value === 'admin') {
            return true;
        }
        if ($user->customer && $session->customer_id === $user->customer->id) {
            return true;
        }
        if ($user->agent && $session->agent_id === $user->agent->id) {
            return true;
        }

        return false;
    }
}
