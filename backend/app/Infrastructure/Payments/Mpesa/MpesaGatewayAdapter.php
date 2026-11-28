<?php

namespace App\Infrastructure\Payments\Mpesa;

use App\Domain\Payments\Models\Payment;
use App\Infrastructure\Payments\Concerns\VerifiesHmacWebhook;
use App\Infrastructure\Payments\Contracts\PaymentGatewayInterface;
use App\Infrastructure\Payments\DTOs\GatewayInitiationResult;
use App\Infrastructure\Payments\DTOs\GatewayRefundResult;
use App\Infrastructure\Payments\DTOs\WebhookParseResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class MpesaGatewayAdapter implements PaymentGatewayInterface
{
    use VerifiesHmacWebhook;

    public function provider(): string
    {
        return 'mpesa';
    }

    public function initiatePayment(Payment $payment): GatewayInitiationResult
    {
        $apiKey = (string) config('payments.providers.mpesa.api_key', '');
        $baseUrl = (string) config('payments.providers.mpesa.base_url', '');

        if ($apiKey === '') {
            return new GatewayInitiationResult(
                accepted: true,
                providerReference: null,
                message: 'Awaiting M-Pesa customer STK/USSD confirmation.',
            );
        }

        $response = Http::withToken($apiKey)
            ->timeout(15)
            ->post("{$baseUrl}/ipg/v2/vodacomTZN/c2bPayment/singleStage/", [
                'input_TransactionReference' => $payment->reference,
                'input_CustomerMSISDN' => $payment->phone_number,
                'input_Amount' => (string) $payment->amount,
                'input_ThirdPartyConversationID' => $payment->uuid,
                'input_ServiceProviderCode' => config('payments.providers.mpesa.service_provider_code'),
            ]);

        return new GatewayInitiationResult(
            accepted: $response->successful(),
            providerReference: $response->json('output_TransactionID'),
            message: $response->json('output_ResponseDesc'),
            rawResponse: $response->json() ?? [],
        );
    }

    public function verifyWebhookSignature(Request $request): bool
    {
        $secret = (string) config('payments.providers.mpesa.webhook_secret', '');

        return $this->verifyHmac($request, 'X-Mpesa-Signature', $secret);
    }

    public function parseWebhook(Request $request): WebhookParseResult
    {
        $data = $request->all();

        return new WebhookParseResult(
            eventId: (string) ($data['event_id'] ?? $data['output_TransactionID'] ?? $request->header('X-Event-Id', '')),
            paymentReference: (string) ($data['reference'] ?? $data['input_TransactionReference'] ?? ''),
            providerReference: $data['provider_reference'] ?? $data['output_TransactionID'] ?? null,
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
            providerRefundReference: 'MPESA-REV-'.$payment->reference,
            message: "M-Pesa reversal queued: {$reason}",
        );
    }
}
