<?php

namespace App\Providers;

use App\Domain\Agents\Models\Agent;
use App\Domain\Identity\Policies\AgentPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Agent::class, AgentPolicy::class);
    }
}
