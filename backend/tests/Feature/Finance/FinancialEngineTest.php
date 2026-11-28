<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Finance\Enums\EntryType;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Services\RevenueShareService;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(SystemSettingsSeeder::class);
});

function createApprovedAgentForFinance(): Agent
{
    $user = User::create([
        'name' => 'Finance Agent',
        'phone' => '+2557'.random_int(10000000, 99999999),
        'user_type' => UserType::Agent,
        'status' => UserStatus::Active,
        'password' => 'AgentPass123!',
    ]);

    return Agent::create([
        'user_id' => $user->id,
        'business_name' => 'Mwanza EV Station',
        'region' => 'Mwanza',
        'status' => AgentStatus::Approved,
    ]);
}

it('calculates exact 42/58 split and posts balanced double-entry ledger with electricity deduction', function () {
    $agent = createApprovedAgentForFinance();
    $service = app(RevenueShareService::class);

    // Example from spec: Customer pays TZS 5,000, Company = 2,100, Agent = 2,900, Electricity = 1,000, Net = 1,900
    $result = $service->allocateDirectPayment($agent, '5000.00', 'PAY-TEST-001', '1000.00');

    expect($result['split']['company_share'])->toBe('2100.00');
    expect($result['split']['agent_commission'])->toBe('2900.00');
    expect($result['agent_net_profit'])->toBe('1900.00');
    expect((string) $result['wallet']->available_balance)->toBe('1900.00');
    expect((string) $result['wallet']->total_electricity_deducted)->toBe('1000.00');

    $companyAccount = LedgerAccount::where('code', LedgerService::COMPANY_REVENUE_CODE)->first();
    expect((string) $companyAccount->balance)->toBe('2100.00');
});

it('prevents duplicate payment allocation via idempotency', function () {
    $agent = createApprovedAgentForFinance();
    $service = app(RevenueShareService::class);

    $service->allocateDirectPayment($agent, '5000.00', 'PAY-IDEMP-001', '1000.00');
    $second = $service->allocateDirectPayment($agent, '5000.00', 'PAY-IDEMP-001', '1000.00');

    expect((string) $second['wallet']->available_balance)->toBe('1900.00');
});

it('rejects unbalanced ledger transactions', function () {
    $ledger = app(LedgerService::class);
    $ledger->ensureSystemAccounts();

    expect(fn () => $ledger->post(
        reference: 'UNBAL-001',
        idempotencyKey: 'unbal-001',
        transactionType: 'test',
        description: 'Unbalanced test',
        lines: [
            ['account_code' => LedgerService::PAYMENT_CLEARING_CODE, 'type' => EntryType::Debit, 'amount' => '1000.00'],
            ['account_code' => LedgerService::COMPANY_REVENUE_CODE, 'type' => EntryType::Credit, 'amount' => '900.00'],
        ],
    ))->toThrow(InvalidArgumentException::class);
});

it('reverses posted ledger transactions without deleting history', function () {
    $agent = createApprovedAgentForFinance();
    $service = app(RevenueShareService::class);
    $ledger = app(LedgerService::class);

    $result = $service->allocateDirectPayment($agent, '5000.00', 'PAY-REV-001');
    $originalTx = $result['ledger_transaction'];

    $reversal = $ledger->reverse($originalTx, 'Customer refund', 'rev-key-001');

    expect($originalTx->fresh()->status)->toBe('reversed');
    expect($reversal->reverses_transaction_id)->toBe($originalTx->id);

    $companyAccount = LedgerAccount::where('code', LedgerService::COMPANY_REVENUE_CODE)->first();
    expect((string) $companyAccount->balance)->toBe('0.00');
});
