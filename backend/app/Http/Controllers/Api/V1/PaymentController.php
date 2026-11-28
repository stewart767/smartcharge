<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function initiate(Request $request, PaymentService $paymentService): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'in:mpesa,mixx,airtel'],
            'phone_number' => ['required', 'string', 'max:20'],
            'amount' => ['required', 'numeric', 'min:100'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        $payment = $paymentService->initiate([
            ...$validated,
            'customer_id' => $request->user()->customer?->id,
        ]);

        return response()->json([
            'payment_uuid' => $payment->uuid,
            'reference' => $payment->reference,
            'provider' => $payment->provider,
            'amount' => $payment->amount,
            'status' => $payment->status->value,
        ], 201);
    }

    public function status(Payment $payment): JsonResponse
    {
        return response()->json([
            'payment_uuid' => $payment->uuid,
            'reference' => $payment->reference,
            'status' => $payment->status->value,
            'amount' => $payment->amount,
            'confirmed_at' => $payment->confirmed_at?->toIso8601String(),
        ]);
    }
}
