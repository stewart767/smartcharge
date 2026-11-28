<?php

namespace App\Domain\Devices\Actions;

use App\Domain\Devices\Enums\CommandStatus;
use App\Domain\Devices\Models\DeviceCommand;

class AcknowledgeDeviceCommandAction
{
    public function execute(
        DeviceCommand $command,
        bool $success,
        array $responsePayload = [],
        ?string $errorMessage = null,
    ): DeviceCommand {
        $command->update([
            'status' => $success ? CommandStatus::Acknowledged : CommandStatus::Failed,
            'acknowledged_at' => now(),
            'response_payload' => $responsePayload,
            'error_message' => $errorMessage,
        ]);

        return $command->fresh();
    }
}
