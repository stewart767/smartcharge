<?php

namespace App\Infrastructure\Payments;

use App\Domain\Payments\Models\Payment;
use App\Infrastructure\Payments\Contracts\CardPaymentGatewayInterface;

/**
 * Explicit placeholder adapter: SmartCharge must NEVER pretend card payments are operational
 * until a real PCI-DSS compliant card payment gateway is integrated and tested.
 */
class UnconfiguredCardGatewayAdapter implements CardPaymentGatewayInterface
{
    public function gatewayName(): string
    {
        return 'unconfigured';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function chargeCard(Payment $payment, array $cardContext): array
    {
        return [
            'accepted' => false,
            'status' => 'unconfigured',
            'provider_reference' => null,
            'authorization_code' => null,
            'card_brand' => null,
            'card_last4' => null,
            'message' => 'Card payment provider is not yet integrated or configured. Use Mobile Money or Agent-Assisted Cash.',
        ];
    }
}
