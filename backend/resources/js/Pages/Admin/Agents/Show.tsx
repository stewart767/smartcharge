import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';

interface Document {
    id: number;
    document_type: string;
    file_path: string;
    status: string;
    uploaded_at: string;
}

interface WalletTx {
    reference: string;
    bucket: string;
    direction: string;
    amount: string;
    balance_after: string;
    description: string | null;
    created_at: string;
}

interface Device {
    uuid: string;
    serial_number: string;
    hardware_model: string;
    online_status: string;
    charging_status: string;
    is_active: boolean;
}

interface AgentDetail {
    uuid: string;
    agent_code: string;
    business_name: string;
    tin_number: string | null;
    nida_number: string | null;
    region: string;
    district: string | null;
    ward: string | null;
    status: string;
    approved_at: string | null;
    rejection_reason: string | null;
    suspension_reason: string | null;
    owner_name: string | null;
    owner_email: string | null;
    owner_phone: string | null;
    approver_name: string | null;
    created_at: string;
    documents: Document[];
    wallet_balance: string;
    wallet_escrow: string;
}

interface ShowProps {
    agent: AgentDetail;
    devices: Device[];
    recent_transactions: WalletTx[];
}

export default function AgentShow({ agent, devices, recent_transactions }: ShowProps) {
    const handleApprove = () => {
        if (confirm(`Approve agent ${agent.agent_code}?`)) {
            router.post(`/admin/agents/${agent.uuid}/approve`);
        }
    };

    const handleReject = () => {
        const reason = window.prompt('Enter rejection reason:');
        if (reason) {
            router.post(`/admin/agents/${agent.uuid}/reject`, { reason });
        }
    };

    const handleSuspend = () => {
        const reason = window.prompt('Enter suspension reason:');
        if (reason) {
            router.post(`/admin/agents/${agent.uuid}/suspend`, { reason });
        }
    };

    return (
        <AdminLayout title={`Agent: ${agent.business_name}`}>
            <Head title={`Agent ${agent.agent_code}`} />

            {/* Header */}
            <div className="flex items-start justify-between">
                <div>
                    <button
                        onClick={() => router.visit('/admin/agents')}
                        className="text-xs text-slate-500 hover:text-navy-900 mb-2 flex items-center gap-1"
                    >
                        ← Back to Agents
                    </button>
                    <h1 className="text-xl font-bold text-navy-900">{agent.business_name}</h1>
                    <p className="text-sm text-slate-500">{agent.agent_code} · {agent.region}{agent.district ? `, ${agent.district}` : ''}</p>
                </div>
                <div className="flex items-center gap-2">
                    <StatusBadge status={agent.status} />
                    {agent.status === 'pending' && (
                        <>
                            <button onClick={handleApprove} className="px-3 py-1.5 rounded-lg bg-smart-600 hover:bg-smart-700 text-white text-xs font-medium">
                                Approve
                            </button>
                            <button onClick={handleReject} className="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-medium">
                                Reject
                            </button>
                        </>
                    )}
                    {(agent.status === 'approved' || agent.status === 'active') && (
                        <button onClick={handleSuspend} className="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-medium">
                            Suspend
                        </button>
                    )}
                </div>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                {/* Left column */}
                <div className="lg:col-span-2 space-y-6">

                    {/* Identity */}
                    <div className="bg-white rounded-xl border border-slate-200 shadow-xs p-5">
                        <h2 className="text-sm font-semibold text-navy-900 mb-4">Agent Identity</h2>
                        <dl className="grid grid-cols-2 gap-4 text-sm">
                            <div>
                                <dt className="text-xs text-slate-500">Owner Name</dt>
                                <dd className="font-medium text-navy-900">{agent.owner_name ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">Phone</dt>
                                <dd>{agent.owner_phone ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">Email</dt>
                                <dd className="text-slate-700">{agent.owner_email ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">TIN Number</dt>
                                <dd className="font-mono">{agent.tin_number ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">NIDA Number</dt>
                                <dd className="font-mono">{agent.nida_number ?? '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-xs text-slate-500">Ward</dt>
                                <dd>{agent.ward ?? '—'}</dd>
                            </div>
                            {agent.approved_at && (
                                <div>
                                    <dt className="text-xs text-slate-500">Approved At</dt>
                                    <dd>{new Date(agent.approved_at).toLocaleDateString()}</dd>
                                </div>
                            )}
                            {agent.approver_name && (
                                <div>
                                    <dt className="text-xs text-slate-500">Approved By</dt>
                                    <dd>{agent.approver_name}</dd>
                                </div>
                            )}
                            {agent.rejection_reason && (
                                <div className="col-span-2">
                                    <dt className="text-xs text-rose-500">Rejection Reason</dt>
                                    <dd className="text-rose-700">{agent.rejection_reason}</dd>
                                </div>
                            )}
                            {agent.suspension_reason && (
                                <div className="col-span-2">
                                    <dt className="text-xs text-amber-500">Suspension Reason</dt>
                                    <dd className="text-amber-700">{agent.suspension_reason}</dd>
                                </div>
                            )}
                        </dl>
                    </div>

                    {/* Documents */}
                    <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-200">
                            <h2 className="text-sm font-semibold text-navy-900">Submitted Documents</h2>
                        </div>
                        {agent.documents.length === 0 ? (
                            <div className="px-5 py-6 text-center text-xs text-slate-400">No documents uploaded yet.</div>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {agent.documents.map((doc) => (
                                    <li key={doc.id} className="px-5 py-3 flex items-center justify-between text-sm">
                                        <div>
                                            <span className="font-medium text-navy-900 capitalize">{doc.document_type.replace(/_/g, ' ')}</span>
                                            <span className="ml-2 text-xs text-slate-400">{doc.uploaded_at}</span>
                                        </div>
                                        <StatusBadge status={doc.status} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>

                    {/* Assigned Devices */}
                    <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-200">
                            <h2 className="text-sm font-semibold text-navy-900">Assigned Agent Boxes</h2>
                        </div>
                        {devices.length === 0 ? (
                            <div className="px-5 py-6 text-center text-xs text-slate-400">No devices assigned.</div>
                        ) : (
                            <table className="w-full text-left text-sm">
                                <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                    <tr>
                                        <th className="px-5 py-3">Serial</th>
                                        <th className="px-5 py-3">Model</th>
                                        <th className="px-5 py-3">Online</th>
                                        <th className="px-5 py-3">Charging</th>
                                        <th className="px-5 py-3">Active</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {devices.map((d) => (
                                        <tr key={d.uuid} className="hover:bg-slate-50 cursor-pointer" onClick={() => router.visit(`/admin/devices/${d.uuid}`)}>
                                            <td className="px-5 py-3 font-mono text-xs">{d.serial_number}</td>
                                            <td className="px-5 py-3 text-xs">{d.hardware_model}</td>
                                            <td className="px-5 py-3"><StatusBadge status={d.online_status} /></td>
                                            <td className="px-5 py-3"><StatusBadge status={d.charging_status} /></td>
                                            <td className="px-5 py-3">
                                                <span className={`text-xs font-medium ${d.is_active ? 'text-smart-600' : 'text-slate-400'}`}>
                                                    {d.is_active ? 'Yes' : 'No'}
                                                </span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>

                    {/* Recent Transactions */}
                    <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                        <div className="px-5 py-4 border-b border-slate-200">
                            <h2 className="text-sm font-semibold text-navy-900">Recent Wallet Transactions</h2>
                        </div>
                        {recent_transactions.length === 0 ? (
                            <div className="px-5 py-6 text-center text-xs text-slate-400">No transactions yet.</div>
                        ) : (
                            <table className="w-full text-left text-sm">
                                <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                    <tr>
                                        <th className="px-5 py-3">Reference</th>
                                        <th className="px-5 py-3">Bucket / Dir</th>
                                        <th className="px-5 py-3 text-right">Amount (TZS)</th>
                                        <th className="px-5 py-3 text-right">Balance After</th>
                                        <th className="px-5 py-3">Date</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {recent_transactions.map((tx) => (
                                        <tr key={tx.reference}>
                                            <td className="px-5 py-3 font-mono text-xs">{tx.reference}</td>
                                            <td className="px-5 py-3 text-xs capitalize">
                                                {tx.bucket} ·{' '}
                                                <span className={tx.direction === 'credit' ? 'text-smart-600' : 'text-rose-600'}>
                                                    {tx.direction}
                                                </span>
                                            </td>
                                            <td className="px-5 py-3 text-right font-semibold">
                                                {Number(tx.amount).toLocaleString()}
                                            </td>
                                            <td className="px-5 py-3 text-right text-slate-500">
                                                {Number(tx.balance_after).toLocaleString()}
                                            </td>
                                            <td className="px-5 py-3 text-xs text-slate-500">{tx.created_at}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        )}
                    </div>
                </div>

                {/* Right column — Wallet summary */}
                <div className="space-y-4">
                    <div className="bg-white rounded-xl border border-slate-200 shadow-xs p-5">
                        <h2 className="text-sm font-semibold text-navy-900 mb-4">Wallet Summary</h2>
                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs text-slate-500">Available Balance</span>
                                <span className="font-bold text-smart-600 text-lg">
                                    TZS {Number(agent.wallet_balance).toLocaleString()}
                                </span>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-xs text-slate-500">Virtual Escrow</span>
                                <span className="font-semibold text-amber-600">
                                    TZS {Number(agent.wallet_escrow).toLocaleString()}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div className="bg-white rounded-xl border border-slate-200 shadow-xs p-5 text-sm">
                        <h2 className="text-sm font-semibold text-navy-900 mb-3">Registration</h2>
                        <p className="text-xs text-slate-500">Registered</p>
                        <p className="font-medium">{agent.created_at}</p>
                    </div>
                </div>
            </div>
        </AdminLayout>
    );
}
