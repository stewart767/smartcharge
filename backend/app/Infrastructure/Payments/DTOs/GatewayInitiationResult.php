<?php

namespace App\Infrastructure\Payments\DTOs;

readonly class GatewayInitiationResult
{
    public function __construct(
        public bool $accepted,
        public ?string $providerReference = null,
        public ?string $message = null,
        public array $rawResponse = [],
    ) {}
}
