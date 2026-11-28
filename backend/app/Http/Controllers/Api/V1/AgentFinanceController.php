<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Settlements\Services\SettlementService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentFinanceController extends Controller
{
    public function summary(Request $request, LedgerService $ledgerService): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 404);
        }

        $ledgerService->ensureAgentAccounts($agent);
        $wallet = Wallet::where('agent_id', $agent->id)->firstOrFail();

        return response()->json([
            'currency' => $wallet->currency,
            'available_balance' => $wallet->available_balance,
            'escrow_balance' => $wallet->escrow_balance,
            'total_earned' => $wallet->total_earned,
            'total_electricity_deducted' => $wallet->total_electricity_deducted,
            'total_withdrawn' => $wallet->total_withdrawn,
        ]);
    }

    public function requestWithdrawal(Request $request, SettlementService $settlementService): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 404);
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:100'],
            'destination_phone' => ['required', 'string', 'max:20'],
            'provider' => ['required', 'in:mpesa,mixx,airtel'],
        ]);

        $payout = $settlementService->requestWithdrawal(
            $agent,
            (string) $validated['amount'],
            $validated['destination_phone'],
            $validated['provider'],
        );

        return response()->json([
            'payout_uuid' => $payout->uuid,
            'reference' => $payout->reference,
            'amount' => $payout->amount,
            'status' => $payout->status,
        ], 201);
    }
}
