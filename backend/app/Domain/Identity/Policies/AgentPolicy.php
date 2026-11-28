<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Agents\Models\Agent;
use App\Domain\Identity\Models\User;

class AgentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() && $user->hasPermission('agents.view');
    }

    public function view(User $user, Agent $agent): bool
    {
        if ($user->isAdmin() && $user->hasPermission('agents.view')) {
            return true;
        }

        return $user->isAgent() && $agent->user_id === $user->id;
    }

    public function approve(User $user, Agent $agent): bool
    {
        return $user->isAdmin() && $user->hasPermission('agents.approve');
    }

    public function suspend(User $user, Agent $agent): bool
    {
        return $user->isAdmin() && $user->hasPermission('agents.suspend');
    }
}
