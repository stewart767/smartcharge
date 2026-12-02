import { Link } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import StatCard from '../../Components/StatCard';
import StatusBadge from '../../Components/StatusBadge';

interface StationPoint {
    uuid: string;
    code: string;
    name: string;
    region: string;
    latitude: number;
    longitude: number;
    compliance_status: string;
    operational_status: string;
    safety_status: string;
    ports_count: number;
}

interface DashboardProps {
    stats: {
        total_agents: number;
        active_agents: number;
        pending_agents: number;
        total_customers: number;
        total_stations: number;
        approved_stations: number;
        operational_stations: number;
        offline_stations: number;
        total_charging_ports: number;
        available_charging_ports: number;
        active_devices: number;
        offline_devices: number;
        active_sessions: number;
        completed_sessions: number;
        total_energy_kwh: string;
        total_batteries: number;
        faulted_batteries: number;
        today_revenue_tzs: string;
        total_company_revenue_tzs: string;
        total_agent_commission_tzs: string;
        pending_escrow_tzs: string;
        pending_settlements_tzs: string;
        open_incidents: number;
        compliance_warnings: number;
        network_uptime_pct: number;
    };
    stationMapPoints: StationPoint[];
    recentAgents: Array<{
        uuid: string;
        agent_code: string;
        business_name: string;
        region: string;
        status: string;
        owner_name: string;
        phone: string;
        created_at: string;
    }>;
    recentAuditLogs: Array<{
        uuid: string;
        event: string;
        actor: string;
        created_at: string;
    }>;
    revenueSplit: {
        company: number;
        agent: number;
    };
}

