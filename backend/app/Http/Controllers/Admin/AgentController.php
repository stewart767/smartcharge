<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Actions\ApproveAgentAction;
use App\Domain\Agents\Actions\RejectAgentAction;
use App\Domain\Agents\Actions\SuspendAgentAction;
use App\Domain\Agents\Models\Agent;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Finance\Models\WalletTransaction;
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
                'uuid'          => $agent->uuid,
                'agent_code'    => $agent->agent_code,
                'business_name' => $agent->business_name,
                'region'        => $agent->region,
                'district'      => $agent->district,
                'status'        => $agent->status->value,
                'owner_name'    => $agent->user?->name,
                'phone'         => $agent->user?->phone,
                'created_at'    => $agent->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Admin/Agents/Index', [
            'agents'  => $agents,
            'filters' => [
                'status' => $status,
                'region' => $region,
            ],
        ]);
    }

    public function show(Agent $agent): Response
    {
        Gate::authorize('view', $agent);

        $agent->load(['user', 'approver:id,name', 'documents', 'agentBoxes', 'wallet']);

        // Recent wallet transactions
        $wallet = $agent->wallet;
        $recentTransactions = $wallet
            ? WalletTransaction::where('wallet_id', $wallet->id)
                ->latest()
                ->limit(20)
                ->get()
                ->map(fn (WalletTransaction $tx) => [
                    'reference'     => $tx->reference,
                    'bucket'        => $tx->bucket,
                    'direction'     => $tx->direction,
                    'amount'        => $tx->amount,
                    'balance_after' => $tx->balance_after,
                    'description'   => $tx->description,
                    'created_at'    => $tx->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
                ])
            : [];

        // Assigned devices
        $devices = $agent->agentBoxes->map(fn (AgentBox $box) => [
            'uuid'           => $box->uuid,
            'serial_number'  => $box->serial_number,
            'hardware_model' => $box->hardware_model,
            'online_status'  => $box->online_status->value,
            'charging_status'=> $box->charging_status->value,
            'is_active'      => $box->is_active,
        ]);

        return Inertia::render('Admin/Agents/Show', [
            'agent' => [
                'uuid'              => $agent->uuid,
                'agent_code'        => $agent->agent_code,
                'business_name'     => $agent->business_name,
                'tin_number'        => $agent->tin_number,
                'nida_number'       => $agent->nida_number,
                'region'            => $agent->region,
                'district'          => $agent->district,
                'ward'              => $agent->ward,
                'status'            => $agent->status->value,
                'approved_at'       => $agent->approved_at?->timezone(config('smartcharge.display_timezone'))->toIso8601String(),
                'rejection_reason'  => $agent->rejection_reason,
                'suspension_reason' => $agent->suspension_reason,
                'owner_name'        => $agent->user?->name,
                'owner_email'       => $agent->user?->email,
                'owner_phone'       => $agent->user?->phone,
                'approver_name'     => $agent->approver?->name,
                'created_at'        => $agent->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
                'documents'         => $agent->documents->map(fn ($d) => [
                    'id'            => $d->id,
                    'document_type' => $d->document_type,
                    'file_path'     => $d->file_path,
                    'status'        => $d->verification_status ?? 'pending',
                    'uploaded_at'   => $d->created_at?->format('Y-m-d'),
                ]),
                'wallet_balance'    => $wallet?->available_balance ?? '0.00',
                'wallet_escrow'     => $wallet?->escrow_balance ?? '0.00',
            ],
            'devices'              => $devices,
            'recent_transactions'  => $recentTransactions,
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

