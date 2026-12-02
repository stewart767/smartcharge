<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentStation;
use App\Domain\Batteries\Models\Battery;
use App\Domain\Charging\Models\ChargingSession;
use App\Domain\Compliance\Services\EwuraComplianceService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Devices\Enums\OnlineStatus;
use App\Domain\Devices\Models\AgentBox;
use App\Domain\Finance\Models\LedgerAccount;
use App\Domain\Finance\Models\Wallet;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Identity\Models\AuditLog;
use App\Domain\Incidents\Models\Incident;
use App\Domain\Payments\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use App\Domain\Settlements\Models\PayoutRequest;
use App\Domain\Stations\Enums\ComplianceStatus;
use App\Domain\Stations\Enums\PortStatus;
use App\Domain\Stations\Models\ChargingPort;
use App\Domain\Stations\Services\UptimeAnalyticsService;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(
        EwuraComplianceService $complianceService,
        UptimeAnalyticsService $uptimeService,
    ): Response {
        $complianceSummary = $complianceService->getComplianceDashboardSummary();
        $networkUptime = $uptimeService->calculateNetworkSummary();

        $stats = [
            'total_agents' => Agent::count(),
            'active_agents' => Agent::whereIn('status', [AgentStatus::Approved, AgentStatus::Active])->count(),
            'pending_agents' => Agent::where('status', AgentStatus::Pending)->count(),
            'total_customers' => Customer::count(),
            'total_stations' => AgentStation::count(),
            'approved_stations' => AgentStation::where('compliance_status', ComplianceStatus::Approved)->count(),
            'operational_stations' => AgentStation::where('operational_status', 'operational')->count(),
            'offline_stations' => AgentStation::where('operational_status', '!=', 'operational')->count(),
            'total_charging_ports' => ChargingPort::count(),
            'available_charging_ports' => ChargingPort::where('status', PortStatus::Available)->where('safety_status', 'safe')->count(),
            'active_devices' => AgentBox::where('online_status', OnlineStatus::Online)->count(),
            'offline_devices' => AgentBox::where('online_status', OnlineStatus::Offline)->count(),
            'active_sessions' => ChargingSession::whereIn('status', ['authorized', 'charging'])->count(),
            'completed_sessions' => ChargingSession::where('status', 'completed')->count(),
            'total_energy_kwh' => number_format((float) ChargingSession::where('status', 'completed')->sum('actual_energy_kwh'), 2),
            'total_batteries' => Battery::count(),
            'faulted_batteries' => Battery::whereIn('safety_state', Battery::UNSAFE_STATES)->count(),
            'today_revenue_tzs' => number_format(
                (float) Payment::where('status', PaymentStatus::Succeeded)->whereDate('confirmed_at', today())->sum('amount'),
                2,
            ),
            'total_company_revenue_tzs' => number_format(
                (float) (LedgerAccount::where('code', LedgerService::COMPANY_REVENUE_CODE)->value('balance') ?? 0),
                2,
            ),
            'total_agent_commission_tzs' => number_format((float) Wallet::sum('total_earned'), 2),
            'pending_escrow_tzs' => number_format((float) Wallet::sum('escrow_balance'), 2),
            'pending_settlements_tzs' => number_format(
                (float) PayoutRequest::where('status', 'pending')->sum('amount'),
                2,
            ),
            'open_incidents' => Incident::whereNotIn('status', ['resolved', 'closed'])->count(),
            'compliance_warnings' => $complianceSummary['expired_documents']
                + $complianceSummary['expiring_soon_documents']
                + $complianceSummary['meter_calibration_warnings']
                + $complianceSummary['open_battery_safety_incidents'],
            'network_uptime_pct' => $networkUptime['uptime_pct'],
        ];

        $stationMapPoints = AgentStation::withCount('chargingPorts')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->limit(50)
            ->get()
            ->map(fn (AgentStation $s) => [
                'uuid' => $s->uuid,
                'code' => $s->code,
                'name' => $s->name,
                'region' => $s->region,
                'latitude' => (float) $s->latitude,
                'longitude' => (float) $s->longitude,
                'compliance_status' => $s->compliance_status?->value,
                'operational_status' => $s->operational_status,
                'safety_status' => $s->safety_status,
                'ports_count' => $s->charging_ports_count,
            ]);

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
            'complianceSummary' => $complianceSummary,
            'stationMapPoints' => $stationMapPoints,
            'recentAgents' => $recentAgents,
            'recentAuditLogs' => $recentAuditLogs,
            'revenueSplit' => [
                'company' => config('smartcharge.revenue_share.company_percentage'),
                'agent' => config('smartcharge.revenue_share.agent_percentage'),
            ],
        ]);
    }
}