export default function Dashboard({
    stats,
    stationMapPoints,
    recentAgents,
    recentAuditLogs,
    revenueSplit,
}: DashboardProps) {
    return (
        <AdminLayout title="Network Operations Center (NOC)">
            {/* Financial & EWURA Status Banner */}
            <div className="bg-gradient-to-r from-navy-900 to-navy-800 rounded-xl p-5 text-white flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <div className="text-xs uppercase tracking-wider text-smart-400 font-semibold">
                        SmartCharge Tanzania · EV Infrastructure & EWURA 2026 Compliance NOC
                    </div>
                    <div className="text-lg font-semibold mt-1">
                        Revenue Allocation: {revenueSplit.company}% Company / {revenueSplit.agent}% Agent · Network Uptime: {stats.network_uptime_pct}%
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link
                        href="/admin/stations"
                        className="px-3.5 py-2 rounded-lg bg-smart-500 text-navy-950 text-xs font-semibold hover:bg-smart-400"
                    >
                        Manage Stations
                    </Link>
                    <Link
                        href="/admin/compliance"
                        className="px-3.5 py-2 rounded-lg bg-white/10 text-white text-xs font-semibold hover:bg-white/20"
                    >
                        EWURA Compliance ({stats.compliance_warnings} warnings)
                    </Link>
                </div>
            </div>

            {/* Network Users & Infrastructure KPIs */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <Link href="/admin/customers" className="block hover:opacity-95 transition-opacity">
                    <StatCard
                        label="Registered Customers"
                        value={String(stats.total_customers)}
                        subtitle="View all EV riders →"
                        accent="green"
                    />
                </Link>
                <Link href="/admin/agents" className="block hover:opacity-95 transition-opacity">
                    <StatCard
                        label="Station Agents (Active / Total)"
                        value={`${stats.active_agents} / ${stats.total_agents}`}
                        subtitle={`${stats.pending_agents} pending approval →`}
                        accent="amber"
                    />
                </Link>
                <Link href="/admin/stations" className="block hover:opacity-95 transition-opacity">
                    <StatCard
                        label="Stations (Approved / Total)"
                        value={`${stats.approved_stations} / ${stats.total_stations}`}
                        subtitle={`${stats.operational_stations} operational · ${stats.offline_stations} inactive`}
                        accent="green"
                    />
                </Link>
                <StatCard
                    label="Charging Ports (Avail / Total)"
                    value={`${stats.available_charging_ports} / ${stats.total_charging_ports}`}
                    subtitle={`Boxes: ${stats.active_devices} online / ${stats.offline_devices} offline`}
                    accent="navy"
                />
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard
                    label="Energy & Sessions"
                    value={`${stats.total_energy_kwh} kWh`}
                    subtitle={`${stats.active_sessions} active · ${stats.completed_sessions} completed`}
                    accent="green"
                />
                <StatCard
                    label="Compliance & Incidents"
                    value={`${stats.compliance_warnings} / ${stats.open_incidents}`}
                    subtitle={`${stats.faulted_batteries} faulted of ${stats.total_batteries} batteries`}
                    accent="amber"
                />
                <StatCard
                    label="Today's Revenue"
                    value={`TZS ${stats.today_revenue_tzs}`}
                    subtitle="Verified settlements today"
                    accent="green"
                />
                <StatCard
                    label={`Company / Agent (${revenueSplit.company}/${revenueSplit.agent})`}
                    value={`TZS ${stats.total_company_revenue_tzs}`}
                    subtitle={`Agent: TZS ${stats.total_agent_commission_tzs} · Escrow: ${stats.pending_escrow_tzs}`}
                    accent="navy"
                />
            </div>

            {/* Live Station Map Overview */}
            <div className="bg-white rounded-xl border border-slate-200 p-5">
                <div className="flex items-center justify-between mb-4">
                    <div>
                        <h2 className="text-sm font-semibold text-navy-900">Live Charging Network Geo-Registry</h2>
                        <p className="text-xs text-slate-500">
                            Showing GPS-registered stations with EWURA compliance & safety state
                        </p>
                    </div>
                    <Link href="/admin/stations" className="text-xs font-medium text-smart-600 hover:underline">
                        View All Stations
                    </Link>
                </div>
                {stationMapPoints.length === 0 ? (
                    <div className="text-sm text-slate-500 py-6 text-center bg-slate-50 rounded-lg">
                        No GPS-tagged stations registered yet. Register stations under Stations & Ports.
                    </div>
                ) : (
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3">
                        {stationMapPoints.map((st) => (
                            <div
                                key={st.uuid}
                                className="border border-slate-200 rounded-lg p-3.5 flex items-start justify-between gap-2"
                            >
                                <div>
                                    <div className="text-sm font-semibold text-navy-900">{st.name}</div>
                                    <div className="text-xs text-slate-500">
                                        {st.code} · {st.region} · {st.ports_count} ports
                                    </div>
                                    <div className="text-[11px] font-mono text-slate-400 mt-1">
                                        {st.latitude.toFixed(4)}, {st.longitude.toFixed(4)}
                                    </div>
                                </div>
                                <div className="flex flex-col items-end gap-1">
                                    <StatusBadge status={st.compliance_status} />
                                    <span className="text-[11px] text-slate-500">{st.safety_status}</span>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Recent Agents & Audit Trail */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div className="bg-white rounded-xl border border-slate-200 p-5">
                    <div className="flex items-center justify-between mb-4">
                        <h2 className="text-sm font-semibold text-navy-900">Recent Agent Applications</h2>
                        <Link href="/admin/agents" className="text-xs font-medium text-smart-600 hover:underline">
                            Manage Agents
                        </Link>
                    </div>
                    <div className="divide-y divide-slate-100">
                        {recentAgents.map((agent) => (
                            <div key={agent.uuid} className="py-2.5 flex items-center justify-between">
                                <div>
                                    <div className="text-sm font-medium text-navy-900">{agent.business_name}</div>
                                    <div className="text-xs text-slate-500">
                                        {agent.owner_name} · {agent.region} · {agent.phone}
                                    </div>
                                </div>
                                <StatusBadge status={agent.status} />
                            </div>
                        ))}
                    </div>
                </div>

                <div className="bg-white rounded-xl border border-slate-200 p-5">
                    <h2 className="text-sm font-semibold text-navy-900 mb-4">Recent Compliance & Audit Events</h2>
                    <div className="divide-y divide-slate-100">
                        {recentAuditLogs.map((log) => (
                            <div key={log.uuid} className="py-2.5 flex items-center justify-between text-xs">
                                <div>
                                    <span className="font-mono text-navy-900 font-medium">{log.event}</span>
                                    <div className="text-slate-500">by {log.actor}</div>
                                </div>
                                <span className="text-slate-400">{log.created_at}</span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
