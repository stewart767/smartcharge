<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Models\WalletTransaction;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Settlements\Models\PayoutRequest;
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
            'agent_code'                 => $agent->agent_code,
            'agent_status'               => $agent->status->value,
            'currency'                   => $wallet->currency,
            'available_balance'          => $wallet->available_balance,
            'escrow_balance'             => $wallet->escrow_balance,
            'total_earned'               => $wallet->total_earned,
            'total_electricity_deducted' => $wallet->total_electricity_deducted,
            'total_withdrawn'            => $wallet->total_withdrawn,
        ]);
    }

    public function transactions(Request $request): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 404);
        }

        $wallet = Wallet::where('agent_id', $agent->id)->first();
        if (! $wallet) {
            return response()->json(['data' => [], 'meta' => ['total' => 0]]);
        }

        $txns = WalletTransaction::where('wallet_id', $wallet->id)
            ->orderByDesc('created_at')
            ->paginate(30);

        return response()->json([
            'data' => $txns->map(fn (WalletTransaction $t) => [
                'reference'   => $t->reference,
                'bucket'      => $t->bucket,
                'direction'   => $t->direction,
                'amount'      => $t->amount,
                'balance_after' => $t->balance_after,
                'description' => $t->description,
                'created_at'  => $t->created_at->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $txns->currentPage(),
                'last_page'    => $txns->lastPage(),
                'total'        => $txns->total(),
                'per_page'     => $txns->perPage(),
            ],
        ]);
    }

    public function chargingSessions(Request $request): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 404);
        }

        $sessions = ChargingSession::with(['customer.user', 'agentBox'])
            ->where('agent_id', $agent->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $sessions->map(fn (ChargingSession $s) => [
                'uuid'              => $s->uuid,
                'reference'         => $s->reference,
                'service_tier'      => $s->service_tier,
                'target_kwh'        => $s->target_kwh,
                'actual_energy_kwh' => $s->actual_energy_kwh,
                'quoted_amount_tzs' => $s->quoted_amount_tzs,
                'status'            => $s->status,
                'customer_name'     => $s->customer?->user?->name,
                'device_serial'     => $s->agentBox?->serial_number,
                'started_at'        => $s->started_at?->toIso8601String(),
                'ended_at'          => $s->ended_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page'    => $sessions->lastPage(),
                'total'        => $sessions->total(),
            ],
        ]);
    }

    public function devices(Request $request): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 404);
        }

        $boxes = AgentBox::where('agent_id', $agent->id)
            ->where('is_active', true)
            ->get()
            ->map(fn (AgentBox $b) => [
                'uuid'                  => $b->uuid,
                'serial_number'         => $b->serial_number,
                'hardware_model'        => $b->hardware_model,
                'firmware_version'      => $b->firmware_version,
                'online_status'         => $b->online_status->value,
                'charging_status'       => $b->charging_status->value,
                'last_communication_at' => $b->last_communication_at?->toIso8601String(),
                'qr_code_payload'       => $b->qr_code_payload,
            ]);

        return response()->json(['data' => $boxes]);
    }

    public function requestWithdrawal(Request $request, SettlementService $settlementService): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 404);
        }

        $validated = $request->validate([
            'amount'            => ['required', 'numeric', 'min:100'],
            'destination_phone' => ['required', 'string', 'max:20'],
            'provider'          => ['required', 'in:mpesa,mixx,airtel'],
        ]);

        $payout = $settlementService->requestWithdrawal(
            $agent,
            (string) $validated['amount'],
            $validated['destination_phone'],
            $validated['provider'],
        );

        return response()->json([
            'payout_uuid' => $payout->uuid,
            'reference'   => $payout->reference,
            'amount'      => $payout->amount,
            'status'      => $payout->status,
            'message'     => 'Withdrawal request submitted. Processing within 24 hours.',
        ], 201);
    }

    public function withdrawalHistory(Request $request): JsonResponse
    {
        $agent = $request->user()->agent;
        if (! $agent) {
            return response()->json(['message' => 'Agent profile not found.'], 404);
        }

        $payouts = PayoutRequest::where('agent_id', $agent->id)
            ->orderByDesc('created_at')
            ->paginate(20);

        return response()->json([
            'data' => $payouts->map(fn (PayoutRequest $p) => [
                'uuid'              => $p->uuid,
                'reference'         => $p->reference,
                'amount'            => $p->amount,
                'destination_phone' => $p->destination_phone,
                'provider'          => $p->provider,
                'status'            => $p->status,
                'requested_at'      => $p->created_at->toIso8601String(),
                'processed_at'      => $p->processed_at?->toIso8601String(),
            ]),
            'meta' => [
                'current_page' => $payouts->currentPage(),
                'last_page'    => $payouts->lastPage(),
                'total'        => $payouts->total(),
            ],
        ]);
    }
}
