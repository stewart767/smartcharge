<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Actions\ApproveAgentAction;
use App\Domain\Agents\Actions\RejectAgentAction;
use App\Domain\Agents\Actions\SuspendAgentAction;
use App\Domain\Agents\Models\Agent;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AgentController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Agent::class);

        $status = $request->string('status')->toString();
        $region = $request->string('region')->toString();

        $agents = Agent::query()
            ->with('user:id,name,phone,email')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($region !== '', fn ($q) => $q->where('region', $region))
            ->latest()
            ->paginate(15)
            ->through(fn (Agent $agent) => [
                'uuid' => $agent->uuid,
                'agent_code' => $agent->agent_code,
                'business_name' => $agent->business_name,
                'region' => $agent->region,
                'district' => $agent->district,
                'status' => $agent->status->value,
                'owner_name' => $agent->user?->name,
                'phone' => $agent->user?->phone,
                'created_at' => $agent->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Admin/Agents/Index', [
            'agents' => $agents,
            'filters' => [
                'status' => $status,
                'region' => $region,
            ],
        ]);
    }

    public function approve(Agent $agent, Request $request, ApproveAgentAction $action): RedirectResponse
    {
        Gate::authorize('approve', $agent);

        $action->execute($agent, $request->user());

        return back()->with('success', "Agent {$agent->agent_code} approved.");
    }

    public function reject(Agent $agent, Request $request, RejectAgentAction $action): RedirectResponse
    {
        Gate::authorize('approve', $agent);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $action->execute($agent, $request->user(), $validated['reason']);

        return back()->with('success', "Agent {$agent->agent_code} rejected.");
    }

    public function suspend(Agent $agent, Request $request, SuspendAgentAction $action): RedirectResponse
    {
        Gate::authorize('suspend', $agent);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $action->execute($agent, $request->user(), $validated['reason']);

        return back()->with('success', "Agent {$agent->agent_code} suspended.");
    }
}
