<?php

namespace App\Infrastructure\Payments\Contracts;

use App\Domain\Payments\Models\Payment;

interface CardPaymentGatewayInterface
{
    public function gatewayName(): string;

    public function isConfigured(): bool;

    /**
     * @return array{accepted: bool, status: string, provider_reference: ?string, authorization_code: ?string, card_brand: ?string, card_last4: ?string, message: string}
     */
    public function chargeCard(Payment $payment, array $cardContext): array;
}
