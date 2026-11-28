<?php

namespace App\Infrastructure\IoT\Contracts;

use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\DeviceCommand;
use App\Infrastructure\IoT\DTOs\NormalizedTelemetry;

interface DeviceAdapterInterface
{
    public function protocolVersion(): string;

    public function parseTelemetry(AgentBox $device, array $payload): NormalizedTelemetry;

    public function formatCommand(AgentBox $device, DeviceCommand $command): array;
}
