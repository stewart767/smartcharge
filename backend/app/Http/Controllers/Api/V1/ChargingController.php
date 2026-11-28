<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Services\ChargingService;
use App\Domain\Devices\Models\AgentBox;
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
            'service_tier' => ['required', 'in:standard_direct,premium_direct'],
            'target_kwh' => ['required', 'numeric', 'min:0.5', 'max:100'],
            'provider' => ['required', 'in:mpesa,mixx,airtel'],
            'phone_number' => ['required', 'string', 'max:20'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        $agentBox = AgentBox::where('qr_code_payload', $validated['qr_code_payload'])->firstOrFail();

        $session = $chargingService->initiateSession(
            customer: $customer,
            agentBox: $agentBox,
            serviceTier: $validated['service_tier'],
            targetKwh: (string) $validated['target_kwh'],
            provider: $validated['provider'],
            phoneNumber: $validated['phone_number'],
            idempotencyKey: $validated['idempotency_key'],
        );

        return response()->json([
            'session_uuid' => $session->uuid,
            'reference' => $session->reference,
            'status' => $session->status,
            'quoted_amount_tzs' => $session->quoted_amount_tzs,
            'payment_reference' => $session->payment?->reference,
        ], 201);
    }

    public function show(ChargingSession $session): JsonResponse
    {
        return response()->json([
            'session_uuid' => $session->uuid,
            'reference' => $session->reference,
            'service_tier' => $session->service_tier,
            'target_kwh' => $session->target_kwh,
            'actual_energy_kwh' => $session->actual_energy_kwh,
            'quoted_amount_tzs' => $session->quoted_amount_tzs,
            'status' => $session->status,
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
        ]);
    }
}
