<?php

namespace App\Infrastructure\Payments\DTOs;

readonly class WebhookParseResult
{
    public function __construct(
        public string $eventId,
        public string $paymentReference,
        public ?string $providerReference,
        public string $status, // succeeded, failed, pending
        public ?string $failureReason = null,
    ) {}
}
