<?php

namespace App\Domain\Settlements\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Finance\Enums\EntryType;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Models\WalletTransaction;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Support\MoneyMath;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use App\Domain\Settlements\Models\PayoutRequest;
use App\Domain\Settlements\Models\Settlement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SettlementService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function requestWithdrawal(
        Agent $agent,
        string $amount,
        string $destinationPhone,
        string $provider,
    ): PayoutRequest {
        if (! $agent->canOperateDevices()) {
            throw ValidationException::withMessages([
                'agent' => 'Only approved and active agents can request withdrawals.',
            ]);
        }

        $normalized = MoneyMath::normalize($amount);
        if (! MoneyMath::isPositive($normalized)) {
            throw ValidationException::withMessages([
                'amount' => 'Withdrawal amount must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($agent, $normalized, $destinationPhone, $provider): PayoutRequest {
            $this->ledgerService->ensureAgentAccounts($agent);
            $wallet = Wallet::where('agent_id', $agent->id)->lockForUpdate()->firstOrFail();

            $pendingTotal = (string) PayoutRequest::where('agent_id', $agent->id)
                ->whereIn('status', ['pending', 'approved', 'processing'])
                ->sum('amount');

            $effectiveAvailable = MoneyMath::sub((string) $wallet->available_balance, $pendingTotal);

            if (MoneyMath::comp($normalized, $effectiveAvailable) > 0) {
                throw ValidationException::withMessages([
                    'amount' => "Insufficient available balance ({$effectiveAvailable} TZS).",
                ]);
            }

            $payout = PayoutRequest::create([
                'agent_id' => $agent->id,
                'amount' => $normalized,
                'destination_phone' => $destinationPhone,
                'provider' => $provider,
                'status' => 'pending',
            ]);

            $this->auditLogger->log(
                event: 'settlement.withdrawal_requested',
                actor: $agent->user,
                auditable: $payout,
                newValues: ['amount' => $normalized, 'provider' => $provider],
            );

            return $payout;
        });
    }

    public function approveAndSettle(PayoutRequest $payout, User $admin): Settlement
    {
        if ($payout->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => "Payout request {$payout->reference} is already {$payout->status}.",
            ]);
        }

        return DB::transaction(function () use ($payout, $admin): Settlement {
            $agent = $payout->agent;
            $accounts = $this->ledgerService->ensureAgentAccounts($agent);
            $availableCode = $accounts['available']->code;
            $amount = MoneyMath::normalize((string) $payout->amount);

            /** @var Wallet $wallet */
            $wallet = Wallet::where('agent_id', $agent->id)->lockForUpdate()->firstOrFail();
            if (MoneyMath::comp($amount, (string) $wallet->available_balance) > 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Available balance is insufficient to settle this payout.',
                ]);
            }

            $ledgerTx = $this->ledgerService->post(
                reference: "STL-{$payout->reference}",
                idempotencyKey: "settle:{$payout->reference}",
                transactionType: 'payout_settlement',
                description: "Agent withdrawal settlement {$payout->reference}",
                lines: [
                    [
                        'account_code' => $availableCode,
                        'type' => EntryType::Debit,
                        'amount' => $amount,
                    ],
                    [
                        'account_code' => LedgerService::SETTLEMENT_CLEARING_CODE,
                        'type' => EntryType::Credit,
                        'amount' => $amount,
                    ],
                ],
                metadata: ['payout_reference' => $payout->reference, 'provider' => $payout->provider],
            );

            $newAvailable = MoneyMath::sub((string) $wallet->available_balance, $amount);
            $newWithdrawn = MoneyMath::add((string) $wallet->total_withdrawn, $amount);

            $wallet->update([
                'available_balance' => $newAvailable,
                'total_withdrawn' => $newWithdrawn,
            ]);

            WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'ledger_transaction_id' => $ledgerTx->id,
                'reference' => "WLT-STL-{$payout->reference}",
                'bucket' => 'available',
                'direction' => 'debit',
                'amount' => $amount,
                'balance_after' => $newAvailable,
                'description' => "Withdrawal settlement ({$payout->provider})",
            ]);

            $payout->update([
                'status' => 'completed',
                'approved_by' => $admin->id,
                'approved_at' => now(),
            ]);

            $settlement = Settlement::create([
                'agent_id' => $agent->id,
                'payout_request_id' => $payout->id,
                'ledger_transaction_id' => $ledgerTx->id,
                'amount' => $amount,
                'settled_at' => now(),
            ]);

            $this->auditLogger->log(
                event: 'settlement.completed',
                actor: $admin,
                auditable: $settlement,
                newValues: ['payout_reference' => $payout->reference, 'amount' => $amount],
            );

            return $settlement;
        });
    }

    public function rejectWithdrawal(PayoutRequest $payout, User $admin, string $reason): PayoutRequest
    {
        if ($payout->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => "Payout request {$payout->reference} is already {$payout->status}.",
            ]);
        }

        $payout->update([
            'status' => 'rejected',
            'approved_by' => $admin->id,
            'rejection_reason' => $reason,
        ]);

        $this->auditLogger->log(
            event: 'settlement.rejected',
            actor: $admin,
            auditable: $payout,
            newValues: ['reason' => $reason],
        );

        return $payout->fresh();
    }
}
