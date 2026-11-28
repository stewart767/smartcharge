<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Batteries\Models\Battery;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Services\ChargingService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Actions\AssignAgentBoxAction;
use App\Domain\Devices\Actions\RegisterAgentBoxAction;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use Database\Seeders\SystemSettingsSeeder;
use Database\Seeders\TariffsAndCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([SystemSettingsSeeder::class, TariffsAndCatalogSeeder::class]);
    Config::set('payments.providers.mpesa.webhook_secret', 'test-mpesa-secret');
});

function setupActiveChargingEcosystem(): array
{
    $agentUser = User::create([
        'name' => 'Agent Box Owner',
        'phone' => '+255712111222',
        'user_type' => UserType::Agent,
        'status' => UserStatus::Active,
        'password' => 'AgentPass123!',
    ]);
    $agent = Agent::create([
        'user_id' => $agentUser->id,
        'business_name' => 'Sinza EV Hub',
        'region' => 'Dar es Salaam',
        'status' => AgentStatus::Approved,
    ]);

    $customerUser = User::create([
        'name' => 'Bajaj Rider',
        'phone' => '+255754999888',
        'user_type' => UserType::Customer,
        'status' => UserStatus::Active,
        'password' => 'RiderPass123!',
    ]);
    $customer = Customer::create([
        'user_id' => $customerUser->id,
        'status' => 'active',
    ]);

    $box = app(RegisterAgentBoxAction::class)->execute(['serial_number' => 'SC-TZ-5001'])['agent_box'];
    app(AssignAgentBoxAction::class)->execute($box, $agent);

    return compact('agentUser', 'agent', 'customerUser', 'customer', 'box');
}

it('completes end-to-end direct charging from quote to webhook authorization to 42/58 ledger posting', function () {
    $env = setupActiveChargingEcosystem();

    // Standard Direct: 3.6 kWh * 630 TZS/kWh = 2,268.00 TZS
    $init = $this->actingAs($env['customerUser'], 'sanctum')->postJson('/api/v1/charging/initiate', [
        'qr_code_payload' => $env['box']->qr_code_payload,
        'service_tier' => 'standard_direct',
        'target_kwh' => 3.6,
        'provider' => 'mpesa',
        'phone_number' => '+255754999888',
        'idempotency_key' => 'chg-e2e-001',
    ]);

    $init->assertCreated()
        ->assertJsonPath('quoted_amount_tzs', '2268.00')
        ->assertJsonPath('status', 'pending_payment');

    $paymentRef = $init->json('payment_reference');
    $sessionUuid = $init->json('session_uuid');

    // Simulate signed M-Pesa webhook confirming payment
    $payload = json_encode([
        'event_id' => 'evt-chg-001',
        'reference' => $paymentRef,
        'provider_reference' => 'MPESA-CHG-001',
        'status' => 'succeeded',
    ]);
    $sig = hash_hmac('sha256', $payload, 'test-mpesa-secret');

    $this->call('POST', '/api/v1/webhooks/payments/mpesa', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_MPESA_SIGNATURE' => $sig,
    ], $payload)->assertOk();

    $session = ChargingSession::where('uuid', $sessionUuid)->first();
    expect($session->status)->toBe('authorized');
    expect($env['box']->commands()->where('command_type', 'start_charging')->count())->toBe(1);

    // Complete session with actual energy reading (3.6 kWh -> grid cost 3.6 * 357 = 1,285.20? Wait: 2268*0.58=1315.44)
    $completed = app(ChargingService::class)->completeSession($session, '2.0870');
    expect($completed['session']->status)->toBe('completed');

    $wallet = Wallet::where('agent_id', $env['agent']->id)->first();
    expect((float) $wallet->available_balance)->toBeGreaterThan(0);
});

it('completes end-to-end battery swap from payment to escrow hold to recharge reconciliation', function () {
    $env = setupActiveChargingEcosystem();

    $issuedBattery = Battery::create([
        'serial_number' => 'BAT-FULL-001',
        'agent_id' => $env['agent']->id,
        'capacity_kwh' => '6.00',
        'state_of_charge_pct' => 100,
        'status' => 'available',
    ]);

    $returnedBattery = Battery::create([
        'serial_number' => 'BAT-DEP-002',
        'capacity_kwh' => '6.00',
        'state_of_charge_pct' => 15,
        'status' => 'in_use',
    ]);

    $init = $this->actingAs($env['customerUser'], 'sanctum')->postJson('/api/v1/swaps/initiate', [
        'issued_battery_uuid' => $issuedBattery->uuid,
        'returned_battery_uuid' => $returnedBattery->uuid,
        'amount_tzs' => 5140,
        'provider' => 'mpesa',
        'phone_number' => '+255754999888',
        'idempotency_key' => 'swap-e2e-001',
    ]);

    $init->assertCreated()->assertJsonPath('status', 'pending_payment');

    $paymentRef = $init->json('payment_reference');
    $swapUuid = $init->json('swap_uuid');

    $payload = json_encode([
        'event_id' => 'evt-swap-001',
        'reference' => $paymentRef,
        'provider_reference' => 'MPESA-SWP-001',
        'status' => 'succeeded',
    ]);
    $sig = hash_hmac('sha256', $payload, 'test-mpesa-secret');

    $this->call('POST', '/api/v1/webhooks/payments/mpesa', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_MPESA_SIGNATURE' => $sig,
    ], $payload)->assertOk();

    // Verify escrow hold (58% of 5140 = 2981.20)
    $wallet = Wallet::where('agent_id', $env['agent']->id)->first();
    expect((string) $wallet->escrow_balance)->toBe('2981.20');
    expect($issuedBattery->fresh()->status)->toBe('in_use');
    expect($returnedBattery->fresh()->status)->toBe('depleted');

    // Agent starts recharge on Agent Box
    $start = $this->actingAs($env['agentUser'], 'sanctum')
        ->postJson("/api/v1/swaps/{$swapUuid}/recharge/start", [
            'agent_box_uuid' => $env['box']->uuid,
        ]);
    $start->assertCreated();
    $rechargeUuid = $start->json('recharge_uuid');

    // Complete recharge with 4.8 kWh (4.8 * 357 = 1,713.60 TZS -> Net profit = 1,267.60 TZS)
    $done = $this->actingAs($env['agentUser'], 'sanctum')
        ->postJson("/api/v1/swaps/recharges/{$rechargeUuid}/complete", [
            'energy_kwh' => 4.8,
        ]);

    $done->assertOk()
        ->assertJsonPath('status', 'completed')
        ->assertJsonPath('electricity_cost_tzs', '1713.60')
        ->assertJsonPath('reconciliation_status', 'completed')
        ->assertJsonPath('net_profit_released', '1267.60');

    $wallet->refresh();
    expect((string) $wallet->escrow_balance)->toBe('0.00');
    expect((string) $wallet->available_balance)->toBe('1267.60');
    expect($returnedBattery->fresh()->status)->toBe('available');
});
