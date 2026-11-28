<?php

namespace App\Domain\Payments\Services;

use App\Domain\Finance\Support\MoneyMath;
use App\Domain\Identity\Models\User;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Events\PaymentFailed;
use App\Domain\Payments\Events\PaymentSucceeded;
use App\Domain\Payments\Models\Payment;
use App\Domain\Payments\Models\PaymentRefund;
use App\Domain\Payments\Models\PaymentWebhook;
use App\Infrastructure\Payments\PaymentGatewayManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gatewayManager,
    ) {}

    public function initiate(array $data): Payment
    {
        $idempotencyKey = (string) $data['idempotency_key'];
        $existing = Payment::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $amount = MoneyMath::normalize((string) $data['amount']);
        if (! MoneyMath::isPositive($amount)) {
            throw ValidationException::withMessages([
                'amount' => 'Payment amount must be greater than zero.',
            ]);
        }

        $gateway = $this->gatewayManager->resolve($data['provider']);

        $payment = Payment::create([
            'idempotency_key' => $idempotencyKey,
            'customer_id' => $data['customer_id'] ?? null,
            'agent_id' => $data['agent_id'] ?? null,
            'payable_type' => $data['payable_type'] ?? null,
            'payable_id' => $data['payable_id'] ?? null,
            'provider' => $data['provider'],
            'phone_number' => $data['phone_number'],
            'amount' => $amount,
            'currency' => config('smartcharge.currency', 'TZS'),
            'status' => PaymentStatus::Initiated,
            'initiated_at' => now(),
            'expires_at' => now()->addMinutes((int) config('payments.payment_expiry_minutes', 15)),
            'metadata' => $data['metadata'] ?? null,
        ]);

        $result = $gateway->initiatePayment($payment);

        $payment->update([
            'status' => $result->accepted ? PaymentStatus::Pending : PaymentStatus::Failed,
            'provider_reference' => $result->providerReference,
            'failure_reason' => $result->accepted ? null : ($result->message ?? 'Gateway initiation rejected'),
        ]);

        return $payment->fresh();
    }

    public function handleWebhook(string $provider, Request $request): array
    {
        $gateway = $this->gatewayManager->resolve($provider);
        $signatureValid = $gateway->verifyWebhookSignature($request);

        if (! $signatureValid) {
            PaymentWebhook::create([
                'provider' => $provider,
                'idempotency_key' => 'invalid:'.$provider.':'.sha1($request->getContent().microtime(true)),
                'signature_valid' => false,
                'payload' => $request->all(),
                'processing_status' => 'failed',
                'error_message' => 'Invalid webhook signature',
            ]);

            return ['accepted' => false, 'status_code' => 401, 'message' => 'Invalid webhook signature.'];
        }

        $parsed = $gateway->parseWebhook($request);
        $webhookKey = "{$provider}:{$parsed->eventId}:{$parsed->paymentReference}:{$parsed->status}";

        $existingWebhook = PaymentWebhook::where('idempotency_key', $webhookKey)->first();
        if ($existingWebhook) {
            return ['accepted' => true, 'status_code' => 200, 'message' => 'Duplicate webhook ignored.'];
        }

        return DB::transaction(function () use ($provider, $request, $parsed, $webhookKey): array {
            $webhook = PaymentWebhook::create([
                'provider' => $provider,
                'event_id' => $parsed->eventId,
                'idempotency_key' => $webhookKey,
                'signature_valid' => true,
                'payload' => $request->all(),
                'processing_status' => 'received',
            ]);

            $payment = Payment::where('reference', $parsed->paymentReference)
                ->lockForUpdate()
                ->first();

            if (! $payment) {
                $webhook->update([
                    'processing_status' => 'ignored',
                    'error_message' => "Payment {$parsed->paymentReference} not found.",
                    'processed_at' => now(),
                ]);

                return ['accepted' => true, 'status_code' => 200, 'message' => 'Payment reference not found; ignored.'];
            }

            if ($payment->status->isTerminal()) {
                $webhook->update(['processing_status' => 'ignored', 'processed_at' => now()]);

                return ['accepted' => true, 'status_code' => 200, 'message' => 'Payment already finalized.'];
            }

            if ($parsed->status === 'succeeded') {
                $payment->update([
                    'status' => PaymentStatus::Succeeded,
                    'provider_reference' => $parsed->providerReference ?? $payment->provider_reference,
                    'confirmed_at' => now(),
                ]);
                PaymentSucceeded::dispatch($payment->fresh());
            } elseif ($parsed->status === 'failed') {
                $reason = $parsed->failureReason ?? 'Provider reported payment failure';
                $payment->update([
                    'status' => PaymentStatus::Failed,
                    'failure_reason' => $reason,
                ]);
                PaymentFailed::dispatch($payment->fresh(), $reason);
            }

            $webhook->update(['processing_status' => 'processed', 'processed_at' => now()]);

            return ['accepted' => true, 'status_code' => 200, 'message' => 'Webhook processed.'];
        });
    }

    public function refund(Payment $payment, string $amount, string $reason, ?User $actor = null): PaymentRefund
    {
        if ($payment->status !== PaymentStatus::Succeeded) {
            throw ValidationException::withMessages([
                'payment' => 'Only succeeded payments can be refunded.',
            ]);
        }

        $gateway = $this->gatewayManager->resolve($payment->provider);
        if (! $gateway->supportsRefunds()) {
            throw ValidationException::withMessages([
                'provider' => "Provider {$payment->provider} does not support automated refunds.",
            ]);
        }

        $refundAmount = MoneyMath::normalize($amount);
        if (MoneyMath::comp($refundAmount, (string) $payment->amount) > 0) {
            throw ValidationException::withMessages([
                'amount' => 'Refund amount cannot exceed original payment.',
            ]);
        }

        return DB::transaction(function () use ($payment, $gateway, $refundAmount, $reason, $actor): PaymentRefund {
            $result = $gateway->refund($payment, $refundAmount, $reason);

            $refund = PaymentRefund::create([
                'payment_id' => $payment->id,
                'amount' => $refundAmount,
                'reason' => $reason,
                'status' => $result->accepted ? 'completed' : 'failed',
                'provider_refund_reference' => $result->providerRefundReference,
                'initiated_by' => $actor?->id,
                'processed_at' => $result->accepted ? now() : null,
            ]);

            if ($result->accepted) {
                $payment->update(['status' => PaymentStatus::Refunded]);
            }

            return $refund;
        });
    }
}
