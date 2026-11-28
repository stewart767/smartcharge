<?php

namespace App\Infrastructure\Payments;

use App\Infrastructure\Payments\Airtel\AirtelMoneyGatewayAdapter;
use App\Infrastructure\Payments\Contracts\PaymentGatewayInterface;
use App\Infrastructure\Payments\Mixx\MixxGatewayAdapter;
use App\Infrastructure\Payments\Mpesa\MpesaGatewayAdapter;
use InvalidArgumentException;

class PaymentGatewayManager
{
    /** @var array<string, PaymentGatewayInterface> */
    private array $gateways = [];

    public function __construct(
        MpesaGatewayAdapter $mpesa,
        MixxGatewayAdapter $mixx,
        AirtelMoneyGatewayAdapter $airtel,
    ) {
        $this->register($mpesa);
        $this->register($mixx);
        $this->register($airtel);
    }

    public function register(PaymentGatewayInterface $gateway): void
    {
        $this->gateways[$gateway->provider()] = $gateway;
    }

    public function resolve(string $provider): PaymentGatewayInterface
    {
        if (! isset($this->gateways[$provider])) {
            throw new InvalidArgumentException("Unsupported mobile money provider: {$provider}");
        }

        return $this->gateways[$provider];
    }
}
