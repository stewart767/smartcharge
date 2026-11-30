import { Head, Link, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';

interface AgentItem {
    uuid: string;
    agent_code: string;
    business_name: string;
    region: string;
    district: string | null;
    status: string;
    owner_name: string;
    phone: string;
    created_at: string;
}

interface AgentsIndexProps {
    agents: {
        data: AgentItem[];
    };
    filters: {
        status: string;
        region: string;
    };
}

export default function AgentsIndex({ agents, filters }: AgentsIndexProps) {
    const handleApprove = (uuid: string) => {
        router.post(`/admin/agents/${uuid}/approve`);
    };

    const handleReject = (uuid: string) => {
        const reason = window.prompt('Enter rejection reason:');
        if (reason) {
            router.post(`/admin/agents/${uuid}/reject`, { reason });
        }
    };

    const handleSuspend = (uuid: string) => {
        const reason = window.prompt('Enter suspension reason:');
        if (reason) {
            router.post(`/admin/agents/${uuid}/suspend`, { reason });
        }
    };

    const handleFilter = (status: string) => {
        router.get('/admin/agents', { status }, { preserveState: true });
    };

    return (
        <AdminLayout title="Agent Management">
            <Head title="Agents" />

            <div className="flex flex-wrap items-center gap-2">
                {['', 'pending', 'approved', 'active', 'rejected', 'suspended'].map((status) => (
                    <button
                        key={status || 'all'}
                        onClick={() => handleFilter(status)}
                        className={`px-3 py-1.5 rounded-lg text-xs font-medium capitalize border transition-colors ${
                            filters.status === status
                                ? 'bg-navy-900 text-white border-navy-900'
                                : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                        }`}
                    >
                        {status || 'All Agents'}
                    </button>
                ))}
            </div>

            <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-5 py-3 font-medium">Business & Code</th>
                                <th className="px-5 py-3 font-medium">Owner</th>
                                <th className="px-5 py-3 font-medium">Location</th>
                                <th className="px-5 py-3 font-medium">Status</th>
                                <th className="px-5 py-3 font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {agents.data.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="px-5 py-10 text-center text-slate-400">
                                        No agents match the selected filter.
                                    </td>
                                </tr>
                            ) : (
                                agents.data.map((agent) => (
                                    <tr key={agent.uuid} className="hover:bg-slate-50">
                                        <td className="px-5 py-4">
                                            <Link
                                                href={`/admin/agents/${agent.uuid}`}
                                                className="font-semibold text-navy-900 hover:text-smart-600 transition-colors"
                                            >
                                                {agent.business_name}
                                            </Link>
                                            <div className="text-xs text-slate-500">{agent.agent_code}</div>
                                        </td>
                                        <td className="px-5 py-4">
                                            <div className="text-slate-800">{agent.owner_name}</div>
                                            <div className="text-xs text-slate-500">{agent.phone}</div>
                                        </td>
                                        <td className="px-5 py-4 text-slate-600">
                                            {agent.region}
                                            {agent.district ? `, ${agent.district}` : ''}
                                        </td>
                                        <td className="px-5 py-4">
                                            <StatusBadge status={agent.status} />
                                        </td>
                                        <td className="px-5 py-4">
                                            <div className="flex items-center gap-2">
                                                <Link
                                                    href={`/admin/agents/${agent.uuid}`}
                                                    className="px-2.5 py-1 rounded-md border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-medium"
                                                >
                                                    View
                                                </Link>
                                                {agent.status === 'pending' && (
                                                    <>
                                                        <button
                                                            onClick={() => handleApprove(agent.uuid)}
                                                            className="px-2.5 py-1 rounded-md bg-smart-600 hover:bg-smart-700 text-white text-xs font-medium"
                                                        >
                                                            Approve
                                                        </button>
                                                        <button
                                                            onClick={() => handleReject(agent.uuid)}
                                                            className="px-2.5 py-1 rounded-md bg-rose-600 hover:bg-rose-700 text-white text-xs font-medium"
                                                        >
                                                            Reject
                                                        </button>
                                                    </>
                                                )}
                                                {(agent.status === 'approved' || agent.status === 'active') && (
                                                    <button
                                                        onClick={() => handleSuspend(agent.uuid)}
                                                        className="px-2.5 py-1 rounded-md bg-amber-600 hover:bg-amber-700 text-white text-xs font-medium"
                                                    >
                                                        Suspend
                                                    </button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AdminLayout>
    );
}
