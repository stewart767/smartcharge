<?php

/**
 * Phase 8E — End-to-End Charging Workflow Test
 */

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Models\ChargingTariff;
use App\Domain\Charging\Services\ChargingService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Actions\AcknowledgeDeviceCommandAction;
use App\Domain\Devices\Actions\DispatchDeviceCommandAction;
use App\Domain\Devices\Actions\IngestDeviceTelemetryAction;
use App\Domain\Devices\Actions\RegisterAgentBoxAction;
use App\Domain\Devices\Enums\CommandStatus;
use App\Domain\Devices\Enums\CommandType;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceCommand;
use App\Domain\Finance\Models\LedgerTransaction;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use Database\Seeders\SystemSettingsSeeder;
use Database\Seeders\TariffsAndCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([SystemSettingsSeeder::class, TariffsAndCatalogSeeder::class]);
    app(LedgerService::class)->ensureSystemAccounts();
});

// ─── Helpers ─────────────────────────────────────────────────────────────────

function e2e_agent(): Agent
{
    $user = User::create([
        'name'      => 'E2E Agent',
        'phone'     => '+2557' . random_int(10000000, 99999999),
        'user_type' => UserType::Agent,
        'status'    => UserStatus::Active,
        'password'  => 'AgentPass123!',
    ]);

    return Agent::create([
        'user_id'       => $user->id,
        'business_name' => 'E2E Station',
        'region'        => 'Dar es Salaam',
        'status'        => AgentStatus::Approved,
    ]);
}

function e2e_customer(): Customer
{
    $user = User::create([
        'name'      => 'E2E Customer',
        'phone'     => '+2558' . random_int(10000000, 99999999),
        'user_type' => UserType::Customer,
        'status'    => UserStatus::Active,
        'password'  => 'CustPass123!',
    ]);

    return Customer::create(['user_id' => $user->id]);
}

function e2e_box(Agent $agent): array
{
    $result = app(RegisterAgentBoxAction::class)->execute([
        'serial_number'  => 'SC-E2E-' . Str::random(8),
        'hardware_model' => 'SC-BOX-V1',
    ]);
    $result['agent_box']->update(['agent_id' => $agent->id, 'online_status' => OnlineStatus::Online]);

    return $result;
}

function e2e_payment(array $attrs = []): Payment
{
    return Payment::create(array_merge([
        'idempotency_key' => 'pay-' . Str::uuid(),
        'provider'        => 'mpesa',
        'phone_number'    => '+255712000001',
        'amount'          => '8580.00',
        'currency'        => 'TZS',
        'status'          => PaymentStatus::Pending,
        'initiated_at'    => now(),
        'expires_at'      => now()->addMinutes(15),
    ], $attrs));
}

// ─────────────────────────────────────────────────────────────────────────────
// TEST 1: Full E2E charging session happy path
// ─────────────────────────────────────────────────────────────────────────────
it('E2E: complete charging session from payment confirmation to revenue allocation', function () {
    $agent    = e2e_agent();
    $customer = e2e_customer();
    $boxData  = e2e_box($agent);
    $box      = $boxData['agent_box'];

    app(LedgerService::class)->ensureAgentAccounts($agent);

    // Step 1: Payment confirmed (simulates webhook success)
    $payment = e2e_payment([
        'customer_id'  => $customer->id,
        'agent_id'     => $agent->id,
        'status'       => PaymentStatus::Succeeded,
        'confirmed_at' => now(),
        'amount'       => '8580.00',
    ]);

    // Step 2: Create session in pending_payment
    $session = ChargingSession::create([
        'reference'         => 'SC-E2E-' . Str::uuid(),
        'customer_id'       => $customer->id,
        'agent_id'          => $agent->id,
        'agent_box_id'      => $box->id,
        'payment_id'        => $payment->id,
        'tariff_id'         => ChargingTariff::first()->id,
        'service_tier'      => 'standard_direct',
        'target_kwh'        => '4.0000',
        'quoted_amount_tzs' => '8580.00',
        'status'            => 'pending_payment',
    ]);

    // Step 3: Mock command dispatch (no real MQTT broker)
    $this->mock(DispatchDeviceCommandAction::class)
        ->shouldReceive('execute')->once()
        ->withArgs(fn ($b, $t, $p, $a, $pc) => $t === CommandType::StartCharging && $pc === true)
        ->andReturn(['command' => null, 'mqtt_topic' => 'test', 'mqtt_payload' => []]);

    // Step 4: Authorize charging after confirmed payment
    $authorized = app(ChargingService::class)->authorizeAfterPayment($session, $payment);
    expect($authorized->status)->toBe('authorized');

    // Step 5: Device sends telemetry
    $telemetry = app(IngestDeviceTelemetryAction::class)->execute($box, [
        'voltage'          => 220.0,
        'current'          => 15.0,
        'power_kw'         => 3.3,
        'energy_kwh'       => 2.5,
        'duration_seconds' => 2727,
        'charging_status'  => 'charging',
        'timestamp'        => now()->toIso8601String(),
    ]);
    expect($telemetry->energy_kwh)->toBe('2.5000');

    // Step 6: Complete session
    ['session' => $completed, 'allocation' => $allocation] = app(ChargingService::class)
        ->completeSession($authorized->fresh(), '4.0000', [
            'power_kw' => 3.3, 'voltage' => 220.0, 'current' => 15.0,
        ]);

    expect($completed->status)->toBe('completed');
    expect($completed->actual_energy_kwh)->toBe('4.0000');
    expect($completed->ended_at)->not->toBeNull();

    // Step 7: Verify 42/58 revenue split on 8580 TZS
    // Company: 8580 × 0.42 = 3603.60
    // Agent:   8580 × 0.58 = 4976.40
    expect($allocation['split']['company_share'])->toBe('3603.60');
    expect($allocation['split']['agent_commission'])->toBe('4976.40');

    // Step 8: Verify wallet was credited
    $wallet = Wallet::where('agent_id', $agent->id)->first();
    expect($wallet)->not->toBeNull();
    expect((float) $wallet->total_earned)->toBeGreaterThan(0.0);

    // Step 9: Verify ledger has allocation transaction
    $txCount = LedgerTransaction::where('idempotency_key', "alloc:{$payment->reference}")->count();
    expect($txCount)->toBe(1);

    // Step 10: Run completeSession again — should be idempotent (no crash, no duplicate)
    ['session' => $noOp] = app(ChargingService::class)->completeSession($completed->fresh(), '4.0000');
    expect($noOp->status)->toBe('completed');
    expect(LedgerTransaction::where('idempotency_key', "alloc:{$payment->reference}")->count())->toBe(1);
});

