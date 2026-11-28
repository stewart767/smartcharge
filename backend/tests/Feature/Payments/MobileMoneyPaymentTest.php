<?php

use App\Domain\Identity\Enums\UserStatus;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Events\PaymentSucceeded;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentWebhook;
use App\Domain\Payments\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    Config::set('payments.providers.mpesa.webhook_secret', 'test-mpesa-secret');
    Config::set('payments.providers.mixx.webhook_secret', 'test-mixx-secret');
    Config::set('payments.providers.airtel.webhook_secret', 'test-airtel-secret');
});

it('initiates mobile money payments and requires valid webhook signature to succeed', function () {
    Event::fake([PaymentSucceeded::class]);

    $user = User::create([
        'name' => 'Rider One',
        'phone' => '+255712345000',
        'user_type' => UserType::Customer,
        'status' => UserStatus::Active,
        'password' => 'Pass1234!',
    ]);

    $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/payments/initiate', [
        'provider' => 'mpesa',
        'phone_number' => '+255712345000',
        'amount' => 5000,
        'idempotency_key' => 'pay-init-001',
    ]);

    $response->assertCreated()->assertJsonPath('status', 'pending');
    $reference = $response->json('reference');

    $payload = json_encode([
        'event_id' => 'evt-mpesa-001',
        'reference' => $reference,
        'provider_reference' => 'MPESA12345',
        'status' => 'succeeded',
    ]);

    // Invalid signature must be rejected (401)
    $this->call('POST', '/api/v1/webhooks/payments/mpesa', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_MPESA_SIGNATURE' => 'invalid-signature',
    ], $payload)->assertUnauthorized();

    expect(Payment::where('reference', $reference)->first()->status)->toBe(PaymentStatus::Pending);

    // Valid signature transitions payment to succeeded
    $validSig = hash_hmac('sha256', $payload, 'test-mpesa-secret');
    $this->call('POST', '/api/v1/webhooks/payments/mpesa', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_MPESA_SIGNATURE' => $validSig,
    ], $payload)->assertOk();

    $payment = Payment::where('reference', $reference)->first();
    expect($payment->status)->toBe(PaymentStatus::Succeeded);
    expect($payment->provider_reference)->toBe('MPESA12345');
    Event::assertDispatched(PaymentSucceeded::class, 1);

    // Duplicate webhook is ignored idempotently
    $this->call('POST', '/api/v1/webhooks/payments/mpesa', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_MPESA_SIGNATURE' => $validSig,
    ], $payload)->assertOk()->assertJsonPath('message', 'Duplicate webhook ignored.');

    expect(PaymentWebhook::where('signature_valid', true)->count())->toBe(1);
});

it('handles failed payment webhook and processes refund for succeeded payment', function () {
    $service = app(PaymentService::class);

    $failedPayment = $service->initiate([
        'provider' => 'mixx',
        'phone_number' => '+255655111222',
        'amount' => '2268.00',
        'idempotency_key' => 'pay-fail-001',
    ]);

    $failPayload = json_encode([
        'event_id' => 'evt-mixx-fail',
        'reference' => $failedPayment->reference,
        'status' => 'failed',
        'failure_reason' => 'Insufficient balance',
    ]);
    $failSig = hash_hmac('sha256', $failPayload, 'test-mixx-secret');

    $this->call('POST', '/api/v1/webhooks/payments/mixx', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_MIXX_SIGNATURE' => $failSig,
    ], $failPayload)->assertOk();

    expect($failedPayment->fresh()->status)->toBe(PaymentStatus::Failed);

    // Refund test on Airtel Money
    $airtelPay = $service->initiate([
        'provider' => 'airtel',
        'phone_number' => '+255788111222',
        'amount' => '5140.00',
        'idempotency_key' => 'pay-airtel-001',
    ]);

    $okPayload = json_encode([
        'event_id' => 'evt-airtel-ok',
        'reference' => $airtelPay->reference,
        'provider_reference' => 'AIRTEL999',
        'status' => 'succeeded',
    ]);
    $okSig = hash_hmac('sha256', $okPayload, 'test-airtel-secret');

    $this->call('POST', '/api/v1/webhooks/payments/airtel', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_AIRTEL_SIGNATURE' => $okSig,
    ], $okPayload)->assertOk();

    $refund = $service->refund($airtelPay->fresh(), '5140.00', 'Session aborted before start');
    expect($refund->status)->toBe('completed');
    expect($airtelPay->fresh()->status)->toBe(PaymentStatus::Refunded);
});
