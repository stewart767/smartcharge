<?php

namespace App\Domain\Agents\Actions;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class SuspendAgentAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(Agent $agent, User $admin, string $reason): Agent
    {
        return DB::transaction(function () use ($agent, $admin, $reason): Agent {
            $oldStatus = $agent->status->value;

            $agent->update([
                'status' => AgentStatus::Suspended,
                'suspended_at' => now(),
                'suspension_reason' => $reason,
            ]);

            $this->auditLogger->log(
                event: 'agent.suspended',
                actor: $admin,
                auditable: $agent,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => AgentStatus::Suspended->value, 'reason' => $reason],
            );

            return $agent->fresh();
        });
    }
}
