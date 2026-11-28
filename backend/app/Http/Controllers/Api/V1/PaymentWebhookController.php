<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Payments\Services\PaymentService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    public function handle(string $provider, Request $request, PaymentService $paymentService): JsonResponse
    {
        if (! in_array($provider, ['mpesa', 'mixx', 'airtel'], true)) {
            return response()->json(['message' => 'Unknown provider.'], 404);
        }

        $result = $paymentService->handleWebhook($provider, $request);

        return response()->json([
            'message' => $result['message'],
        ], $result['status_code']);
    }
}