// ─────────────────────────────────────────────────────────────────────────────
// TEST 2: Session with unpaid payment cannot be authorized
// ─────────────────────────────────────────────────────────────────────────────
it('E2E: session cannot be authorized with pending payment', function () {
    $agent    = e2e_agent();
    $box      = e2e_box($agent)['agent_box'];
    $customer = e2e_customer();
    $payment  = e2e_payment(['status' => PaymentStatus::Pending]);

    $session = ChargingSession::create([
        'reference'         => 'SC-E2E-' . Str::uuid(),
        'customer_id'       => $customer->id,
        'agent_id'          => $agent->id,
        'agent_box_id'      => $box->id,
        'payment_id'        => $payment->id,
        'tariff_id'         => ChargingTariff::first()->id,
        'service_tier'      => 'standard_direct',
        'target_kwh'        => '5.0000',
        'quoted_amount_tzs' => '5000.00',
        'status'            => 'pending_payment',
    ]);

    expect(fn () => app(ChargingService::class)->authorizeAfterPayment($session, $payment))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// TEST 3: Device command lifecycle through state machine
// ─────────────────────────────────────────────────────────────────────────────
it('E2E: device command follows correct state machine transitions', function () {
    $agent = e2e_agent();
    $box   = e2e_box($agent)['agent_box'];

    $command = DeviceCommand::create([
        'uuid'          => (string) Str::uuid(),
        'agent_box_id'  => $box->id,
        'command_type'  => CommandType::StartCharging,
        'status'        => CommandStatus::Dispatched,
        'dispatched_at' => now(),
    ]);

    $ackAction = app(AcknowledgeDeviceCommandAction::class);

    // Dispatched → Acknowledged
    $acked = $ackAction->execute($command, true, ['received' => true], null, 'acknowledged');
    expect($acked->status)->toBe(CommandStatus::Acknowledged);
    expect($acked->acknowledged_at)->not->toBeNull();

    // Acknowledged → Executing
    $executing = $ackAction->execute($acked, true, ['started' => true], null, 'executing');
    expect($executing->status)->toBe(CommandStatus::Executing);
    expect($executing->executing_at)->not->toBeNull();

    // Executing → Completed
    $completed = $ackAction->execute($executing, true, ['energy_kwh' => '4.0'], null, 'completed');
    expect($completed->status)->toBe(CommandStatus::Completed);
    expect($completed->completed_at)->not->toBeNull();

    // Terminal: further transitions should throw
    expect(fn () => $ackAction->execute($completed, true, [], null, 'acknowledged'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// TEST 4: Stale payments are expired by artisan command
// ─────────────────────────────────────────────────────────────────────────────
it('E2E: payments:expire-stale command expires overdue pending payments', function () {
    $payment = e2e_payment([
        'status'     => PaymentStatus::Pending,
        'expires_at' => now()->subMinutes(20),
    ]);

    $this->artisan('payments:expire-stale')->assertExitCode(0);

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::Expired);
});

// ─────────────────────────────────────────────────────────────────────────────
// TEST 5: Device telemetry updates box online status
// ─────────────────────────────────────────────────────────────────────────────
it('E2E: valid telemetry updates device online_status and charging_status', function () {
    $agent = e2e_agent();
    $box   = e2e_box($agent)['agent_box'];
    $box->update(['online_status' => OnlineStatus::Offline]);

    app(IngestDeviceTelemetryAction::class)->execute($box, [
        'voltage'          => 230.0,
        'current'          => 10.0,
        'power_kw'         => 2.3,
        'energy_kwh'       => 1.0,
        'duration_seconds' => 1800,
        'charging_status'  => 'charging',
        'timestamp'        => now()->toIso8601String(),
    ]);

    $box->refresh();
    expect($box->online_status)->toBe(OnlineStatus::Online);
    expect($box->charging_status->value)->toBe('charging');
});
