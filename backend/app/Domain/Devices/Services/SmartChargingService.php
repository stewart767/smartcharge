<?php

namespace App\Domain\Devices\Services;

use App\Domain\Devices\Actions\DispatchDeviceCommandAction;
use App\Domain\Devices\Enums\CommandType;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Devices\Models\PowerControlCommand;
use App\Domain\Identity\Models\User;
use App\Domain\Stations\Enums\PortStatus;
use App\Domain\Stations\Models\ChargingPort;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SmartChargingService
{
    public const POWER_MODULATION_COMMANDS = [
        'set_power_limit',
        'increase_rate',
        'decrease_rate',
        'demand_response',
    ];

    public function __construct(
        private readonly DispatchDeviceCommandAction $commandAction,
    ) {}

    /**
     * EWURA Section 5.4: Never simulate successful power regulation when connected hardware cannot perform it.
     */
    public function executeControlCommand(
        AgentBox $box,
        User $operator,
        string $commandType,
        array $requestedValue = [],
        ?ChargingPort $port = null,
    ): PowerControlCommand {
        $previousValue = [
            'current_power_limit_kw' => $box->current_power_limit_kw,
            'safety_status' => $box->safety_status,
            'online_status' => $box->online_status->value,
        ];

        if (in_array($commandType, self::POWER_MODULATION_COMMANDS, true) && ! $box->supports_power_control) {
            PowerControlCommand::create([
                'agent_box_id' => $box->id,
                'charging_port_id' => $port?->id,
                'operator_id' => $operator->id,
                'command_type' => $commandType,
                'requested_value' => $requestedValue,
                'previous_value' => $previousValue,
                'execution_result' => 'rejected_unsupported',
                'failure_reason' => 'Connected Agent Box firmware does not support remote power modulation.',
                'executed_at' => now(),
            ]);

            throw ValidationException::withMessages([
                'hardware' => 'Connected Agent Box firmware does not support remote power modulation.',
            ]);
        }

        if (isset($requestedValue['power_limit_kw'])) {
            $limit = (float) $requestedValue['power_limit_kw'];
            $stationMax = $box->station?->max_station_load_kw;
            if ($stationMax !== null && $limit > (float) $stationMax) {
                throw ValidationException::withMessages([
                    'power_limit_kw' => "Requested limit ({$limit} kW) exceeds station max load ({$stationMax} kW).",
                ]);
            }
        }

        return DB::transaction(function () use ($box, $operator, $commandType, $requestedValue, $previousValue, $port): PowerControlCommand {
            $deviceCommand = null;

            if ($commandType === 'emergency_shutdown') {
                $box->update(['safety_status' => 'locked_out']);
                if ($port) {
                    $port->update(['safety_status' => 'locked_out']);
                    $port->transitionStatus(PortStatus::Faulted, 'Emergency shutdown issued by operator');
                }
                $deviceCommand = $this->commandAction->execute(
                    agentBox: $box,
                    commandType: CommandType::StopCharging,
                    payload: ['emergency_shutdown' => true, 'operator_id' => $operator->id],
                    actor: $operator,
                    paymentConfirmed: true,
                );
            } elseif ($commandType === 'maintenance_mode') {
                $box->update(['online_status' => OnlineStatus::Maintenance]);
                if ($port) {
                    $port->transitionStatus(PortStatus::Maintenance, 'Maintenance mode enabled');
                }
            } elseif ($commandType === 'resume_normal') {
                $box->update(['safety_status' => 'safe', 'online_status' => OnlineStatus::Online]);
                if ($port) {
                    $port->update(['safety_status' => 'safe']);
                    $port->transitionStatus(PortStatus::Available, 'Returned to normal operation after clearance');
                }
            } elseif (isset($requestedValue['power_limit_kw'])) {
                $box->update(['current_power_limit_kw' => $requestedValue['power_limit_kw']]);
                if ($port) {
                    $port->update(['max_power_limit_kw' => $requestedValue['power_limit_kw']]);
                }
            }

            return PowerControlCommand::create([
                'agent_box_id' => $box->id,
                'charging_port_id' => $port?->id,
                'device_command_id' => $deviceCommand?->id,
                'operator_id' => $operator->id,
                'command_type' => $commandType,
                'requested_value' => $requestedValue,
                'previous_value' => $previousValue,
                'execution_result' => 'sent',
                'executed_at' => now(),
            ]);
        });
    }
}
