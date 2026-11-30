<?php

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Charging\Models\ChargingTariff;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Actions\RegisterAgentBoxAction;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Notifications\Models\FcmToken;
use App\Domain\Notifications\Models\Notification;
use App\Domain\Notifications\Services\NotificationService;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Events\PaymentSucceeded;
use App\Domain\Payments\Models\Payment;
use App\Domain\Settlements\Models\PayoutRequest;
use App\Domain\Subscriptions\Models\SubscriptionPlan;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Database\Seeders\TariffsAndCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        SystemSettingsSeeder::class,
        TariffsAndCatalogSeeder::class,
    ]);
    app(LedgerService::class)->ensureSystemAccounts();
});

function bc_make_agent(): Agent
{
    $user = User::create([
        'name'      => 'Completion Agent',
        'phone'     => '+2557' . random_int(10000000, 99999999),
        'user_type' => UserType::Agent,
        'status'    => UserStatus::Active,
        'password'  => 'AgentPass123!',
    ]);

    return Agent::create([
        'user_id'       => $user->id,
        'business_name' => 'Kariakoo Hub',
        'region'        => 'Dar es Salaam',
        'status'        => AgentStatus::Approved,
    ]);
}

function bc_make_customer(): Customer
{
    $user = User::create([
        'name'      => 'Completion Customer',
        'phone'     => '+2556' . random_int(10000000, 99999999),
        'user_type' => UserType::Customer,
        'status'    => UserStatus::Active,
        'password'  => 'CustPass123!',
    ]);

    return Customer::create(['user_id' => $user->id]);
}

it('returns healthy status from /api/v1/health', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('version', 'v1');
});

it('resets password with valid OTP and revokes existing tokens', function () {
    $customer = bc_make_customer();
    $user     = $customer->user;
    $user->createToken('old-device');

    expect($user->tokens()->count())->toBe(1);

    $otpRes = $this->postJson('/api/v1/auth/otp/send', [
        'phone'   => $user->phone,
        'purpose' => 'password_reset',
    ])->assertOk();

    $code = $otpRes->json('otp_preview');
    expect($code)->not->toBeNull();

    $this->postJson('/api/v1/auth/password/reset', [
        'phone'                 => $user->phone,
        'code'                  => $code,
        'password'              => 'NewSecurePass99!',
        'password_confirmation' => 'NewSecurePass99!',
    ])->assertOk();

    $user->refresh();
    expect(Hash::check('NewSecurePass99!', $user->password))->toBeTrue();
    expect($user->tokens()->count())->toBe(0);
});

it('updates authenticated user profile via PUT /api/v1/auth/me', function () {
    $customer = bc_make_customer();
    $user     = $customer->user;

    $this->actingAs($user, 'sanctum')
        ->putJson('/api/v1/auth/me', [
            'name'  => 'Updated Customer Name',
            'email' => 'updated.customer@smartcharge.co.tz',
        ])
        ->assertOk()
        ->assertJsonPath('user.name', 'Updated Customer Name');

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('customer.uuid', $customer->uuid);
});

it('serves customer charging history, completed receipt, and nearby stations', function () {
    $agent    = bc_make_agent();
    $customer = bc_make_customer();
    $tariff   = ChargingTariff::firstOrFail();

    $box = app(RegisterAgentBoxAction::class)->execute([
        'serial_number'  => 'SC-NEAR-' . Str::random(6),
        'hardware_model' => 'SC-BOX-V1',
    ])['agent_box'];

    $box->update([
        'agent_id'      => $agent->id,
        'online_status' => OnlineStatus::Online,
        'latitude'      => -6.7924,
        'longitude'     => 39.2083,
        'is_active'     => true,
    ]);

    $payment = Payment::create([
        'idempotency_key' => 'rcpt-' . Str::uuid(),
        'customer_id'     => $customer->id,
        'agent_id'        => $agent->id,
        'provider'        => 'mpesa',
        'phone_number'    => $customer->user->phone,
        'amount'          => '15000.00',
        'currency'        => 'TZS',
        'status'          => PaymentStatus::Succeeded,
        'confirmed_at'    => now(),
    ]);

    $session = ChargingSession::create([
        'customer_id'       => $customer->id,
        'agent_id'          => $agent->id,
        'agent_box_id'      => $box->id,
        'tariff_id'         => $tariff->id,
        'payment_id'        => $payment->id,
        'service_tier'      => $tariff->service_tier,
        'target_kwh'        => '10.0000',
        'quoted_amount_tzs' => '15000.00',
        'actual_energy_kwh' => '9.8500',
        'status'            => 'completed',
        'started_at'        => now()->subMinutes(45),
        'ended_at'          => now(),
    ]);

    $this->actingAs($customer->user, 'sanctum')
        ->getJson('/api/v1/customer/sessions')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($customer->user, 'sanctum')
        ->getJson("/api/v1/customer/sessions/{$session->uuid}/receipt")
        ->assertOk()
        ->assertJsonPath('receipt.session_uuid', $session->uuid)
        ->assertJsonPath('receipt.currency', 'TZS');

    $this->actingAs($customer->user, 'sanctum')
        ->getJson('/api/v1/customer/stations/nearby?lat=-6.7920&lng=39.2080&radius_km=5')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.serial_number', $box->serial_number);
});

