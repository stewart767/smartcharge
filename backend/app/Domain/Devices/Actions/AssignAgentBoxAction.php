<?php

namespace App\Domain\Devices\Actions;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AssignAgentBoxAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(AgentBox $agentBox, Agent $agent, ?AgentStation $station = null, ?User $actor = null): AgentBox
    {
        if (! $agent->canOperateDevices()) {
            throw ValidationException::withMessages([
                'agent_id' => "Agent {$agent->agent_code} is not approved/active and cannot operate commercial devices.",
            ]);
        }

        if ($station && $station->agent_id !== $agent->id) {
            throw ValidationException::withMessages([
                'station_id' => 'Selected station does not belong to the specified agent.',
            ]);
        }

        return DB::transaction(function () use ($agentBox, $agent, $station, $actor): AgentBox {
            $oldValues = [
                'agent_id' => $agentBox->agent_id,
                'station_id' => $agentBox->station_id,
            ];

            $agentBox->update([
                'agent_id' => $agent->id,
                'station_id' => $station?->id,
            ]);

            $this->auditLogger->log(
                event: 'device.assigned',
                actor: $actor,
                auditable: $agentBox,
                oldValues: $oldValues,
                newValues: [
                    'agent_id' => $agent->id,
                    'agent_code' => $agent->agent_code,
                    'station_id' => $station?->id,
                ],
            );

            return $agentBox->fresh(['agent', 'station']);
        });
    }
}
