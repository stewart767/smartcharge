<?php

namespace App\Infrastructure\IoT\DTOs;

use App\Domain\Devices\Enums\ChargingStatus;
use Carbon\CarbonImmutable;

readonly class NormalizedTelemetry
{
    public function __construct(
        public string $voltage,
        public string $current,
        public string $powerKw,
        public string $energyKwh,
        public int $durationSeconds,
        public ?string $temperatureC,
        public ChargingStatus $chargingStatus,
        public CarbonImmutable $recordedAt,
        public array $rawPayload,
    ) {}
}
