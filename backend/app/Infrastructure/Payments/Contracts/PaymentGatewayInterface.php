<?php

namespace App\Infrastructure\Payments\Contracts;

use App\Domain\Payments\Models\Payment;
use App\Infrastructure\Payments\DTOs\GatewayInitiationResult;
use App\Infrastructure\Payments\DTOs\GatewayRefundResult;
use App\Infrastructure\Payments\DTOs\WebhookParseResult;
use Illuminate\Http\Request;

interface PaymentGatewayInterface
{
    public function provider(): string;

    public function initiatePayment(Payment $payment): GatewayInitiationResult;

    public function verifyWebhookSignature(Request $request): bool;

    public function parseWebhook(Request $request): WebhookParseResult;

    public function supportsRefunds(): bool;

    public function refund(Payment $payment, string $amount, string $reason): GatewayRefundResult;
}
