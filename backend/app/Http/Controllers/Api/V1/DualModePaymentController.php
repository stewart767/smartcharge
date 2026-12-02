<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Payments\Services\DualModePaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DualModePaymentController extends Controller
{
    public function __construct(
        private readonly DualModePaymentService $dualModeService,
    ) {}

    public function confirmCash(Request $request, ChargingSession $session): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile required for cash payment confirmation.'], 403);
        }

        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $cashTx = $this->dualModeService->confirmCashPayment(
            agent: $agent,
            receivedBy: $request->user(),
            session: $session,
            idempotencyKey: $validated['idempotency_key'],
            notes: $validated['notes'] ?? null,
        );

        return response()->json([
            'receipt_number' => $cashTx->receipt_number,
            'amount_tzs' => $cashTx->amount_tzs,
            'reconciliation_status' => $cashTx->reconciliation_status,
            'payment_reference' => $cashTx->payment?->reference,
            'payment_status' => $cashTx->payment?->status?->value,
        ], 201);
    }

    public function initiateCard(Request $request, ChargingSession $session): JsonResponse
    {
        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        $cardTx = $this->dualModeService->initiateCardPayment(
            session: $session,
            idempotencyKey: $validated['idempotency_key'],
        );

        return response()->json([
            'uuid' => $cardTx->uuid,
            'status' => $cardTx->status,
            'gateway_name' => $cardTx->gateway_name,
        ], 201);
    }
}
