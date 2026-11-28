import { Head, Link } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatCard from '@/Components/StatCard';
import StatusBadge from '@/Components/StatusBadge';

interface DashboardProps {
    stats: {
        total_agents: number;
        active_agents: number;
        pending_agents: number;
        total_customers: number;
        total_stations: number;
        active_devices: number;
        offline_devices: number;
        total_company_revenue_tzs: string;
        total_agent_commission_tzs: string;
        pending_settlements_tzs: string;
    };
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
        company: string;
        agent: string;
    };
}

export default function Dashboard({
    stats,
    recentAgents,
    recentAuditLogs,
    revenueSplit,
}: DashboardProps) {
    return (
        <AdminLayout title="Operations & Financial Overview">
            <Head title="Dashboard" />

            {/* Revenue Split Banner */}
            <div className="bg-navy-900 text-white rounded-xl p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div className="text-xs uppercase tracking-wider text-smart-500 font-semibold">
                        Configured Revenue Sharing Model
                    </div>
                    <div className="mt-1 text-base font-medium">
                        Company Net Share: <span className="font-bold text-smart-500">{revenueSplit.company}%</span>
                        {' · '}
                        Agent Gross Commission: <span className="font-bold text-white">{revenueSplit.agent}%</span>
                    </div>
                </div>
                <div className="text-xs text-slate-300">
                    Phase 1 Foundation Active · Identity, RBAC & Agent Onboarding Ready
                </div>
            </div>

            {/* KPI Grid */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <StatCard
                    label="Company Revenue (TZS)"
                    value={`TZS ${stats.total_company_revenue_tzs}`}
                    subtitle="42% platform allocation (Phase 3 ledger)"
                    accent="green"
                />
                <StatCard
                    label="Active Agents"
                    value={stats.active_agents}
                    subtitle={`${stats.pending_agents} pending approval · ${stats.total_agents} total`}
                    accent="navy"
                />
                <StatCard
                    label="Registered Customers"
                    value={stats.total_customers}
                    subtitle="Verified EV & Bajaj riders"
                    accent="navy"
                />
                <StatCard
                    label="Agent Boxes Online"
                    value={stats.active_devices}
                    subtitle={`${stats.offline_devices} offline (Phase 2 IoT)`}
                    accent="amber"
                />
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Recent Agent Applications */}
                <div className="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div className="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
                        <h2 className="text-sm font-semibold text-navy-900">Recent Agent Applications</h2>
                        <Link
                            href="/admin/agents"
                            className="text-xs font-medium text-smart-600 hover:text-smart-700"
                        >
                            View all agents
                        </Link>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr>
                                    <th className="px-5 py-3 font-medium">Agent</th>
                                    <th className="px-5 py-3 font-medium">Region</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                    <th className="px-5 py-3 font-medium">Applied</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {recentAgents.length === 0 ? (
                                    <tr>
                                        <td colSpan={4} className="px-5 py-8 text-center text-slate-400 text-sm">
                                            No agent applications yet.
                                        </td>
                                    </tr>
                                ) : (
                                    recentAgents.map((agent) => (
                                        <tr key={agent.uuid} className="hover:bg-slate-50">
                                            <td className="px-5 py-3.5">
                                                <div className="font-medium text-navy-900">{agent.business_name}</div>
                                                <div className="text-xs text-slate-500">
                                                    {agent.agent_code} · {agent.owner_name} ({agent.phone})
                                                </div>
                                            </td>
                                            <td className="px-5 py-3.5 text-slate-600">{agent.region}</td>
                                            <td className="px-5 py-3.5">
                                                <StatusBadge status={agent.status} />
                                            </td>
                                            <td className="px-5 py-3.5 text-xs text-slate-500">{agent.created_at}</td>
                                        </tr>
                                    ))
                                )}
                            </tbody>
                        </table>
                    </div>
                </div>

                {/* Recent Audit Logs */}
                <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div className="px-5 py-4 border-b border-slate-200">
                        <h2 className="text-sm font-semibold text-navy-900">Security & Audit Feed</h2>
                    </div>
                    <div className="divide-y divide-slate-100">
                        {recentAuditLogs.length === 0 ? (
                            <div className="px-5 py-8 text-center text-slate-400 text-sm">
                                No audit events recorded yet.
                            </div>
                        ) : (
                            recentAuditLogs.map((log) => (
                                <div key={log.uuid} className="px-5 py-3.5">
                                    <div className="text-xs font-semibold text-navy-900">{log.event}</div>
                                    <div className="text-xs text-slate-500 mt-0.5">
                                        {log.actor} · {log.created_at}
                                    </div>
                                </div>
                            ))
                        )}
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
