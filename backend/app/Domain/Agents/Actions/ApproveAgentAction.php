<?php

namespace App\Domain\Agents\Actions;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class ApproveAgentAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function execute(Agent $agent, User $admin): Agent
    {
        return DB::transaction(function () use ($agent, $admin): Agent {
            $oldStatus = $agent->status->value;

            $agent->update([
                'status' => AgentStatus::Approved,
                'approved_by' => $admin->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

            $this->auditLogger->log(
                event: 'agent.approved',
                actor: $admin,
                auditable: $agent,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => AgentStatus::Approved->value],
            );

            return $agent->fresh();
        });
    }
}
