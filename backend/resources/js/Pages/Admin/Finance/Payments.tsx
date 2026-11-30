import { Head, router } from '@inertiajs/react';
import AdminLayout from '@/Layouts/AdminLayout';
import StatusBadge from '@/Components/StatusBadge';

interface Payment {
    uuid: string;
    reference: string;
    provider: string;
    phone_number: string;
    amount: string;
    currency: string;
    status: string;
    provider_reference: string | null;
    failure_reason: string | null;
    customer_name: string | null;
    customer_phone: string | null;
    initiated_at: string | null;
    confirmed_at: string | null;
}

interface PaymentsProps {
    payments: {
        data: Payment[];
        current_page: number;
        last_page: number;
        total: number;
        per_page: number;
    };
    filters: {
        status: string;
        provider: string;
    };
}

const STATUSES   = ['', 'initiated', 'pending', 'succeeded', 'failed', 'expired', 'refunded'];
const PROVIDERS  = ['', 'mpesa', 'mixx', 'airtel'];

export default function Payments({ payments, filters }: PaymentsProps) {
    const handleFilter = (key: string, value: string) => {
        router.get('/admin/finance/payments', { ...filters, [key]: value }, { preserveState: true });
    };

    const handlePage = (page: number) => {
        router.get('/admin/finance/payments', { ...filters, page }, { preserveState: true });
    };

    return (
        <AdminLayout title="All Payments">
            <Head title="Payments" />

            {/* Filter bar */}
            <div className="flex flex-wrap items-center gap-3">
                <div className="flex items-center gap-2">
                    <span className="text-xs text-slate-500 font-medium">Status:</span>
                    {STATUSES.map((s) => (
                        <button
                            key={s || 'all'}
                            onClick={() => handleFilter('status', s)}
                            className={`px-3 py-1.5 rounded-lg text-xs font-medium capitalize border transition-colors ${
                                filters.status === s
                                    ? 'bg-navy-900 text-white border-navy-900'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            {s || 'All'}
                        </button>
                    ))}
                </div>
                <div className="flex items-center gap-2">
                    <span className="text-xs text-slate-500 font-medium">Provider:</span>
                    {PROVIDERS.map((p) => (
                        <button
                            key={p || 'all'}
                            onClick={() => handleFilter('provider', p)}
                            className={`px-3 py-1.5 rounded-lg text-xs font-medium uppercase border transition-colors ${
                                filters.provider === p
                                    ? 'bg-navy-900 text-white border-navy-900'
                                    : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                            }`}
                        >
                            {p || 'All'}
                        </button>
                    ))}
                </div>
            </div>

            {/* Summary */}
            <p className="text-xs text-slate-500">
                Showing {payments.data.length} of {payments.total} payment(s) · page {payments.current_page} / {payments.last_page}
            </p>

            {/* Table */}
            <div className="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <div className="overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr>
                                <th className="px-5 py-3">Reference</th>
                                <th className="px-5 py-3">Customer</th>
                                <th className="px-5 py-3">Provider</th>
                                <th className="px-5 py-3 text-right">Amount (TZS)</th>
                                <th className="px-5 py-3">Status</th>
                                <th className="px-5 py-3">Initiated</th>
                                <th className="px-5 py-3">Confirmed</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {payments.data.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-5 py-10 text-center text-slate-400">
                                        No payments match the selected filters.
                                    </td>
                                </tr>
                            ) : (
                                payments.data.map((p) => (
                                    <tr key={p.uuid} className="hover:bg-slate-50">
                                        <td className="px-5 py-3">
                                            <div className="font-mono text-xs text-navy-900">{p.reference}</div>
                                            {p.provider_reference && (
                                                <div className="text-xs text-slate-400">{p.provider_reference}</div>
                                            )}
                                        </td>
                                        <td className="px-5 py-3">
                                            <div className="text-slate-800">{p.customer_name ?? '—'}</div>
                                            <div className="text-xs text-slate-500">{p.phone_number}</div>
                                        </td>
                                        <td className="px-5 py-3 uppercase text-xs font-medium text-slate-600">
                                            {p.provider}
                                        </td>
                                        <td className="px-5 py-3 text-right font-semibold text-navy-900">
                                            {Number(p.amount).toLocaleString()}
                                        </td>
                                        <td className="px-5 py-3">
                                            <StatusBadge status={p.status} />
                                            {p.failure_reason && (
                                                <div className="text-xs text-rose-500 mt-1">{p.failure_reason}</div>
                                            )}
                                        </td>
                                        <td className="px-5 py-3 text-xs text-slate-500">{p.initiated_at ?? '—'}</td>
                                        <td className="px-5 py-3 text-xs text-slate-500">{p.confirmed_at ?? '—'}</td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>

                {/* Pagination */}
                {payments.last_page > 1 && (
                    <div className="px-5 py-4 border-t border-slate-100 flex items-center gap-2">
                        <button
                            disabled={payments.current_page === 1}
                            onClick={() => handlePage(payments.current_page - 1)}
                            className="px-3 py-1.5 rounded-lg text-xs border border-slate-200 disabled:opacity-40 hover:bg-slate-50"
                        >
                            ← Prev
                        </button>
                        <span className="text-xs text-slate-500">
                            Page {payments.current_page} of {payments.last_page}
                        </span>
                        <button
                            disabled={payments.current_page === payments.last_page}
                            onClick={() => handlePage(payments.current_page + 1)}
                            className="px-3 py-1.5 rounded-lg text-xs border border-slate-200 disabled:opacity-40 hover:bg-slate-50"
                        >
                            Next →
                        </button>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}
