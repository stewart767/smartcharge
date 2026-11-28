<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Identity\Models\AuditLog;
use App\Domain\Settlements\Models\PayoutRequest;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(): Response
    {
        $stats = [
            'total_agents' => Agent::count(),
            'active_agents' => Agent::whereIn('status', [AgentStatus::Approved, AgentStatus::Active])->count(),
            'pending_agents' => Agent::where('status', AgentStatus::Pending)->count(),
            'total_customers' => Customer::count(),
            'total_stations' => AgentStation::count(),
            'active_devices' => AgentBox::where('online_status', OnlineStatus::Online)->count(),
            'offline_devices' => AgentBox::where('online_status', OnlineStatus::Offline)->count(),
            'total_company_revenue_tzs' => number_format(
                (float) (LedgerAccount::where('code', LedgerService::COMPANY_REVENUE_CODE)->value('balance') ?? 0),
                2,
            ),
            'total_agent_commission_tzs' => number_format((float) Wallet::sum('total_earned'), 2),
            'pending_settlements_tzs' => number_format(
                (float) PayoutRequest::where('status', 'pending')->sum('amount'),
                2,
            ),
        ];

        $recentAgents = Agent::with('user:id,name,phone')
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (Agent $agent) => [
                'uuid' => $agent->uuid,
                'agent_code' => $agent->agent_code,
                'business_name' => $agent->business_name,
                'region' => $agent->region,
                'status' => $agent->status->value,
                'owner_name' => $agent->user?->name,
                'phone' => $agent->user?->phone,
                'created_at' => $agent->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
            ]);

        $recentAuditLogs = AuditLog::with('user:id,name')
            ->latest('created_at')
            ->limit(6)
            ->get()
            ->map(fn (AuditLog $log) => [
                'uuid' => $log->uuid,
                'event' => $log->event,
                'actor' => $log->user?->name ?? 'System',
                'created_at' => $log->created_at?->timezone(config('smartcharge.display_timezone'))->format('Y-m-d H:i'),
            ]);

        return Inertia::render('Admin/Dashboard', [
            'stats' => $stats,
            'recentAgents' => $recentAgents,
            'recentAuditLogs' => $recentAuditLogs,
            'revenueSplit' => [
                'company' => config('smartcharge.revenue_share.company_percentage'),
                'agent' => config('smartcharge.revenue_share.agent_percentage'),
            ],
        ]);
    }
}
