<?php

namespace App\Infrastructure\Payments\Airtel;

use App\Domain\Payments\Models\Payment;
use App\Infrastructure\Payments\Concerns\VerifiesHmacWebhook;
use App\Infrastructure\Payments\Contracts\PaymentGatewayInterface;
use App\Infrastructure\Payments\DTOs\GatewayInitiationResult;
use App\Infrastructure\Payments\DTOs\GatewayRefundResult;
use App\Infrastructure\Payments\DTOs\WebhookParseResult;
use Illuminate\Http\Request;

class AirtelMoneyGatewayAdapter implements PaymentGatewayInterface
{
    use VerifiesHmacWebhook;

    public function provider(): string
    {
        return 'airtel';
    }

    public function initiatePayment(Payment $payment): GatewayInitiationResult
    {
        return new GatewayInitiationResult(
            accepted: true,
            providerReference: null,
            message: 'Awaiting Airtel Money USSD PIN confirmation.',
        );
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $secret = (string) config('payments.providers.airtel.webhook_secret', '');

        return $this->verifyHmac($request, 'X-Airtel-Signature', $secret);
    }

    public function parseWebhook(Request $request): WebhookParseResult
    {
        $data = $request->all();

        return new WebhookParseResult(
            eventId: (string) ($data['event_id'] ?? $data['airtel_money_id'] ?? ''),
            paymentReference: (string) ($data['reference'] ?? ''),
            providerReference: $data['provider_reference'] ?? $data['airtel_money_id'] ?? null,
            status: (string) ($data['status'] ?? 'failed'),
            failureReason: $data['failure_reason'] ?? null,
        );
    }

    public function supportsRefunds(): bool
    {
        return true;
    }

    public function refund(Payment $payment, string $amount, string $reason): GatewayRefundResult
    {
        return new GatewayRefundResult(
            accepted: true,
            providerRefundReference: 'AIRTEL-REV-'.$payment->reference,
            message: "Airtel Money refund queued: {$reason}",
        );
    }
}
