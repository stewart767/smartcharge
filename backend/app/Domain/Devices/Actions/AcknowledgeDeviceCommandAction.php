<?php

namespace App\Domain\Devices\Actions;

use App\Domain\Devices\Enums\CommandStatus;
use App\Domain\Devices\Models\DeviceCommand;
use Illuminate\Validation\ValidationException;

class AcknowledgeDeviceCommandAction
{
    public function execute(
        DeviceCommand $command,
        bool $success,
        array $responsePayload = [],
        ?string $errorMessage = null,
        string $newState = 'acknowledged', // 'acknowledged' | 'executing' | 'completed'
    ): DeviceCommand {
        if ($command->status->isTerminal()) {
            throw ValidationException::withMessages([
                'command' => "Command {$command->uuid} is already in terminal state [{$command->status->value}].",
            ]);
        }

        $nextStatus = match (true) {
            ! $success                  => CommandStatus::Failed,
            $newState === 'executing'   => CommandStatus::Executing,
            $newState === 'completed'   => CommandStatus::Completed,
            default                     => CommandStatus::Acknowledged,
        };

        // Validate state machine transition
        if (! $command->status->canTransitionTo($nextStatus)) {
            throw ValidationException::withMessages([
                'command' => "Cannot transition command from [{$command->status->value}] to [{$nextStatus->value}].",
            ]);
        }

        $timestamps = ['acknowledged_at' => now()];
        if ($nextStatus === CommandStatus::Executing) {
            $timestamps['executing_at'] = now();
        } elseif ($nextStatus === CommandStatus::Completed) {
            $timestamps['completed_at'] = now();
        }

        $command->update(array_merge([
            'status'           => $nextStatus,
            'response_payload' => $responsePayload,
            'error_message'    => $errorMessage,
        ], $timestamps));

        return $command->fresh();
    }
}
