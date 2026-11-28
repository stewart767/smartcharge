<?php

namespace App\Domain\Escrow\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Escrow\Models\EscrowAccount;
use App\Domain\Escrow\Models\EscrowTransaction;
use App\Domain\Escrow\Models\Reconciliation;
use App\Domain\Finance\Enums\EntryType;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Models\WalletTransaction;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Services\RevenueShareService;
use App\Domain\Finance\Support\MoneyMath;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EscrowService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
        private readonly RevenueShareService $revenueShareService,
    ) {}

    public function holdSwapCommission(Agent $agent, string $paymentAmount, string $swapReference): array
    {
        $split = $this->revenueShareService->calculateSplit($paymentAmount);

        return DB::transaction(function () use ($agent, $split, $swapReference): array {
            $accounts = $this->ledgerService->ensureAgentAccounts($agent);
            $escrowLedgerCode = $accounts['escrow_ledger']->code;

            $existingHold = EscrowTransaction::where('idempotency_key', "escrow_hold:{$swapReference}")->first();
            if ($existingHold) {
                return [
                    'split' => $split,
                    'escrow_transaction' => $existingHold,
                    'escrow_account' => $existingHold->escrowAccount,
                ];
            }

            $ledgerTx = $this->ledgerService->post(
                reference: "SWAP-HOLD-{$swapReference}",
                idempotencyKey: "swap_hold:{$swapReference}",
                transactionType: 'escrow_hold',
                description: "42/58 swap split with virtual escrow hold for {$swapReference}",
                lines: [
                    [
                        'account_code' => LedgerService::PAYMENT_CLEARING_CODE,
                        'type' => EntryType::Debit,
                        'amount' => $split['payment_amount'],
                    ],
                    [
                        'account_code' => LedgerService::COMPANY_REVENUE_CODE,
                        'type' => EntryType::Credit,
                        'amount' => $split['company_share'],
                    ],
                    [
                        'account_code' => $escrowLedgerCode,
                        'type' => EntryType::Credit,
                        'amount' => $split['agent_commission'],
                    ],
                ],
                metadata: ['swap_reference' => $swapReference, 'agent_code' => $agent->agent_code],
            );

            /** @var EscrowAccount $escrowAccount */
            $escrowAccount = EscrowAccount::where('agent_id', $agent->id)->lockForUpdate()->firstOrFail();
            $newEscrowBal = MoneyMath::add((string) $escrowAccount->balance, $split['agent_commission']);
            $escrowAccount->update(['balance' => $newEscrowBal]);

            $escrowTx = EscrowTransaction::create([
                'escrow_account_id' => $escrowAccount->id,
                'reference' => "ESC-HOLD-{$swapReference}",
                'idempotency_key' => "escrow_hold:{$swapReference}",
                'swap_reference' => $swapReference,
                'direction' => 'hold',
                'amount' => $split['agent_commission'],
                'balance_after' => $newEscrowBal,
                'status' => 'held',
                'metadata' => ['ledger_tx_uuid' => $ledgerTx->uuid],
            ]);

            /** @var Wallet $wallet */
            $wallet = Wallet::where('agent_id', $agent->id)->lockForUpdate()->firstOrFail();
            $newWalletEscrow = MoneyMath::add((string) $wallet->escrow_balance, $split['agent_commission']);
            $wallet->update(['escrow_balance' => $newWalletEscrow]);

            WalletTransaction::create([
                'wallet_id' => $wallet->id,
                'ledger_transaction_id' => $ledgerTx->id,
                'reference' => "WLT-HOLD-{$swapReference}",
                'bucket' => 'escrow',
                'direction' => 'credit',
                'amount' => $split['agent_commission'],
                'balance_after' => $newWalletEscrow,
                'description' => "Virtual escrow hold for swap {$swapReference}",
            ]);

            return [
                'split' => $split,
                'escrow_transaction' => $escrowTx,
                'escrow_account' => $escrowAccount->fresh(),
            ];
        });
    }

    public function reconcileSwapRecharge(
        Agent $agent,
        string $swapReference,
        string $rechargeReference,
        string $electricityCost,
        ?int $verifiedReadingId,
    ): Reconciliation {
        if (! $verifiedReadingId || $verifiedReadingId <= 0) {
            throw ValidationException::withMessages([
                'verified_reading_id' => 'Cannot reconcile swap escrow without a verified device energy reading.',
            ]);
        }

        $elecCost = MoneyMath::normalize($electricityCost);

        return DB::transaction(function () use (
            $agent,
            $swapReference,
            $rechargeReference,
            $elecCost,
            $verifiedReadingId,
        ): Reconciliation {
            if (
                Reconciliation::where('swap_reference', $swapReference)->exists()
                || Reconciliation::where('recharge_reference', $rechargeReference)->exists()
            ) {
                throw ValidationException::withMessages([
                    'swap_reference' => 'Duplicate reconciliation prevented: swap or recharge already reconciled.',
                ]);
            }

            $accounts = $this->ledgerService->ensureAgentAccounts($agent);
            $escrowLedgerCode = $accounts['escrow_ledger']->code;
            $availableCode = $accounts['available']->code;

            /** @var EscrowAccount $escrowAccount */
            $escrowAccount = EscrowAccount::where('agent_id', $agent->id)->lockForUpdate()->firstOrFail();

            /** @var EscrowTransaction|null $holdTx */
            $holdTx = EscrowTransaction::where('escrow_account_id', $escrowAccount->id)
                ->where('swap_reference', $swapReference)
                ->where('direction', 'hold')
                ->where('status', 'held')
                ->lockForUpdate()
                ->first();

            if (! $holdTx) {
                throw ValidationException::withMessages([
                    'swap_reference' => "No active held escrow found for swap {$swapReference}.",
                ]);
            }

            $grossCommission = MoneyMath::normalize((string) $holdTx->amount);
            $exceedsEscrow = MoneyMath::comp($elecCost, $grossCommission) > 0;

            $deductedFromEscrow = $exceedsEscrow ? $grossCommission : $elecCost;
            $shortfall = $exceedsEscrow ? MoneyMath::sub($elecCost, $grossCommission) : '0.00';
            $netProfit = $exceedsEscrow ? '0.00' : MoneyMath::sub($grossCommission, $elecCost);

            $lines = [];
            if (MoneyMath::isPositive($deductedFromEscrow)) {
                $lines[] = [
                    'account_code' => $escrowLedgerCode,
                    'type' => EntryType::Debit,
                    'amount' => $deductedFromEscrow,
                ];
                $lines[] = [
                    'account_code' => LedgerService::ELECTRICITY_COST_CODE,
                    'type' => EntryType::Credit,
                    'amount' => $deductedFromEscrow,
                ];
            }

            if (MoneyMath::isPositive($netProfit)) {
                $lines[] = [
                    'account_code' => $escrowLedgerCode,
                    'type' => EntryType::Debit,
                    'amount' => $netProfit,
                ];
                $lines[] = [
                    'account_code' => $availableCode,
                    'type' => EntryType::Credit,
                    'amount' => $netProfit,
                ];
            }

            $ledgerTx = $this->ledgerService->post(
                reference: "RECON-{$swapReference}",
                idempotencyKey: "recon:{$swapReference}",
                transactionType: 'escrow_release',
                description: "Swap recharge reconciliation for {$swapReference}",
                lines: $lines,
                metadata: [
                    'swap_reference' => $swapReference,
                    'recharge_reference' => $rechargeReference,
                    'verified_reading_id' => $verifiedReadingId,
                ],
            );

            $newEscrowBal = MoneyMath::sub((string) $escrowAccount->balance, $grossCommission);
            $escrowAccount->update(['balance' => $newEscrowBal]);

            $holdTx->update([
                'status' => $exceedsEscrow ? 'disputed' : 'released',
            ]);

            EscrowTransaction::create([
                'escrow_account_id' => $escrowAccount->id,
                'reference' => "ESC-REL-{$swapReference}",
                'idempotency_key' => "escrow_release:{$swapReference}",
                'swap_reference' => $swapReference,
                'direction' => 'release',
                'amount' => $grossCommission,
                'balance_after' => $newEscrowBal,
                'status' => $exceedsEscrow ? 'disputed' : 'reconciled',
                'metadata' => [
                    'electricity_deducted' => $deductedFromEscrow,
                    'net_profit_released' => $netProfit,
                    'shortfall' => $shortfall,
                ],
            ]);

            /** @var Wallet $wallet */
            $wallet = Wallet::where('agent_id', $agent->id)->lockForUpdate()->firstOrFail();
            $newWalletEscrow = MoneyMath::sub((string) $wallet->escrow_balance, $grossCommission);
            $newWalletAvailable = MoneyMath::add((string) $wallet->available_balance, $netProfit);
            $newTotalEarned = MoneyMath::add((string) $wallet->total_earned, $netProfit);
            $newElecDeducted = MoneyMath::add((string) $wallet->total_electricity_deducted, $deductedFromEscrow);

            $wallet->update([
                'escrow_balance' => $newWalletEscrow,
                'available_balance' => $newWalletAvailable,
                'total_earned' => $newTotalEarned,
                'total_electricity_deducted' => $newElecDeducted,
            ]);

            if (MoneyMath::isPositive($netProfit)) {
                WalletTransaction::create([
                    'wallet_id' => $wallet->id,
                    'ledger_transaction_id' => $ledgerTx->id,
                    'reference' => "WLT-REL-{$swapReference}",
                    'bucket' => 'available',
                    'direction' => 'credit',
                    'amount' => $netProfit,
                    'balance_after' => $newWalletAvailable,
                    'description' => "Net profit released from swap {$swapReference}",
                ]);
            }

            return Reconciliation::create([
                'agent_id' => $agent->id,
                'escrow_transaction_id' => $holdTx->id,
                'swap_reference' => $swapReference,
                'recharge_reference' => $rechargeReference,
                'gross_commission' => $grossCommission,
                'electricity_cost' => $elecCost,
                'net_profit_released' => $netProfit,
                'shortfall_amount' => $shortfall,
                'status' => $exceedsEscrow ? 'manual_review' : 'completed',
                'verified_reading_id' => $verifiedReadingId,
                'notes' => $exceedsEscrow
                    ? "Electricity cost ({$elecCost} TZS) exceeded held escrow ({$grossCommission} TZS)."
                    : null,
                'reconciled_at' => now(),
            ]);
        });
    }
}
