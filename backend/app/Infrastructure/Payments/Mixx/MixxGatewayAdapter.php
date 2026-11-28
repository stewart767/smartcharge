<?php

namespace App\Infrastructure\Payments\Mixx;

use App\Domain\Payments\Models\Payment;
use App\Infrastructure\Payments\Concerns\VerifiesHmacWebhook;
use App\Infrastructure\Payments\Contracts\PaymentGatewayInterface;
use App\Infrastructure\Payments\DTOs\GatewayInitiationResult;
use App\Infrastructure\Payments\DTOs\GatewayRefundResult;
use App\Infrastructure\Payments\DTOs\WebhookParseResult;
use Illuminate\Http\Request;

class MixxGatewayAdapter implements PaymentGatewayInterface
{
    use VerifiesHmacWebhook;

    public function provider(): string
    {
        return 'mixx';
    }

    public function initiatePayment(Payment $payment): GatewayInitiationResult
    {
        return new GatewayInitiationResult(
            accepted: true,
            providerReference: null,
            message: 'Awaiting Mixx by Yas customer push confirmation.',
        );
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $secret = (string) config('payments.providers.mixx.webhook_secret', '');

        return $this->verifyHmac($request, 'X-Mixx-Signature', $secret);
    }

    public function parseWebhook(Request $request): WebhookParseResult
    {
        $data = $request->all();

        return new WebhookParseResult(
            eventId: (string) ($data['event_id'] ?? $data['transaction_id'] ?? ''),
            paymentReference: (string) ($data['reference'] ?? $data['external_reference'] ?? ''),
            providerReference: $data['provider_reference'] ?? $data['transaction_id'] ?? null,
            status: (string) ($data['status'] ?? 'failed'),
            failureReason: $data['failure_reason'] ?? null,
        );
    }

    public function supportsRefunds(): bool
    {
        return false;
    }

    public function refund(Payment $payment, string $amount, string $reason): GatewayRefundResult
    {
        return new GatewayRefundResult(
            accepted: false,
            message: 'Mixx by Yas automated API refunds are not supported; process manual settlement reversal.',
        );
    }
}
