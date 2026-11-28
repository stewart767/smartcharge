<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Escrow\Services\EscrowService;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\User;
use App\Domain\Settlements\Services\SettlementService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SystemSettingsSeeder::class]);
});

function makeSwapAgent(): Agent
{
    $user = User::create([
        'name' => 'Swap Agent',
        'phone' => '+2557'.random_int(10000000, 99999999),
        'user_type' => UserType::Agent,
        'status' => UserStatus::Active,
        'password' => 'AgentPass123!',
    ]);

    return Agent::create([
        'user_id' => $user->id,
        'business_name' => 'Dodoma Swap Hub',
        'region' => 'Dodoma',
        'status' => AgentStatus::Approved,
    ]);
}

it('holds swap commission in virtual escrow and releases net profit after verified recharge', function () {
    $agent = makeSwapAgent();
    $escrowService = app(EscrowService::class);

    // Part 8 example: 5,140 TZS -> Company 2,158.80, Agent Escrow 2,981.20
    $hold = $escrowService->holdSwapCommission($agent, '5140.00', 'SWAP-001');

    expect($hold['split']['company_share'])->toBe('2158.80');
    expect($hold['split']['agent_commission'])->toBe('2981.20');

    $wallet = Wallet::where('agent_id', $agent->id)->first();
    expect((string) $wallet->escrow_balance)->toBe('2981.20');
    expect((string) $wallet->available_balance)->toBe('0.00');

    // Recharge electricity cost = 1,714.20 -> Net profit released = 1,267.00
    $reconciliation = $escrowService->reconcileSwapRecharge(
        agent: $agent,
        swapReference: 'SWAP-001',
        rechargeReference: 'RCH-001',
        electricityCost: '1714.20',
        verifiedReadingId: 42,
    );

    expect($reconciliation->status)->toBe('completed');
    expect((string) $reconciliation->net_profit_released)->toBe('1267.00');

    $wallet->refresh();
    expect((string) $wallet->escrow_balance)->toBe('0.00');
    expect((string) $wallet->available_balance)->toBe('1267.00');
});

it('prevents duplicate reconciliation and reconciliation without verified reading', function () {
    $agent = makeSwapAgent();
    $escrowService = app(EscrowService::class);

    $escrowService->holdSwapCommission($agent, '5140.00', 'SWAP-002');

    expect(fn () => $escrowService->reconcileSwapRecharge(
        $agent, 'SWAP-002', 'RCH-002', '1714.20', null
    ))->toThrow(ValidationException::class);

    $escrowService->reconcileSwapRecharge($agent, 'SWAP-002', 'RCH-002', '1714.20', 99);

    expect(fn () => $escrowService->reconcileSwapRecharge(
        $agent, 'SWAP-002', 'RCH-002-DUP', '1714.20', 100
    ))->toThrow(ValidationException::class);
});

it('flags manual review when electricity cost exceeds held escrow', function () {
    $agent = makeSwapAgent();
    $escrowService = app(EscrowService::class);

    $escrowService->holdSwapCommission($agent, '5140.00', 'SWAP-003');

    $reconciliation = $escrowService->reconcileSwapRecharge(
        $agent, 'SWAP-003', 'RCH-003', '3500.00', 101
    );

    expect($reconciliation->status)->toBe('manual_review');
    expect((string) $reconciliation->shortfall_amount)->toBe('518.80');
    expect((string) $reconciliation->net_profit_released)->toBe('0.00');
});

it('processes agent withdrawal request and admin settlement', function () {
    $agent = makeSwapAgent();
    $escrowService = app(EscrowService::class);
    $settlementService = app(SettlementService::class);

    $escrowService->holdSwapCommission($agent, '5140.00', 'SWAP-004');
    $escrowService->reconcileSwapRecharge($agent, 'SWAP-004', 'RCH-004', '1714.20', 105);

    $payout = $settlementService->requestWithdrawal($agent, '1000.00', '+255712000111', 'mpesa');
    expect($payout->status)->toBe('pending');

    $admin = User::create([
        'name' => 'Finance Admin',
        'phone' => '+255700000088',
        'email' => 'finance@smartcharge.co.tz',
        'user_type' => UserType::Admin,
        'status' => UserStatus::Active,
        'password' => 'AdminPass123!',
    ]);
    $admin->roles()->attach(Role::where('slug', 'super-admin')->first());

    $settlement = $settlementService->approveAndSettle($payout, $admin);
    expect((string) $settlement->amount)->toBe('1000.00');

    $wallet = Wallet::where('agent_id', $agent->id)->first();
    expect((string) $wallet->available_balance)->toBe('267.00');
    expect((string) $wallet->total_withdrawn)->toBe('1000.00');

    $settleAccount = LedgerAccount::where('code', LedgerService::SETTLEMENT_CLEARING_CODE)->first();
    expect((string) $settleAccount->balance)->toBe('1000.00');
});
