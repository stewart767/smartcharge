<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Devices\Actions\AssignAgentBoxAction;
use App\Domain\Devices\Actions\DispatchDeviceCommandAction;
use App\Domain\Devices\Actions\RegisterAgentBoxAction;
use App\Domain\Devices\Enums\CommandType;
use App\Domain\Devices\Models\AgentBox;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AgentBoxController extends Controller
{
    public function index(Request $request): Response
    {
        $onlineStatus = $request->string('online_status')->toString();

        $devices = AgentBox::query()
            ->with(['agent:id,uuid,agent_code,business_name', 'station:id,uuid,name,region'])
            ->when($onlineStatus !== '', fn ($q) => $q->where('online_status', $onlineStatus))
            ->latest()
            ->paginate(15)
            ->through(fn (AgentBox $box) => [
                'uuid' => $box->uuid,
                'serial_number' => $box->serial_number,
                'hardware_model' => $box->hardware_model,
                'firmware_version' => $box->firmware_version,
                'protocol_version' => $box->protocol_version,
                'online_status' => $box->online_status->value,
                'charging_status' => $box->charging_status->value,
                'last_communication_at' => $box->last_communication_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i:s'),
                'agent' => $box->agent ? [
                    'uuid' => $box->agent->uuid,
                    'agent_code' => $box->agent->agent_code,
                    'business_name' => $box->agent->business_name,
                ] : null,
                'station' => $box->station ? [
                    'name' => $box->station->name,
                    'region' => $box->station->region,
                ] : null,
            ]);

        $approvedAgents = Agent::whereIn('status', [AgentStatus::Approved, AgentStatus::Active])
            ->orderBy('business_name')
            ->get(['id', 'uuid', 'agent_code', 'business_name', 'region']);

        return Inertia::render('Admin/Devices/Index', [
            'devices' => $devices,
            'approvedAgents' => $approvedAgents,
            'filters' => ['online_status' => $onlineStatus],
            'provisionedCredentials' => session('provisioned_credentials'),
        ]);
    }

    public function store(Request $request, RegisterAgentBoxAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'serial_number' => ['required', 'string', 'max:80', 'unique:agent_boxes,serial_number'],
            'hardware_model' => ['nullable', 'string', 'max:80'],
            'firmware_version' => ['nullable', 'string', 'max:40'],
            'protocol_version' => ['nullable', 'string', 'max:30'],
        ]);

        $result = $action->execute($validated, $request->user());

        return back()
            ->with('success', "Agent Box {$result['agent_box']->serial_number} registered.")
            ->with('provisioned_credentials', $result['credentials']);
    }

    public function show(AgentBox $agentBox): Response
    {
        $agentBox->load(['agent:id,uuid,agent_code,business_name', 'station:id,name,region']);

        $telemetry = $agentBox->telemetry()
            ->latest('recorded_at')
            ->limit(20)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'voltage' => $t->voltage,
                'current' => $t->current,
                'power_kw' => $t->power_kw,
                'energy_kwh' => $t->energy_kwh,
                'temperature_c' => $t->temperature_c,
                'charging_status' => $t->charging_status,
                'recorded_at' => $t->recorded_at->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i:s'),
            ]);

        $events = $agentBox->events()
            ->latest('occurred_at')
            ->limit(15)
            ->get()
            ->map(fn ($e) => [
                'uuid' => $e->uuid,
                'event_type' => $e->event_type,
                'severity' => $e->severity,
                'message' => $e->message,
                'occurred_at' => $e->occurred_at->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i:s'),
            ]);

        $commands = $agentBox->commands()
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($c) => [
                'uuid' => $c->uuid,
                'command_type' => $c->command_type->value,
                'status' => $c->status->value,
                'dispatched_at' => $c->dispatched_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i:s'),
            ]);

        return Inertia::render('Admin/Devices/Show', [
            'device' => [
                'uuid' => $agentBox->uuid,
                'serial_number' => $agentBox->serial_number,
                'hardware_model' => $agentBox->hardware_model,
                'firmware_version' => $agentBox->firmware_version,
                'protocol_version' => $agentBox->protocol_version,
                'online_status' => $agentBox->online_status->value,
                'charging_status' => $agentBox->charging_status->value,
                'qr_code_payload' => $agentBox->qr_code_payload,
                'agent' => $agentBox->agent,
                'station' => $agentBox->station,
            ],
            'telemetry' => $telemetry,
            'events' => $events,
            'commands' => $commands,
        ]);
    }

    public function assign(AgentBox $agentBox, Request $request, AssignAgentBoxAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'agent_uuid' => ['required', 'exists:agents,uuid'],
        ]);

        $agent = Agent::where('uuid', $validated['agent_uuid'])->firstOrFail();
        $action->execute($agentBox, $agent, null, $request->user());

        return back()->with('success', "Assigned {$agentBox->serial_number} to {$agent->business_name}.");
    }

    public function dispatchCommand(AgentBox $agentBox, Request $request, DispatchDeviceCommandAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'command_type' => ['required', 'in:stop_charging,lock,unlock,status_request,reboot'],
        ]);

        $action->execute(
            $agentBox,
            CommandType::from($validated['command_type']),
            [],
            $request->user(),
            false,
        );

        return back()->with('success', "Command {$validated['command_type']} dispatched.");
    }
}
