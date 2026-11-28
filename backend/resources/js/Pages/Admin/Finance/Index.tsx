import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';

interface FinanceProps {
    accounts: Array<{
        uuid: string;
        code: string;
        name: string;
        account_type: string;
        category: string;
        balance: string;
    }>;
    transactions: Array<{
        uuid: string;
        reference: string;
        transaction_type: string;
        description: string;
        total_amount: string;
        status: string;
        posted_at: string;
    }>;
    payoutRequests: Array<{
        uuid: string;
        reference: string;
        agent_name: string;
        agent_code: string;
        amount: string;
        destination_phone: string;
        provider: string;
        status: string;
        created_at: string;
    }>;
    reconciliations: Array<{
        uuid: string;
        swap_reference: string;
        agent_name: string;
        gross_commission: string;
        electricity_cost: string;
        net_profit_released: string;
        shortfall_amount: string;
        status: string;
    }>;
}

export default function FinanceIndex({
    accounts,
    transactions,
    payoutRequests,
    reconciliations,
}: FinanceProps) {
    const approvePayout = (uuid: string) => {
        router.post(`/admin/settlements/${uuid}/approve`);
    };

    const rejectPayout = (uuid: string) => {
        const reason = window.prompt('Enter rejection reason:');
        if (reason) {
            router.post(`/admin/settlements/${uuid}/reject`, { reason });
        }
    };

    return (
        <AdminLayout title="Financial Ledger, Escrow & Settlements">
            <Head title="Financial Ledger" />

            {/* Ledger Accounts */}
            <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="px-5 py-4 border-b border-slate-200">
                    <h2 className="text-sm font-semibold text-navy-900">Double-Entry Ledger Accounts (TZS)</h2>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-5 py-3">Code</th>
                                <th className="px-5 py-3">Account Name</th>
                                <th className="px-5 py-3">Type</th>
                                <th className="px-5 py-3 text-right">Balance (TZS)</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {accounts.map((acc) => (
                                <tr key={acc.uuid}>
                                    <td className="px-5 py-3 font-mono text-xs text-navy-900">{acc.code}</td>
                                    <td className="px-5 py-3 text-slate-800">{acc.name}</td>
                                    <td className="px-5 py-3 capitalize text-xs text-slate-500">{acc.account_type}</td>
                                    <td className="px-5 py-3 text-right font-semibold text-navy-900">
                                        {Number(acc.balance).toLocaleString()}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Payout & Settlement Queue */}
            <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="px-5 py-4 border-b border-slate-200">
                    <h2 className="text-sm font-semibold text-navy-900">Agent Withdrawal & Settlement Queue</h2>
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-5 py-3">Reference</th>
                                <th className="px-5 py-3">Agent</th>
                                <th className="px-5 py-3">Provider / Phone</th>
                                <th className="px-5 py-3 text-right">Amount (TZS)</th>
                                <th className="px-5 py-3">Status</th>
                                <th className="px-5 py-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {payoutRequests.length === 0 ? (
                                <tr>
                                    <td colSpan={6} className="px-5 py-8 text-center text-slate-400">
                                        No withdrawal requests yet.
                                    </td>
                                </tr>
                            ) : (
                                payoutRequests.map((req) => (
                                    <tr key={req.uuid}>
                                        <td className="px-5 py-3 font-mono text-xs">{req.reference}</td>
                                        <td className="px-5 py-3">
                                            <div className="font-medium text-navy-900">{req.agent_name}</div>
                                            <div className="text-xs text-slate-500">{req.agent_code}</div>
                                        </td>
                                        <td className="px-5 py-3 text-xs uppercase text-slate-600">
                                            {req.provider} · {req.destination_phone}
                                        </td>
                                        <td className="px-5 py-3 text-right font-semibold">
                                            {Number(req.amount).toLocaleString()}
                                        </td>
                                        <td className="px-5 py-3">
                                            <StatusBadge status={req.status} />
                                        </td>
                                        <td className="px-5 py-3">
                                            {req.status === 'pending' && (
                                                <div className="flex gap-2">
                                                    <button
                                                        onClick={() => approvePayout(req.uuid)}
                                                        className="px-2.5 py-1 rounded bg-smart-600 hover:bg-smart-700 text-white text-xs"
                                                    >
                                                        Approve & Settle
                                                    </button>
                                                    <button
                                                        onClick={() => rejectPayout(req.uuid)}
                                                        className="px-2.5 py-1 rounded bg-rose-600 hover:bg-rose-700 text-white text-xs"
                                                    >
                                                        Reject
                                                    </button>
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </div>

            {/* Swap Reconciliations & Recent Ledger Transactions */}
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div className="px-5 py-4 border-b border-slate-200">
                        <h2 className="text-sm font-semibold text-navy-900">Swap Escrow Reconciliations</h2>
                    </div>
                    <div className="divide-y divide-slate-100">
                        {reconciliations.length === 0 ? (
                            <div className="px-5 py-8 text-center text-xs text-slate-400">
                                No swap reconciliations yet.
                            </div>
                        ) : (
                            reconciliations.map((r) => (
                                <div key={r.uuid} className="px-5 py-3 flex items-center justify-between text-xs">
                                    <div>
                                        <div className="font-semibold text-navy-900">{r.swap_reference}</div>
                                        <div className="text-slate-500">
                                            Gross: {r.gross_commission} · Elec: {r.electricity_cost} · Net: {r.net_profit_released}
                                        </div>
                                    </div>
                                    <StatusBadge status={r.status} />
                                </div>
                            ))
                        )}
                    </div>
                </div>

                <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                    <div className="px-5 py-4 border-b border-slate-200">
                        <h2 className="text-sm font-semibold text-navy-900">Recent Posted Ledger Transactions</h2>
                    </div>
                    <div className="divide-y divide-slate-100">
                        {transactions.length === 0 ? (
                            <div className="px-5 py-8 text-center text-xs text-slate-400">
                                No ledger transactions posted yet.
                            </div>
                        ) : (
                            transactions.map((tx) => (
                                <div key={tx.uuid} className="px-5 py-3 flex items-center justify-between text-xs">
                                    <div>
                                        <div className="font-semibold text-navy-900">{tx.reference}</div>
                                        <div className="text-slate-500">{tx.description}</div>
                                    </div>
                                    <div className="text-right">
                                        <div className="font-semibold text-navy-900">TZS {tx.total_amount}</div>
                                        <div className="text-slate-400">{tx.posted_at}</div>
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
