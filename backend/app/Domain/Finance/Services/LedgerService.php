<?php

namespace App\Domain\Finance\Services;

use App\Domain\Agents\Models\Agent;
use App\Domain\Escrow\Models\EscrowAccount;
use App\Domain\Finance\Enums\AccountType;
use App\Domain\Finance\Enums\EntryType;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Models\LedgerEntry;
use App\Domain\Finance\Models\LedgerTransaction;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Support\MoneyMath;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class LedgerService
{
    public const string PAYMENT_CLEARING_CODE = 'PAY-CLR-001';

    public const string COMPANY_REVENUE_CODE = 'COMP-REV-001';

    public const string ELECTRICITY_COST_CODE = 'ELEC-COST-001';

    public const string REFUND_REVERSAL_CODE = 'REFUND-001';

    public const string SETTLEMENT_CLEARING_CODE = 'SETTLE-001';

    public function ensureSystemAccounts(): void
    {
        $defaults = [
            [
                'code' => self::PAYMENT_CLEARING_CODE,
                'name' => 'Mobile Money Payment Clearing',
                'account_type' => AccountType::Asset,
                'category' => 'payment_clearing',
            ],
            [
                'code' => self::COMPANY_REVENUE_CODE,
                'name' => 'SmartCharge Company Revenue (42%)',
                'account_type' => AccountType::Revenue,
                'category' => 'company_revenue',
            ],
            [
                'code' => self::ELECTRICITY_COST_CODE,
                'name' => 'Grid Electricity Cost Recovery',
                'account_type' => AccountType::Expense,
                'category' => 'electricity_cost',
            ],
            [
                'code' => self::REFUND_REVERSAL_CODE,
                'name' => 'Refunds & Reversals',
                'account_type' => AccountType::Expense,
                'category' => 'refund_reversal',
            ],
            [
                'code' => self::SETTLEMENT_CLEARING_CODE,
                'name' => 'Agent Payout Settlement Clearing',
                'account_type' => AccountType::Liability,
                'category' => 'settlement',
            ],
        ];

        foreach ($defaults as $item) {
            LedgerAccount::firstOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'account_type' => $item['account_type'],
                    'category' => $item['category'],
                    'currency' => config('smartcharge.currency', 'TZS'),
                    'balance' => '0.00',
                ],
            );
        }
    }

    public function ensureAgentAccounts(Agent $agent): array
    {
        $this->ensureSystemAccounts();

        $commission = LedgerAccount::firstOrCreate(
            ['code' => "AGT-COMM-{$agent->id}"],
            [
                'name' => "Agent Commission - {$agent->agent_code}",
                'account_type' => AccountType::Liability,
                'category' => 'agent_commission',
                'owner_type' => Agent::class,
                'owner_id' => $agent->id,
                'currency' => 'TZS',
                'balance' => '0.00',
            ],
        );

        $available = LedgerAccount::firstOrCreate(
            ['code' => "AGT-AVAIL-{$agent->id}"],
            [
                'name' => "Agent Available Balance - {$agent->agent_code}",
                'account_type' => AccountType::Liability,
                'category' => 'agent_available',
                'owner_type' => Agent::class,
                'owner_id' => $agent->id,
                'currency' => 'TZS',
                'balance' => '0.00',
            ],
        );

        $escrowLedger = LedgerAccount::firstOrCreate(
            ['code' => "AGT-ESCROW-{$agent->id}"],
            [
                'name' => "Agent Virtual Escrow - {$agent->agent_code}",
                'account_type' => AccountType::Liability,
                'category' => 'agent_escrow',
                'owner_type' => Agent::class,
                'owner_id' => $agent->id,
                'currency' => 'TZS',
                'balance' => '0.00',
            ],
        );

        $wallet = Wallet::firstOrCreate(
            ['agent_id' => $agent->id],
            ['currency' => 'TZS'],
        );

        $escrowAccount = EscrowAccount::firstOrCreate(
            ['agent_id' => $agent->id],
            [
                'ledger_account_id' => $escrowLedger->id,
                'balance' => '0.00',
                'status' => 'active',
            ],
        );

        return [
            'commission' => $commission,
            'available' => $available,
            'escrow_ledger' => $escrowLedger,
            'wallet' => $wallet,
            'escrow_account' => $escrowAccount,
        ];
    }

    /**
     * @param  array<int, array{account_code: string, type: EntryType, amount: string}>  $lines
     */
    public function post(
        string $reference,
        string $idempotencyKey,
        string $transactionType,
        string $description,
        array $lines,
        array $metadata = [],
    ): LedgerTransaction {
        $existing = LedgerTransaction::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing->load('entries');
        }

        if (count($lines) < 2) {
            throw new InvalidArgumentException('A double-entry transaction requires at least two entries.');
        }

        $totalDebits = '0.00';
        $totalCredits = '0.00';

        foreach ($lines as $line) {
            $amount = MoneyMath::normalize($line['amount']);
            if (! MoneyMath::isPositive($amount)) {
                throw new InvalidArgumentException('Ledger entry amount must be strictly positive.');
            }
            if ($line['type'] === EntryType::Debit) {
                $totalDebits = MoneyMath::add($totalDebits, $amount);
            } else {
                $totalCredits = MoneyMath::add($totalCredits, $amount);
            }
        }

        if (MoneyMath::comp($totalDebits, $totalCredits) !== 0) {
            throw new InvalidArgumentException(
                "Unbalanced ledger transaction: debits ({$totalDebits}) != credits ({$totalCredits})."
            );
        }

        return DB::transaction(function () use (
            $reference,
            $idempotencyKey,
            $transactionType,
            $description,
            $lines,
            $totalDebits,
            $metadata,
        ): LedgerTransaction {
            $codes = array_values(array_unique(array_column($lines, 'account_code')));
            $accounts = LedgerAccount::whereIn('code', $codes)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('code');

            if ($accounts->count() !== count($codes)) {
                throw new InvalidArgumentException('One or more ledger accounts do not exist.');
            }

            $transaction = LedgerTransaction::create([
                'reference' => $reference,
                'idempotency_key' => $idempotencyKey,
                'transaction_type' => $transactionType,
                'description' => $description,
                'total_amount' => $totalDebits,
                'currency' => config('smartcharge.currency', 'TZS'),
                'status' => 'posted',
                'metadata' => $metadata,
            ]);

            foreach ($lines as $line) {
                /** @var LedgerAccount $account */
                $account = $accounts->get($line['account_code']);
                $amount = MoneyMath::normalize($line['amount']);
                /** @var EntryType $type */
                $type = $line['type'];

                $currentBalance = MoneyMath::normalize((string) $account->balance);
                $addsToBalance = ($account->account_type->isDebitNormal() && $type === EntryType::Debit)
                    || (! $account->account_type->isDebitNormal() && $type === EntryType::Credit);

                $newBalance = $addsToBalance
                    ? MoneyMath::add($currentBalance, $amount)
                    : MoneyMath::sub($currentBalance, $amount);

                $account->update(['balance' => $newBalance]);

                LedgerEntry::create([
                    'ledger_transaction_id' => $transaction->id,
                    'ledger_account_id' => $account->id,
                    'entry_type' => $type,
                    'amount' => $amount,
                    'balance_after' => $newBalance,
                ]);
            }

            return $transaction->load('entries');
        });
    }

    public function reverse(LedgerTransaction $original, string $reason, string $idempotencyKey): LedgerTransaction
    {
        if ($original->status === 'reversed') {
            throw new InvalidArgumentException("Transaction {$original->reference} is already reversed.");
        }

        $original->loadMissing('entries.account');

        $reversalLines = [];
        foreach ($original->entries as $entry) {
            $reversalLines[] = [
                'account_code' => $entry->account->code,
                'type' => $entry->entry_type === EntryType::Debit ? EntryType::Credit : EntryType::Debit,
                'amount' => (string) $entry->amount,
            ];
        }

        return DB::transaction(function () use ($original, $reason, $idempotencyKey, $reversalLines): LedgerTransaction {
            $reversal = $this->post(
                reference: 'REV-'.$original->reference,
                idempotencyKey: $idempotencyKey,
                transactionType: 'reversal',
                description: "Reversal of {$original->reference}: {$reason}",
                lines: $reversalLines,
                metadata: ['reverses_reference' => $original->reference, 'reason' => $reason],
            );

            $reversal->update(['reverses_transaction_id' => $original->id]);
            $original->update(['status' => 'reversed']);

            return $reversal->fresh('entries');
        });
    }
}
