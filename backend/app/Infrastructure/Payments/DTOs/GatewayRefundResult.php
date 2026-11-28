<?php

namespace App\Infrastructure\Payments\DTOs;

readonly class GatewayRefundResult
{
    public function __construct(
        public bool $accepted,
        public ?string $providerRefundReference = null,
        public ?string $message = null,
    ) {}
}