it('serves agent wallet alias, transactions, devices, sessions, and withdrawal history', function () {
    $agent = bc_make_agent();
    app(LedgerService::class)->ensureAgentAccounts($agent);

    $box = app(RegisterAgentBoxAction::class)->execute([
        'serial_number'  => 'SC-AGT-' . Str::random(6),
        'hardware_model' => 'SC-BOX-V1',
    ])['agent_box'];
    $box->update(['agent_id' => $agent->id, 'is_active' => true]);

    PayoutRequest::create([
        'agent_id'          => $agent->id,
        'amount'            => '5000.00',
        'destination_phone' => '+255712345678',
        'provider'          => 'mpesa',
        'status'            => 'pending',
    ]);

    $this->actingAs($agent->user, 'sanctum')
        ->getJson('/api/v1/agent/finance/wallet')
        ->assertOk()
        ->assertJsonPath('agent_code', $agent->agent_code);

    $this->actingAs($agent->user, 'sanctum')
        ->getJson('/api/v1/agent/finance/transactions')
        ->assertOk();

    $this->actingAs($agent->user, 'sanctum')
        ->getJson('/api/v1/agent/finance/withdrawals')
        ->assertOk()
        ->assertJsonPath('meta.total', 1);

    $this->actingAs($agent->user, 'sanctum')
        ->getJson('/api/v1/agent/devices')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->actingAs($agent->user, 'sanctum')
        ->getJson('/api/v1/agent/sessions')
        ->assertOk();
});

it('registers FCM token, dispatches pending notifications, and marks them read', function () {
    $customer = bc_make_customer();
    $user     = $customer->user;

    $this->actingAs($user, 'sanctum')
        ->postJson('/api/v1/auth/fcm-token', [
            'token'       => 'fcm-test-token-12345',
            'platform'    => 'android',
            'device_name' => 'Tecno Spark',
        ])
        ->assertOk();

    expect(FcmToken::where('user_id', $user->id)->count())->toBe(1);

    $notification = app(NotificationService::class)->send(
        user: $user,
        type: 'payment_confirmed',
        title: 'Payment Confirmed',
        body: 'Your TZS 10,000 payment was confirmed.',
    );

    expect($notification->status)->toBe('pending');

    $this->artisan('notifications:dispatch-pending')->assertSuccessful();

    $notification->refresh();
    expect($notification->status)->toBe('sent');
    expect($notification->sent_at)->not->toBeNull();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/customer/notifications')
        ->assertOk()
        ->assertJsonPath('unread_count', 1);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/customer/notifications/{$notification->id}/read")
        ->assertOk();

    $this->actingAs($user, 'sanctum')
        ->getJson('/api/v1/customer/notifications')
        ->assertOk()
        ->assertJsonPath('unread_count', 0);
});

it('manages agent subscription lifecycle (plans, subscribe, current, cancel)', function () {
    $agent = bc_make_agent();
    $box   = app(RegisterAgentBoxAction::class)->execute([
        'serial_number'  => 'SC-SUB-' . Str::random(6),
        'hardware_model' => 'SC-BOX-V1',
    ])['agent_box'];
    $box->update(['agent_id' => $agent->id]);

    $plan = SubscriptionPlan::firstOrCreate(
        ['code' => 'PILOT-MONTHLY'],
        [
            'name'              => 'Pilot Monthly',
            'monthly_fee_tzs'   => '30000.00',
            'grace_period_days' => 7,
            'is_active'         => true,
        ]
    );

    $this->actingAs($agent->user, 'sanctum')
        ->getJson('/api/v1/subscriptions/plans')
        ->assertOk();

    $subRes = $this->actingAs($agent->user, 'sanctum')
        ->postJson('/api/v1/subscriptions/subscribe', [
            'plan_uuid'      => $plan->uuid,
            'agent_box_uuid' => $box->uuid,
        ])
        ->assertCreated()
        ->assertJsonPath('subscription.status', 'active');

    $subUuid = $subRes->json('subscription.uuid');

    $this->actingAs($agent->user, 'sanctum')
        ->getJson('/api/v1/subscriptions/current')
        ->assertOk()
        ->assertJsonPath('subscription.uuid', $subUuid);

    $this->actingAs($agent->user, 'sanctum')
        ->postJson('/api/v1/subscriptions/cancel', [
            'subscription_uuid' => $subUuid,
        ])
        ->assertOk()
        ->assertJsonPath('subscription.status', 'cancelled');
});

it('queues notifications when PaymentSucceeded event fires', function () {
    $customer = bc_make_customer();
    $agent    = bc_make_agent();

    $payment = Payment::create([
        'idempotency_key' => 'evt-' . Str::uuid(),
        'customer_id'     => $customer->id,
        'agent_id'        => $agent->id,
        'provider'        => 'mpesa',
        'phone_number'    => $customer->user->phone,
        'amount'          => '8000.00',
        'currency'        => 'TZS',
        'status'          => PaymentStatus::Succeeded,
        'confirmed_at'    => now(),
    ]);

    event(new PaymentSucceeded($payment));

    expect(Notification::where('notifiable_id', $customer->user->id)->where('type', 'payment_confirmed')->exists())->toBeTrue();
    expect(Notification::where('notifiable_id', $agent->user->id)->where('type', 'agent_payment_received')->exists())->toBeTrue();
});
