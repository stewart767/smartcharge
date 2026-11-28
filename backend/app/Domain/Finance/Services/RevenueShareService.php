<?php

namespace App\Domain\Finance\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Finance\Enums\EntryType;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Models\WalletTransaction;
use App\Domain\Finance\Support\MoneyMath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RevenueShareService
{
    public function __construct(
        private readonly LedgerService $ledgerService,
    ) {}

    public function getCompanyPercentage(): string
    {
        $dbValue = DB::table('system_settings')
            ->where('key', 'revenue_share.company_percentage')
            ->value('value');

        return MoneyMath::normalize($dbValue ?? config('smartcharge.revenue_share.company_percentage', '42.00'));
    }

    public function getAgentPercentage(): string
    {
        $dbValue = DB::table('system_settings')
            ->where('key', 'revenue_share.agent_percentage')
            ->value('value');

        return MoneyMath::normalize($dbValue ?? config('smartcharge.revenue_share.agent_percentage', '58.00'));
    }

    /**
     * @return array{payment_amount: string, company_share: string, agent_commission: string}
     */
    public function calculateSplit(string $paymentAmount): array
    {
        $total = MoneyMath::normalize($paymentAmount);
        $companyPct = $this->getCompanyPercentage();

        $companyShare = MoneyMath::percentage($total, $companyPct);
        // Remainder guarantees company_share + agent_commission === paymentAmount to the cent
        $agentCommission = MoneyMath::sub($total, $companyShare);

        return [
            'payment_amount' => $total,
            'company_share' => $companyShare,
            'agent_commission' => $agentCommission,
        ];
    }

    public function allocateDirectPayment(
        Agent $agent,
        string $paymentAmount,
        string $paymentReference,
        string $electricityCost = '0.00',
    ): array {
        $split = $this->calculateSplit($paymentAmount);
        $elecCost = MoneyMath::normalize($electricityCost);

        return DB::transaction(function () use ($agent, $split, $paymentReference, $elecCost): array {
            $accounts = $this->ledgerService->ensureAgentAccounts($agent);
            $availableCode = $accounts['available']->code;

            /** @var Wallet $wallet */
            $wallet = Wallet::where('agent_id', $agent->id)->lockForUpdate()->firstOrFail();

            $existingWalletTx = WalletTransaction::where('reference', "WLT-ALLOC-{$paymentReference}")->first();
            if ($existingWalletTx) {
                return [
                    'split' => $split,
                    'electricity_cost' => $elecCost,
                    'agent_net_profit' => MoneyMath::sub($split['agent_commission'], $elecCost),
                    'ledger_transaction' => $existingWalletTx->ledger_transaction_id
                        ? \App\Domain\Finance\Models\LedgerTransaction::find($existingWalletTx->ledger_transaction_id)
                        : null,
                    'wallet' => $wallet,
                ];
            }

            $allocationTx = $this->ledgerService->post(
                reference: "ALLOC-{$paymentReference}",
                idempotencyKey: "alloc:{$paymentReference}",
                transactionType: 'payment_allocation',
                description: "42/58 revenue allocation for {$paymentReference}",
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
                        'account_code' => $availableCode,
                        'type' => EntryType::Credit,
                        'amount' => $split['agent_commission'],
                    ],
                ],
                metadata: ['agent_code' => $agent->agent_code, 'payment_reference' => $paymentReference],
            );

            $newAvailable = MoneyMath::add((string) $wallet->available_balance, $split['agent_commission']);
            $newEarned = MoneyMath::add((string) $wallet->total_earned, $split['agent_commission']);
            $newElecDeducted = (string) $wallet->total_electricity_deducted;

            WalletTransaction::firstOrCreate(
                ['reference' => "WLT-ALLOC-{$paymentReference}"],
                [
                    'wallet_id' => $wallet->id,
                    'ledger_transaction_id' => $allocationTx->id,
                    'bucket' => 'available',
                    'direction' => 'credit',
                    'amount' => $split['agent_commission'],
                    'balance_after' => $newAvailable,
                    'description' => "Commission (58%) for {$paymentReference}",
                ],
            );

            if (MoneyMath::isPositive($elecCost)) {
                $elecTx = $this->ledgerService->post(
                    reference: "ELEC-{$paymentReference}",
                    idempotencyKey: "elec:{$paymentReference}",
                    transactionType: 'electricity_deduction',
                    description: "Electricity cost deduction for {$paymentReference}",
                    lines: [
                        [
                            'account_code' => $availableCode,
                            'type' => EntryType::Debit,
                            'amount' => $elecCost,
                        ],
                        [
                            'account_code' => LedgerService::ELECTRICITY_COST_CODE,
                            'type' => EntryType::Credit,
                            'amount' => $elecCost,
                        ],
                    ],
                );

                $newAvailable = MoneyMath::sub($newAvailable, $elecCost);
                $newElecDeducted = MoneyMath::add($newElecDeducted, $elecCost);

                WalletTransaction::firstOrCreate(
                    ['reference' => "WLT-ELEC-{$paymentReference}"],
                    [
                        'wallet_id' => $wallet->id,
                        'ledger_transaction_id' => $elecTx->id,
                        'bucket' => 'available',
                        'direction' => 'debit',
                        'amount' => $elecCost,
                        'balance_after' => $newAvailable,
                        'description' => "Grid electricity cost for {$paymentReference}",
                    ],
                );
            }

            $wallet->update([
                'available_balance' => $newAvailable,
                'total_earned' => $newEarned,
                'total_electricity_deducted' => $newElecDeducted,
            ]);

            return [
                'split' => $split,
                'electricity_cost' => $elecCost,
                'agent_net_profit' => MoneyMath::sub($split['agent_commission'], $elecCost),
                'ledger_transaction' => $allocationTx,
                'wallet' => $wallet->fresh(),
            ];
        });
    }
}
