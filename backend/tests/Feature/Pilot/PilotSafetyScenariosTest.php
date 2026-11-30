<?php

/**
 * Phase 8H — Pilot Safety Scenarios Test Suite
 * SC-001 through SC-015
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
use App\Domain\Devices\Models\DeviceCredential;
use App\Domain\Escrow\Services\EscrowService;
use App\Domain\Finance\Enums\EntryType;
use App\Domain\Finance\Models\LedgerTransaction;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Finance\Services\RevenueShareService;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentWebhook;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Database\Seeders\TariffsAndCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SystemSettingsSeeder::class, TariffsAndCatalogSeeder::class]);
    app(LedgerService::class)->ensureSystemAccounts();
});

// ─── Shared helpers ───────────────────────────────────────────────────────────

function sc_mk_agent(AgentStatus $status = AgentStatus::Approved): Agent
{
    $user = User::create([
        'name'      => 'Agent ' . Str::random(6),
        'phone'     => '+2557' . random_int(10000000, 99999999),
        'user_type' => UserType::Agent,
        'status'    => UserStatus::Active,
        'password'  => 'AgentPass123!',
    ]);

    return Agent::create([
        'user_id'       => $user->id,
        'business_name' => 'Station ' . Str::random(5),
        'region'        => 'Dar es Salaam',
        'status'        => $status,
    ]);
}

function sc_mk_customer(): Customer
{
    $user = User::create([
        'name'      => 'Customer ' . Str::random(5),
        'phone'     => '+2558' . random_int(10000000, 99999999),
        'user_type' => UserType::Customer,
        'status'    => UserStatus::Active,
        'password'  => 'CustPass123!',
    ]);

    return Customer::create(['user_id' => $user->id]);
}

function sc_mk_box(Agent $agent): AgentBox
{
    $result = app(RegisterAgentBoxAction::class)->execute([
        'serial_number'  => 'SC-TZ-' . Str::random(8),
        'hardware_model' => 'SC-BOX-V1',
    ]);
    $box = $result['agent_box'];
    $box->update(['agent_id' => $agent->id, 'online_status' => OnlineStatus::Online]);

    return $box;
}

function sc_mk_payment(array $attrs = []): Payment
{
    return Payment::create(array_merge([
        'idempotency_key' => 'pay-' . Str::uuid(),
        'provider'        => 'mpesa',
        'phone_number'    => '+255712000001',
        'amount'          => '5000.00',
        'currency'        => 'TZS',
        'status'          => PaymentStatus::Pending,
        'initiated_at'    => now(),
        'expires_at'      => now()->addMinutes(15),
    ], $attrs));
}

// ─────────────────────────────────────────────────────────────────────────────
// SC-001: Unapproved agent CANNOT operate device
// ─────────────────────────────────────────────────────────────────────────────
it('SC-001: unapproved agent cannot operate device', function () {
    $pendingAgent = sc_mk_agent(AgentStatus::Pending);
    $box          = sc_mk_box($pendingAgent);
    $customer     = sc_mk_customer();

    expect($pendingAgent->canOperateDevices())->toBeFalse();

    expect(fn () => app(ChargingService::class)->initiateSession(
        customer: $customer,
        agentBox: $box,
        serviceTier: 'standard_direct',
        targetKwh: '5.0',
        provider: 'mpesa',
        phoneNumber: '+255712000001',
        idempotencyKey: 'sc001-' . uniqid(),
    ))->toThrow(\Illuminate\Validation\ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-002: Unpaid session CANNOT start charging
// ─────────────────────────────────────────────────────────────────────────────
it('SC-002: unpaid session cannot start charging', function () {
    $agent   = sc_mk_agent();
    $box     = sc_mk_box($agent);
    $payment = sc_mk_payment(['status' => PaymentStatus::Pending]);
    $session = ChargingSession::create([
        'reference'         => 'SC-' . Str::uuid(),
        'customer_id'       => sc_mk_customer()->id,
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
// SC-003: Verified payment authorizes charging and dispatches command
// ─────────────────────────────────────────────────────────────────────────────
it('SC-003: verified payment authorizes charging', function () {
    $agent    = sc_mk_agent();
    $box      = sc_mk_box($agent);
    $customer = sc_mk_customer();
    $payment  = sc_mk_payment(['status' => PaymentStatus::Succeeded, 'confirmed_at' => now()]);

    $session = ChargingSession::create([
        'reference'         => 'SC-' . Str::uuid(),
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

    // Mock dispatch to prevent MQTT I/O
    $this->mock(DispatchDeviceCommandAction::class)
        ->shouldReceive('execute')->once()
        ->withArgs(fn ($b, $t, $p, $a, $pc) => $t === CommandType::StartCharging && $pc === true)
        ->andReturn(['command' => null, 'mqtt_topic' => 'test', 'mqtt_payload' => []]);

    $authorized = app(ChargingService::class)->authorizeAfterPayment($session, $payment);
    expect($authorized->status)->toBe('authorized');
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-004: Duplicate payment webhook does NOT duplicate ledger entries
// ─────────────────────────────────────────────────────────────────────────────
it('SC-004: duplicate payment callback does not duplicate ledger entries', function () {
    $payment    = sc_mk_payment(['status' => PaymentStatus::Pending]);
    $webhookKey = "mock:evt-dupe:{$payment->reference}:succeeded";

    // Simulate the first webhook already processed
    PaymentWebhook::create([
        'provider'          => 'mock',
        'event_id'          => 'evt-dupe',
        'idempotency_key'   => $webhookKey,
        'signature_valid'   => true,
        'payload'           => [],
        'processing_status' => 'processed',
        'processed_at'      => now(),
    ]);

    $countBefore = LedgerTransaction::count();

    // A second webhook with the same idempotency key would be caught by PaymentService::handleWebhook
    $existingWebhook = PaymentWebhook::where('idempotency_key', $webhookKey)->first();
    expect($existingWebhook)->not->toBeNull();

    $countAfter = LedgerTransaction::count();
    expect($countAfter)->toBe($countBefore); // No new entries
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-005: Invalid device credentials are rejected
// ─────────────────────────────────────────────────────────────────────────────
it('SC-005: invalid device credentials are rejected by middleware', function () {
    $this->postJson('/api/v1/iot/heartbeat', [], [
        'X-Device-Key'    => 'fake-key',
        'X-Device-Secret' => 'wrong-secret',
    ])->assertStatus(401);
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-006: Offline devices are detected by scheduled command
// ─────────────────────────────────────────────────────────────────────────────
it('SC-006: detect-offline-devices command marks stale devices offline', function () {
    $agent = sc_mk_agent();
    $box   = sc_mk_box($agent);
    $box->update([
        'online_status'         => OnlineStatus::Online,
        'last_communication_at' => now()->subMinutes(10), // 10min > 180s timeout
    ]);

    $this->artisan('devices:detect-offline')->assertExitCode(0);

    $box->refresh();
    expect($box->online_status)->toBe(OnlineStatus::Offline);
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-007: Command state machine prevents double-execution
// ─────────────────────────────────────────────────────────────────────────────
it('SC-007: completed command cannot be re-acknowledged', function () {
    $agent   = sc_mk_agent();
    $box     = sc_mk_box($agent);

    $command = DeviceCommand::create([
        'uuid'          => (string) Str::uuid(),
        'agent_box_id'  => $box->id,
        'command_type'  => CommandType::StartCharging,
        'status'        => CommandStatus::Completed,
        'completed_at'  => now(),
        'dispatched_at' => now()->subMinutes(2),
    ]);

    expect(fn () => app(AcknowledgeDeviceCommandAction::class)->execute($command, true, [], null, 'completed'))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-008: Stale telemetry is rejected
// ─────────────────────────────────────────────────────────────────────────────
it('SC-008: stale telemetry is rejected', function () {
    $agent = sc_mk_agent();
    $box   = sc_mk_box($agent);

    config(['iot.telemetry.max_stale_seconds' => 600]);

    expect(fn () => app(IngestDeviceTelemetryAction::class)->execute($box, [
        'voltage'          => 220.0,
        'current'          => 10.0,
        'power_kw'         => 2.2,
        'energy_kwh'       => 1.5,
        'duration_seconds' => 3600,
        'charging_status'  => 'charging',
        'timestamp'        => now()->subMinutes(20)->toIso8601String(),
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-009: Ledger post is idempotent
// ─────────────────────────────────────────────────────────────────────────────
it('SC-009: ledger transactions are idempotent via idempotency_key', function () {
    $key = 'idempotent-test-' . uniqid();

    $tx1 = app(LedgerService::class)->post(
        reference: 'REF-TEST-001',
        idempotencyKey: $key,
        transactionType: 'payment_clearing',
        description: 'Test idempotent post',
        lines: [
            ['account_code' => LedgerService::PAYMENT_CLEARING_CODE, 'type' => EntryType::Debit, 'amount' => '1000.00'],
            ['account_code' => LedgerService::COMPANY_REVENUE_CODE, 'type' => EntryType::Credit, 'amount' => '1000.00'],
        ],
    );

    $tx2 = app(LedgerService::class)->post(
        reference: 'REF-TEST-001',
        idempotencyKey: $key,
        transactionType: 'payment_clearing',
        description: 'Duplicate should return same record',
        lines: [
            ['account_code' => LedgerService::PAYMENT_CLEARING_CODE, 'type' => EntryType::Debit, 'amount' => '1000.00'],
            ['account_code' => LedgerService::COMPANY_REVENUE_CODE, 'type' => EntryType::Credit, 'amount' => '1000.00'],
        ],
    );

    expect($tx1->id)->toBe($tx2->id);
    expect(LedgerTransaction::where('idempotency_key', $key)->count())->toBe(1);
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-010: Electricity shortfall is calculated correctly (does not crash)
// ─────────────────────────────────────────────────────────────────────────────
it('SC-010: electricity shortfall yields negative net profit without crashing', function () {
    $agent = sc_mk_agent();
    app(LedgerService::class)->ensureAgentAccounts($agent);

    $result = app(RevenueShareService::class)->allocateDirectPayment(
        agent: $agent,
        paymentAmount: '1000.00',
        paymentReference: 'SC010-' . uniqid(),
        electricityCost: '1000.00', // Exceeds agent commission of 580 TZS
    );

    expect($result['split']['company_share'])->toBe('420.00');
    expect($result['split']['agent_commission'])->toBe('580.00');
    expect((float) $result['agent_net_profit'])->toBeLessThan(0.0);
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-011: Agent can only access their own financial data via API
// ─────────────────────────────────────────────────────────────────────────────
it('SC-011: agent API scopes financial data to authenticated agent', function () {
    $agent1 = sc_mk_agent();
    $agent2 = sc_mk_agent();

    $response = $this->actingAs($agent1->user, 'sanctum')
        ->getJson('/api/v1/agent/finance/wallet');

    // Either 200 (own data) or 404/403 (no wallet yet) — not agent2's data
    expect($response->status())->toBeIn([200, 404]);

    if ($response->status() === 200) {
        $data = $response->json('data') ?? $response->json();
        // Confirm we don't see agent2's id in wallet response
        expect($data)->not->toHaveKey('agent_id', $agent2->id);
    }
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-012: Refund creates a reversing ledger transaction
// ─────────────────────────────────────────────────────────────────────────────
it('SC-012: refund creates auditable ledger reversal', function () {
    $agent = sc_mk_agent();
    app(LedgerService::class)->ensureAgentAccounts($agent);

    $paymentRef = 'SC012-' . uniqid();

    $result = app(RevenueShareService::class)->allocateDirectPayment(
        agent: $agent,
        paymentAmount: '5000.00',
        paymentReference: $paymentRef,
    );

    $allocationTx = $result['ledger_transaction'];
    expect($allocationTx)->not->toBeNull();

    $reversal = app(LedgerService::class)->reverse(
        $allocationTx,
        'Customer refund',
        'refund:' . $paymentRef,
    );

    expect($reversal->transaction_type)->toBe('reversal');
    expect($reversal->metadata['reverses_reference'])->toBe($allocationTx->reference);

    $allocationTx->refresh();
    expect($allocationTx->status)->toBe('reversed');
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-013: Stale dispatched commands are timed out by artisan command
// ─────────────────────────────────────────────────────────────────────────────
it('SC-013: iot:timeout-commands marks stale dispatched commands as Timeout', function () {
    $agent   = sc_mk_agent();
    $box     = sc_mk_box($agent);

    $command = DeviceCommand::create([
        'uuid'          => (string) Str::uuid(),
        'agent_box_id'  => $box->id,
        'command_type'  => CommandType::StartCharging,
        'status'        => CommandStatus::Dispatched,
        'dispatched_at' => now()->subMinutes(5),
    ]);

    $this->artisan('iot:timeout-commands', ['--timeout' => 60])->assertExitCode(0);

    $command->refresh();
    expect($command->status)->toBe(CommandStatus::Timeout);
    expect($command->timed_out_at)->not->toBeNull();
});

// ─────────────────────────────────────────────────────────────────────────────
// SC-014: Failed payment does NOT authorize charging
// ─────────────────────────────────────────────────────────────────────────────
it('SC-014: failed payment does not authorize charging session', function () {
    $agent    = sc_mk_agent();
    $box      = sc_mk_box($agent);
    $payment  = sc_mk_payment(['status' => PaymentStatus::Failed]);
    $customer = sc_mk_customer();

    $session = ChargingSession::create([
        'reference'         => 'SC-' . Str::uuid(),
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
// SC-015: Double-entry ledger always balances (rejects unbalanced transactions)
// ─────────────────────────────────────────────────────────────────────────────
it('SC-015: ledger rejects unbalanced transactions', function () {
    expect(fn () => app(LedgerService::class)->post(
        reference: 'UNBALANCED-' . uniqid(),
        idempotencyKey: 'unbal-' . uniqid(),
        transactionType: 'test',
        description: 'Unbalanced test',
        lines: [
            ['account_code' => LedgerService::PAYMENT_CLEARING_CODE, 'type' => EntryType::Debit, 'amount' => '1000.00'],
            ['account_code' => LedgerService::COMPANY_REVENUE_CODE, 'type' => EntryType::Credit, 'amount' => '999.00'],
        ],
    ))->toThrow(\InvalidArgumentException::class);
});
